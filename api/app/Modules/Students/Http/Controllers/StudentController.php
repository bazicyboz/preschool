<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Students\Models\Allergy;
use App\Modules\Students\Models\EmergencyContact;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentStatusChange;
use App\Modules\Students\Services\StudentAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Numbering\NumberSequence;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentController extends ApiController
{
    public function __construct(private StudentAccess $access, private NumberSequence $numbers) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $this->access->apply(Student::query())
            ->with(['activeEnrollment.classSection:id,name,program_id', 'family:id,family_no,name', 'daycarePlace:id,student_id,package_id,weekdays,with_class,start_date', 'daycarePlace.package:id,name_en,name_ar,billing', 'daycareFee:id,student_id,amount,plan,start_date', 'currentVacation:id,student_id,from_date,return_date,note'])
            ->when($request->query('class_section_id'), fn ($q, $id) => $q->whereHas('enrollments', fn ($e) => $e->where('status', 'ACTIVE')->where('class_section_id', $id)))
            ->when($request->query('care'), fn ($q, $care) => $this->careFilter($q, (string) $care))
            ->when($request->boolean('on_vacation'), fn ($q) => $q->whereHas('currentVacation'));

        return ModelResource::collection($this->listQuery(
            $request, $query,
            filters: ['school_id', 'status', 'family_id', 'gender', 'nationality'],
            sorts: ['first_name_en', 'student_no', 'date_of_birth', 'admission_date', 'created_at'],
            searchable: ['student_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar', 'preferred_name'],
            defaultSort: 'first_name_en',
        ));
    }

    /** POST /students: register a child directly (e.g. a mid-year transfer-in). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules() + [
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', TenantContext::current()->id())],
            'family_id' => ['required', 'uuid', Rule::exists('families', 'id')->where('tenant_id', TenantContext::current()->id())],
            'class_section_id' => ['nullable', 'uuid'],
        ]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 422, __('messages.school_not_allowed'));

        $student = DB::transaction(function () use ($data) {
            $sectionId = $data['class_section_id'] ?? null;
            unset($data['class_section_id']);
            $student = Student::query()->create($data + ['student_no' => $this->numbers->next('student'), 'status' => 'ACTIVE']);
            if ($sectionId) {
                $this->enrollInto($student, ClassSection::query()->findOrFail($sectionId), $data['admission_date']);
            }

            return $student;
        });

        return (new ModelResource($this->load($student)))->response()->setStatusCode(201);
    }

    public function show(Request $request, Student $student): ModelResource
    {
        $this->authorizeStudent($student);
        $student = $this->load($student);
        if ($request->user()->hasPermission('students.medical.read', $student->school_id)) {
            $student->load('allergies');
        }

        return new ModelResource($student);
    }

    public function update(Request $request, Student $student): ModelResource
    {
        $this->authorizeStudent($student);
        $rules = array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->rules());
        $student->fill($request->validate($rules))->save();

        return new ModelResource($this->load($student));
    }

    /** PUT /students/{id}/guardians/{guardian}: link a guardian with custody and pickup flags. */
    public function linkGuardian(Request $request, Student $student, Guardian $guardian): ModelResource
    {
        $this->authorizeStudent($student);
        $data = $request->validate([
            'relation' => ['required', Rule::in(['MOTHER', 'FATHER', 'GUARDIAN', 'GRANDPARENT', 'SIBLING', 'OTHER'])],
            'is_primary' => ['sometimes', 'boolean'],
            'is_billing_contact' => ['sometimes', 'boolean'],
            'can_pickup' => ['sometimes', 'boolean'],
            'has_custody' => ['sometimes', 'boolean'],
            'receives_notices' => ['sometimes', 'boolean'],
        ]);

        $student->guardians()->updateOrCreate(['guardian_id' => $guardian->id], $data);

        return new ModelResource($this->load($student));
    }

    public function unlinkGuardian(Student $student, Guardian $guardian): ModelResource
    {
        $this->authorizeStudent($student);
        $student->guardians()->where('guardian_id', $guardian->id)->get()->each->delete();

        return new ModelResource($this->load($student));
    }

    public function storeEmergencyContact(Request $request, Student $student): JsonResponse
    {
        $this->authorizeStudent($student);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'relation' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:30'],
            'alt_phone' => ['nullable', 'string', 'max:30'],
            'can_pickup' => ['sometimes', 'boolean'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);
        $data['phone'] = PhoneNumber::normalize($data['phone']) ?? $data['phone'];

        return (new ModelResource($student->emergencyContacts()->create($data)))->response()->setStatusCode(201);
    }

    public function destroyEmergencyContact(Student $student, EmergencyContact $contact): JsonResponse
    {
        $this->authorizeStudent($student);
        abort_unless($contact->student_id === $student->id, 404);
        $contact->delete();

        return response()->json(null, 204);
    }

    /** GET /students/{id}/medical: every read is written to the audit log. */
    public function medical(Student $student): JsonResponse
    {
        $this->authorizeStudent($student);
        AuditLogger::write('VIEW_SENSITIVE', 'MedicalProfile', $student->id, $student->tenant_id, after: ['student_no' => $student->student_no]);

        return response()->json(['data' => [
            'profile' => $student->medicalProfile,
            'allergies' => $student->allergies()->get(),
        ]]);
    }

    public function updateMedical(Request $request, Student $student): JsonResponse
    {
        $this->authorizeStudent($student);
        $data = $request->validate([
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'conditions' => ['nullable', 'string', 'max:5000'],
            'medications' => ['nullable', 'string', 'max:5000'],
            'dietary_needs' => ['nullable', 'string', 'max:2000'],
            'special_needs' => ['nullable', 'string', 'max:5000'],
            'doctor_name' => ['nullable', 'string', 'max:150'],
            'doctor_phone' => ['nullable', 'string', 'max:30'],
            'insurance_provider' => ['nullable', 'string', 'max:150'],
            'insurance_policy_no' => ['nullable', 'string', 'max:100'],
            'vaccination_up_to_date' => ['nullable', 'boolean'],
        ]);
        $student->medicalProfile()->updateOrCreate(['student_id' => $student->id], $data + ['last_reviewed_at' => now()]);

        return $this->medical($student);
    }

    public function storeAllergy(Request $request, Student $student): JsonResponse
    {
        $this->authorizeStudent($student);
        $data = $request->validate([
            'allergen' => ['required', 'string', 'max:150'],
            'reaction' => ['nullable', 'string', 'max:255'],
            'severity' => ['required', Rule::in(Allergy::ENUMS['severity'])],
            'action_plan' => ['nullable', 'string', 'max:5000'],
        ]);

        return (new ModelResource($student->allergies()->create($data)))->response()->setStatusCode(201);
    }

    public function destroyAllergy(Student $student, Allergy $allergy): JsonResponse
    {
        $this->authorizeStudent($student);
        abort_unless($allergy->student_id === $student->id, 404);
        $allergy->delete();

        return response()->json(null, 204);
    }

    /** PUT /students/{id}/identity: Emirates ID and passport, encrypted at rest. */
    public function updateIdentity(Request $request, Student $student): JsonResponse
    {
        $this->authorizeStudent($student);
        $data = $request->validate([
            'emirates_id' => ['nullable', 'regex:/^784-?\d{4}-?\d{7}-?\d$/'],
            'passport_no' => ['nullable', 'string', 'max:20'],
        ]);
        $updates = [];
        if (array_key_exists('emirates_id', $data)) {
            $digits = preg_replace('/\D+/', '', (string) $data['emirates_id']);
            $updates['emirates_id_encrypted'] = $digits ?: null;
            $updates['emirates_id_last_4'] = $digits ? substr($digits, -4) : null;
        }
        if (array_key_exists('passport_no', $data)) {
            $updates['passport_encrypted'] = $data['passport_no'];
        }
        $student->forceFill($updates)->save();

        return response()->json(['data' => ['emirates_id_last_4' => $student->emirates_id_last_4, 'has_passport' => $student->passport_encrypted !== null]]);
    }

    /** GET /students/{id}/identity: the full numbers, logged as a sensitive read. */
    public function identity(Student $student): JsonResponse
    {
        $this->authorizeStudent($student);
        AuditLogger::write('VIEW_SENSITIVE', 'StudentIdentity', $student->id, $student->tenant_id, after: ['student_no' => $student->student_no]);

        return response()->json(['data' => ['emirates_id' => $student->emirates_id_encrypted, 'passport_no' => $student->passport_encrypted]]);
    }

    /** POST /students/{id}/transfer: move to another class section. */
    public function transfer(Request $request, Student $student): ModelResource
    {
        $this->authorizeStudent($student);
        $data = $request->validate([
            'class_section_id' => ['required', 'uuid'],
            'effective_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $to = ClassSection::query()->findOrFail($data['class_section_id']);
        abort_unless(TenantContext::current()->canAccessSchool($to->school_id), 404);

        DB::transaction(function () use ($student, $to, $data) {
            $current = Enrollment::query()->where('student_id', $student->id)->where('status', 'ACTIVE')->lockForUpdate()->first();
            if ($current?->class_section_id === $to->id) {
                throw ValidationException::withMessages(['class_section_id' => ['The child is already in this class.']]);
            }
            $current?->forceFill(['status' => 'TRANSFERRED', 'end_date' => $data['effective_date']])->save();
            $this->enrollInto($student, $to, $data['effective_date']);

            StudentStatusChange::query()->create([
                'student_id' => $student->id,
                'type' => $current && $current->classSection->school_id !== $to->school_id ? 'SCHOOL_TRANSFER' : 'CLASS_TRANSFER',
                'effective_date' => $data['effective_date'],
                'from_section_id' => $current?->class_section_id,
                'to_section_id' => $to->id,
                'from_school_id' => $student->school_id,
                'to_school_id' => $to->school_id,
                'reason' => $data['reason'] ?? null,
                'approved_by_id' => TenantContext::current()->user()?->id,
                'approved_at' => now(),
            ]);
            if ($student->school_id !== $to->school_id) {
                $student->forceFill(['school_id' => $to->school_id])->save();
            }
        });

        return new ModelResource($this->load($student->refresh()));
    }

    /** POST /students/{id}/withdraw */
    public function withdraw(Request $request, Student $student): ModelResource
    {
        $this->authorizeStudent($student);
        $data = $request->validate([
            'effective_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:2000'],
            'destination_school' => ['nullable', 'string', 'max:150'],
        ]);
        abort_if($student->status === 'WITHDRAWN', 422, 'The child has already been withdrawn.');

        DB::transaction(function () use ($student, $data) {
            Enrollment::query()->where('student_id', $student->id)->where('status', 'ACTIVE')->get()
                ->each(fn ($e) => $e->forceFill(['status' => 'WITHDRAWN', 'end_date' => $data['effective_date']])->save());
            $student->forceFill(['status' => 'WITHDRAWN', 'left_date' => $data['effective_date']])->save();
            StudentStatusChange::query()->create([
                'student_id' => $student->id,
                'type' => 'WITHDRAWAL',
                'effective_date' => $data['effective_date'],
                'from_school_id' => $student->school_id,
                'destination_school' => $data['destination_school'] ?? null,
                'reason' => $data['reason'],
                'approved_by_id' => TenantContext::current()->user()?->id,
                'approved_at' => now(),
            ]);
        });

        return new ModelResource($this->load($student->refresh()));
    }

    private function enrollInto(Student $student, ClassSection $section, string $startDate): void
    {
        $section = ClassSection::query()->whereKey($section->id)->lockForUpdate()->firstOrFail();
        $taken = Enrollment::query()->where('class_section_id', $section->id)->where('status', 'ACTIVE')->count();
        if ($taken >= $section->capacity) {
            throw ValidationException::withMessages(['class_section_id' => [__('messages.class_full_named', ['class' => $section->name, 'n' => $section->capacity])]]);
        }

        Enrollment::query()->create([
            'student_id' => $student->id,
            'academic_year_id' => $section->academic_year_id,
            'class_section_id' => $section->id,
            'start_date' => $startDate,
            'status' => 'ACTIVE',
        ]);
    }

    /**
     * ?care=both: in a class and daycare; class: a class only; daycare: daycare
     * only. Daycare is a daycare place or a daycare fee.
     */
    private function careFilter($query, string $care)
    {
        $daycare = fn ($q) => $q->where(fn ($w) => $w->whereHas('daycarePlace')->orWhereHas('daycareFee'));
        $onlyDaycare = fn ($q) => $q->where(fn ($w) => $w->whereHas('daycarePlace', fn ($p) => $p->where('with_class', false))
            ->orWhere(fn ($x) => $x->whereDoesntHave('daycarePlace')->whereHas('daycareFee')->whereDoesntHave('activeEnrollment')));

        return match ($care) {
            'both' => $query->where($daycare)->whereNot($onlyDaycare),
            'class' => $query->whereDoesntHave('daycarePlace')->whereDoesntHave('daycareFee'),
            'daycare' => $query->where($onlyDaycare),
            default => $query,
        };
    }

    private function load(Student $student): Student
    {
        return $student->load([
            'family:id,family_no,name',
            'guardians.guardian:id,first_name_en,last_name_en,first_name_ar,last_name_ar,phone,email,preferred_locale',
            'emergencyContacts',
            'activeEnrollment.classSection:id,name,program_id,school_id',
            'statusChanges',
            'daycarePlace.package:id,name_en,name_ar,billing,start_time,end_time',
            'daycarePlace.room:id,name_en,name_ar',
            'daycareFee:id,student_id,amount,plan,start_date',
            'currentVacation',
        ]);
    }

    private function authorizeStudent(Student $student): void
    {
        abort_unless($this->access->apply(Student::query()->whereKey($student->id))->exists(), 404);
    }

    private function rules(): array
    {
        return [
            'first_name_en' => ['required', 'string', 'max:100'],
            'middle_name_en' => ['nullable', 'string', 'max:100'],
            'last_name_en' => ['nullable', 'string', 'max:100'],
            'first_name_ar' => ['nullable', 'string', 'max:100'],
            'middle_name_ar' => ['nullable', 'string', 'max:100'],
            'last_name_ar' => ['nullable', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['required', Rule::in(Student::ENUMS['gender'])],
            'nationality' => ['nullable', 'string', 'size:2'],
            'religion' => ['nullable', 'string', 'max:60'],
            'home_language' => ['nullable', 'string', 'max:60'],
            'admission_date' => ['required', 'date'],
        ];
    }
}
