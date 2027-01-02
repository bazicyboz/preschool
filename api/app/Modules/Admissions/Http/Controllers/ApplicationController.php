<?php

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\Program;
use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Admissions\Models\AdmissionAssessment;
use App\Modules\Admissions\Services\AdmissionService;
use App\Modules\Admissions\Services\RegistrationAnswers;
use App\Modules\Admissions\Services\ServiceFees;
use App\Modules\Daycare\Models\DaycareEnrolment;
use App\Modules\Finance\Models\ServiceFee;
use App\Modules\Finance\Models\StudentService;
use App\Modules\Iam\Models\User;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Transport\Models\StudentTransport;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends ApiController
{
    private const EDITABLE = ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'WAITLISTED'];

    public function __construct(private AdmissionService $admissions) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = AdmissionApplication::query()
            ->with(['program:id,code,name_en,name_ar', 'school:id,code,name_en', 'assignedTo:id,first_name,last_name'])
            ->forAllowedSchools();

        return ModelResource::collection($this->listQuery(
            $request, $query,
            filters: ['status', 'school_id', 'academic_year_id', 'program_id', 'assigned_to_id', 'lead_id', 'source', 'channel'],
            sorts: ['created_at', 'submitted_at', 'application_no', 'date_of_birth', 'child_first_name_en'],
            searchable: ['application_no', 'child_first_name_en', 'child_last_name_en', 'child_first_name_ar', 'child_last_name_ar'],
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules() + [
            'lead_child_id' => ['nullable', 'uuid', Rule::exists('lead_children', 'id')->where('tenant_id', TenantContext::current()->id())],
            'status' => ['nullable', Rule::in(['DRAFT', 'SUBMITTED'])],
            ...self::servicesRules(),
        ]);
        $this->ensureSchool($data['school_id']);

        return (new ModelResource($this->load($this->admissions->create($data))))->response()->setStatusCode(201);
    }

    /** POST /applications/full: staff add an application with every field of the registration form. */
    public function storeFull(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate(RegistrationAnswers::rules($tenant, false, $request->input('status', 'SUBMITTED') !== 'DRAFT') + [
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'status' => ['nullable', Rule::in(['DRAFT', 'SUBMITTED'])],
        ]);
        $this->ensureSchool($data['school_id']);
        $photo = $request->file('photo')?->store('registration-photos', 'local');
        $application = $this->admissions->create(RegistrationAnswers::attributes($data, $photo) + [
            'school_id' => $data['school_id'], 'academic_year_id' => $data['academic_year_id'], 'status' => $data['status'] ?? 'SUBMITTED', 'source' => 'STAFF',
        ] + self::services($data));

        return (new ModelResource($this->load($application)))->response()->setStatusCode(201);
    }

    /** POST /applications/{id}/full: staff change any field of the registration form. */
    public function updateFull(Request $request, AdmissionApplication $application): ModelResource
    {
        $this->authorizeApplication($application);
        if (! in_array($application->status, [...self::EDITABLE, 'OFFERED', 'ACCEPTED'], true)) {
            throw ValidationException::withMessages(['status' => ['This application can no longer be edited.']]);
        }
        $data = $request->validate(RegistrationAnswers::rules(TenantContext::current()->id(), false, $application->status !== 'DRAFT', $application) + self::servicesRules());
        $photo = $request->file('photo')?->store('registration-photos', 'local');
        $old = $application->form_data['child']['photo_path'] ?? null;
        $application->fill(RegistrationAnswers::attributes($data, $photo, $application) + self::services($data))->save();
        if ($photo && $old && str_starts_with($old, 'registration-photos/')) {
            Storage::disk('local')->delete($old);
        }

        return new ModelResource($this->load($application->refresh()));
    }

    public function show(AdmissionApplication $application): ModelResource
    {
        $this->authorizeApplication($application);

        return new ModelResource($this->load($application));
    }

    public function update(Request $request, AdmissionApplication $application): ModelResource
    {
        $this->authorizeApplication($application);
        if (! in_array($application->status, self::EDITABLE, true)) {
            throw ValidationException::withMessages(['status' => ['This application can no longer be edited.']]);
        }
        $data = $request->validate(array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->rules()));
        if (isset($data['school_id'])) {
            $this->ensureSchool($data['school_id']);
        }
        $application->fill($data)->save();

        return new ModelResource($this->load($application));
    }

    /** POST /applications/{id}/status {status, note?, rejection_reason?, offer_expires_at?} */
    public function status(Request $request, AdmissionApplication $application): ModelResource
    {
        $this->authorizeApplication($application);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_diff(AdmissionApplication::ENUMS['status'], ['DRAFT', 'ENROLLED']))],
            'note' => ['nullable', 'string', 'max:2000'],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
            'offer_expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        if (in_array($data['status'], AdmissionApplication::DECISIONS, true)
            && ! $request->user()->hasPermission('admissions.application.approve', $application->school_id)) {
            abort(403, __('messages.forbidden'));
        }

        return new ModelResource($this->load($this->admissions->transition($application, $data['status'], $data)));
    }

    public function assessments(AdmissionApplication $application): JsonResponse
    {
        $this->authorizeApplication($application);

        return response()->json(['data' => $application->assessments()->with('assessor:id,first_name,last_name')->get()]);
    }

    public function storeAssessment(Request $request, AdmissionApplication $application): JsonResponse
    {
        $this->authorizeApplication($application);
        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'assessor_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        if (! empty($data['assessor_id'])) {
            User::query()->where('status', 'ACTIVE')->findOrFail($data['assessor_id']);
        }

        $assessment = DB::transaction(function () use ($application, $data) {
            $assessment = $application->assessments()->create($data + ['result' => 'PENDING']);
            if ($application->canMoveTo('ASSESSMENT_SCHEDULED')) {
                $this->admissions->transition($application, 'ASSESSMENT_SCHEDULED', ['note' => 'Assessment booked']);
            }

            return $assessment;
        });

        return (new ModelResource($assessment))->response()->setStatusCode(201);
    }

    /** PATCH /assessments/{assessment}: record the result. */
    public function updateAssessment(Request $request, AdmissionAssessment $assessment): ModelResource
    {
        $this->authorizeApplication(AdmissionApplication::query()->findOrFail($assessment->application_id));
        $assessment->fill($request->validate([
            'scheduled_at' => ['sometimes', 'date'],
            'assessor_id' => ['sometimes', 'nullable', 'uuid'],
            'result' => ['sometimes', Rule::in(AdmissionAssessment::ENUMS['result'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]))->save();

        return new ModelResource($assessment);
    }

    /** POST /applications/{id}/enroll {class_section_id, start_date, guardian?} */
    public function enroll(Request $request, AdmissionApplication $application): JsonResponse
    {
        $this->authorizeApplication($application);
        $data = $request->validate([
            'class_section_id' => ['required', 'uuid'],
            'start_date' => ['required', 'date'],
            'program_id' => ['nullable', 'uuid'],
            'guardian' => ['nullable', 'array'],
            'guardian.first_name_en' => ['nullable', 'string', 'max:100'],
            'guardian.last_name_en' => ['nullable', 'string', 'max:100'],
            'guardian.email' => ['nullable', 'email', 'max:255'],
            'guardian.phone' => ['nullable', 'string', 'max:30'],
            'guardian.nationality' => ['nullable', 'string', 'size:2'],
            'guardian.relation' => ['nullable', Rule::in(['MOTHER', 'FATHER', 'GUARDIAN', 'GRANDPARENT', 'SIBLING', 'OTHER'])],
        ]);
        $section = ClassSection::query()->findOrFail($data['class_section_id']);
        // Staff can approve the child into any program from Classes > Programs; the class must be one of that program's.
        $programId = $data['program_id'] ?? $section->program_id;
        $program = Program::query()->find($programId);
        if (! $program || (! $program->is_active && $programId !== $application->program_id)) {
            throw ValidationException::withMessages(['program_id' => [__('messages.program_not_active')]]);
        }
        if ($section->program_id !== $program->id) {
            throw ValidationException::withMessages(['class_section_id' => [__('messages.class_not_in_program')]]);
        }
        if ($application->program_id !== $program->id && in_array($application->status, AdmissionService::APPROVABLE, true)) {
            $application->forceFill(['program_id' => $program->id])->save();
        }
        $student = $this->admissions->enroll($application, $section, $data);
        $application->forceFill(['enrol_route' => 'CLASS', 'enrol_services' => $application->enrol_services ?: ['CLASS']])->save();
        $this->startClassFee($application, $student, $data['start_date']);

        return response()->json([
            'data' => [
                'application' => $this->load($application->refresh()),
                'student' => $student->refresh()->load(['guardians', 'enrollments']),
            ],
        ], 201);
    }

    /** GET /applications/{id}/fees: the fee set for each service the child can enrol in. */
    public function fees(AdmissionApplication $application, ServiceFees $fees): JsonResponse
    {
        $this->authorizeApplication($application);

        return response()->json(['data' => $fees->for($application)]);
    }

    /**
     * POST /applications/{id}/route {services: [CLASS, DAYCARE, TRANSPORT]}: what
     * the child enrols in, chosen before enrolment. A class or daycare is
     * needed; transport comes on top. {route} alone still picks one of the two.
     */
    public function route(Request $request, AdmissionApplication $application): ModelResource
    {
        $this->authorizeApplication($application);
        $data = $request->validate([
            'route' => ['required_without:services', 'nullable', Rule::in(AdmissionApplication::ENUMS['enrol_route'])],
            'services' => ['required_without:route', 'array', 'max:3'],
            'services.*' => ['distinct', Rule::in(AdmissionApplication::ENUMS['enrol_services'])],
            'plans' => ['nullable', 'array'],
            'plans.*' => [Rule::in(['MONTHLY', 'YEARLY'])],
        ]);
        if (in_array($application->status, ['ENROLLED', 'REJECTED', 'WITHDRAWN'], true)) {
            throw ValidationException::withMessages(['route' => ['This application is closed.']]);
        }
        $services = array_values(array_intersect(AdmissionApplication::ENUMS['enrol_services'], $data['services'] ?? [$data['route']]));
        if (! array_intersect($services, ['CLASS', 'DAYCARE'])) {
            throw ValidationException::withMessages(['services' => ['Choose a class or daycare. Transport is added to one of them.']]);
        }
        $plans = array_intersect_key(($data['plans'] ?? []) + ($application->enrol_plans ?? []), array_flip($services));
        $application->forceFill(['enrol_services' => $services, 'enrol_route' => in_array('CLASS', $services, true) ? 'CLASS' : 'DAYCARE', 'enrol_plans' => $plans ?: null])->save();

        return new ModelResource($this->load($application));
    }

    /**
     * GET /applications/{id}/form?format=html|pdf&lang=en|ar: the registration
     * form laid out for printing. Emirates ID and passport are masked unless
     * the viewer may read identity documents.
     */
    public function form(Request $request, AdmissionApplication $application): Response
    {
        $this->authorizeApplication($application);
        $data = $request->validate(['format' => ['nullable', Rule::in(['html', 'pdf'])], 'lang' => ['nullable', Rule::in(['en', 'ar'])]]);
        $lang = $data['lang'] ?? 'en';
        $application->load(['program', 'school']);
        $full = $request->user()->hasPermission('students.identity.read', $application->school_id);
        $digits = preg_replace('/\D+/', '', (string) $application->emirates_id_encrypted);
        $passport = (string) $application->passport_encrypted;
        $tenant = Tenant::query()->find($application->tenant_id);
        $country = function (?string $code) use ($lang): string {
            if (! $code) {
                return '';
            }

            return class_exists(\Locale::class) ? (\Locale::getDisplayRegion('-'.$code, $lang) ?: $code) : $code;
        };
        $image = function (?string $path, string $prefix): ?string {
            if (! $path || ! str_starts_with($path, $prefix) || ! Storage::disk('local')->exists($path)) {
                return null;
            }

            return 'data:'.(Storage::disk('local')->mimeType($path) ?: 'image/png').';base64,'.base64_encode(Storage::disk('local')->get($path));
        };
        $school = $application->school ? (($lang === 'ar' && $application->school->name_ar) ? $application->school->name_ar : $application->school->name_en) : ($tenant?->name ?? '');

        $html = view('admissions.application', [
            'app' => $application, 'lang' => $lang, 'school' => $school, 'country' => $country,
            'nationality' => $country($application->nationality),
            'emiratesId' => $digits === '' ? '' : ($full && strlen($digits) === 15 ? substr($digits, 0, 3).'-'.substr($digits, 3, 4).'-'.substr($digits, 7, 7).'-'.substr($digits, 14) : '•••• '.substr($digits, -4)),
            'passport' => $passport === '' ? '' : ($full ? $passport : '•••• '.substr($passport, -4)),
            'logo' => $image($tenant?->logo_path, 'logos/'),
            'photo' => $image($application->form_data['child']['photo_path'] ?? null, 'registration-photos/'),
            'daycare' => DaycareEnrolment::query()->where('application_id', $application->id)->first(['weekdays']),
            'daysNeeded' => $application->form_data['days_needed'] ?? null,
            'services' => $application->enrol_services ?? [],
            'fees' => $application->enrol_services ? app(ServiceFees::class)->for($application) : null,
            'plans' => $application->enrol_plans ?? [],
        ])->render();

        if ($full && $digits !== '') {
            AuditLogger::write('VIEW_SENSITIVE', 'AdmissionApplication', $application->id, $application->tenant_id, after: ['application_no' => $application->application_no, 'fields' => ['emirates_id', 'passport']]);
        }
        if (($data['format'] ?? 'html') !== 'pdf') {
            return response($html)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'private, no-store');
        }

        $tempDir = storage_path('framework/cache/mpdf');
        is_dir($tempDir) || mkdir($tempDir, 0775, true);
        $mpdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $tempDir, 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 10, 'autoScriptToLang' => true, 'autoLangToFont' => true, 'autoArabic' => true]);
        $mpdf->SetDirectionality($lang === 'ar' ? 'rtl' : 'ltr');
        $mpdf->SetTitle('Application '.$application->application_no);
        $mpdf->WriteHTML($html);
        AuditLogger::write('EXPORT', 'AdmissionApplication', $application->id, $application->tenant_id, after: ['application_no' => $application->application_no, 'format' => 'pdf']);

        return response($mpdf->Output('', Destination::STRING_RETURN))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="application-'.$application->application_no.'.pdf"')
            ->header('Cache-Control', 'private, no-store');
    }

    /** GET /applications/{id}/photo: the child's photo sent with the online form. */
    public function photo(AdmissionApplication $application): StreamedResponse
    {
        $this->authorizeApplication($application);
        $path = $application->form_data['child']['photo_path'] ?? null;
        abort_unless($path && str_starts_with($path, 'registration-photos/') && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    /** The school fee the child pays from enrolment, taken from Fees › Service fees with the plan picked on the application. */
    private function startClassFee(AdmissionApplication $application, Student $student, string $start): void
    {
        $fee = ServiceFee::query()->where(['school_id' => $application->school_id, 'academic_year_id' => $application->academic_year_id, 'service' => 'CLASS', 'ref_id' => $application->program_id])->first();
        if (! $fee) {
            return;
        }
        $plan = $application->enrol_plans['CLASS'] ?? 'MONTHLY';
        $amount = $plan === 'YEARLY' ? ($fee->yearly ?? null) : ($fee->monthly ?? null);
        if ($amount === null) {
            [$plan, $amount] = $plan === 'YEARLY' ? ['MONTHLY', $fee->monthly] : ['YEARLY', $fee->yearly];
        }
        StudentService::query()->create(['student_id' => $student->id, 'academic_year_id' => $application->academic_year_id, 'service' => 'CLASS', 'ref_id' => $application->program_id, 'plan' => $plan, 'amount' => $amount, 'start_date' => $start]);
    }

    /** @return array<string, array<int, mixed>> */
    private static function servicesRules(): array
    {
        return ['enrol_services' => ['nullable', 'array', 'max:3'], 'enrol_services.*' => ['distinct', Rule::in(AdmissionApplication::ENUMS['enrol_services'])]];
    }

    /** The services picked on the staff form, with the route kept in step. */
    private static function services(array $data): array
    {
        if (! array_key_exists('enrol_services', $data)) {
            return [];
        }
        $services = array_values(array_intersect(AdmissionApplication::ENUMS['enrol_services'], $data['enrol_services'] ?? []));
        if ($services && ! array_intersect($services, ['CLASS', 'DAYCARE'])) {
            throw ValidationException::withMessages(['enrol_services' => ['Choose a class or daycare. Transport is added to one of them.']]);
        }

        return ['enrol_services' => $services ?: null, 'enrol_route' => $services ? (in_array('CLASS', $services, true) ? 'CLASS' : 'DAYCARE') : null];
    }

    private function load(AdmissionApplication $application): AdmissionApplication
    {
        $application->load(['program', 'school:id,code,name_en,name_ar', 'statusHistory', 'assessments']);
        $daycare = DaycareEnrolment::query()->where('application_id', $application->id)->with(['package:id,name_en,name_ar', 'room:id,name_en,name_ar'])->first(['id', 'package_id', 'room_id', 'weekdays', 'start_date']);

        $transport = $application->student_id
            ? StudentTransport::query()->where('student_id', $application->student_id)->whereNull('end_date')->with(['route:id,code,name', 'stop:id,name,pickup_time,drop_time'])->first()
            : null;

        return $application->setRelation('daycare_enrolment', $daycare)->setRelation('transport', $transport);
    }

    private function authorizeApplication(AdmissionApplication $application): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($application->school_id), 404);
    }

    private function ensureSchool(string $schoolId): void
    {
        if (! TenantContext::current()->canAccessSchool($schoolId)) {
            throw ValidationException::withMessages(['school_id' => [__('messages.school_not_allowed')]]);
        }
    }

    private function rules(): array
    {
        $tenant = TenantContext::current()->id();

        return [
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'program_id' => ['nullable', 'uuid', Rule::exists('programs', 'id')->where('tenant_id', $tenant)],
            'child_first_name_en' => ['nullable', 'string', 'max:100'],
            'child_last_name_en' => ['nullable', 'string', 'max:100'],
            'child_first_name_ar' => ['nullable', 'string', 'max:100'],
            'child_last_name_ar' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(['MALE', 'FEMALE'])],
            'nationality' => ['nullable', 'string', 'size:2'],
            'preferred_start_date' => ['nullable', 'date'],
            'assigned_to_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant)],
            'form_data' => ['nullable', 'array'],
        ];
    }
}
