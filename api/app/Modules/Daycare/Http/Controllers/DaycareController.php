<?php

namespace App\Modules\Daycare\Http\Controllers;

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Admissions\Services\AdmissionService;
use App\Modules\Daycare\Models\DaycareEnrolment;
use App\Modules\Daycare\Models\DaycareInvoice;
use App\Modules\Daycare\Models\DaycarePackage;
use App\Modules\Daycare\Services\DaycareService;
use App\Modules\Facility\Models\Room;
use App\Modules\Finance\Models\Invoice;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Money\Money;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DaycareController extends ApiController
{
    private const MONEY = ['regex:/^\d{1,10}(\.\d{1,2})?$/'];

    public function __construct(private DaycareService $daycare) {}

    public function summary(Request $request): JsonResponse
    {
        $today = CarbonImmutable::now(DaycareService::TZ);
        $active = DaycareEnrolment::query()->forAllowedSchools()->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $today->toDateString()));
        $invoiceIds = DaycareInvoice::query()->whereIn('enrolment_id', DaycareEnrolment::query()->forAllowedSchools()->select('id'))->pluck('invoice_id');
        $places = 0;
        foreach (Room::query()->forAllowedSchools()->where('is_active', true)->whereIn('id', (clone $active)->select('room_id'))->get() as $room) {
            $o = $this->daycare->occupancy($room);
            if ($o['capacity'] !== null) {
                $places += max(0, $o['capacity'] - max($o['taken']));
            }
        }

        return response()->json(['data' => [
            'children' => (clone $active)->count(),
            'places_left' => $places,
            'billed_this_month' => Money::format(Money::toFils((string) Invoice::query()->whereIn('id', $invoiceIds)->where('status', '!=', 'VOID')
                ->whereBetween('issue_date', [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()])->sum('total'))),
            'to_collect' => Money::format(Money::toFils((string) Invoice::query()->whereIn('id', $invoiceIds)->whereIn('status', ['ISSUED', 'PARTIALLY_PAID', 'OVERDUE'])->sum('balance_due'))),
            'billed_month' => DaycareInvoice::query()->where('period', $today->format('Y-m'))->where('kind', 'MONTHLY')->exists(),
        ]]);
    }

    public function packages(Request $request): JsonResponse
    {
        $packages = DaycarePackage::query()->forAllowedSchools()->when($request->query('school_id'), fn ($q, $s) => $q->where('school_id', $s))
            ->orderBy('sequence')->orderBy('name_en')->get();

        return response()->json(['data' => $packages]);
    }

    public function storePackage(Request $request): JsonResponse
    {
        $data = $this->packageData($request, true);
        $this->ensureSchool($data['school_id'], 'school_id');

        return (new ModelResource(DaycarePackage::query()->create($data)))->response()->setStatusCode(201);
    }

    public function updatePackage(Request $request, DaycarePackage $package): ModelResource
    {
        $this->ensureSchool($package->school_id);
        $data = $this->packageData($request, false);
        unset($data['school_id']);
        $package->fill($data)->save();

        return new ModelResource($package);
    }

    public function settings(Request $request): JsonResponse
    {
        $school = $request->validate(['school_id' => ['required', 'uuid']])['school_id'];
        $this->ensureSchool($school, 'school_id');

        return response()->json(['data' => $this->daycare->settings($school)]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid'],
            'registration_fee' => ['sometimes', ...self::MONEY], 'deposit' => ['sometimes', ...self::MONEY],
            'late_pickup_fee' => ['sometimes', ...self::MONEY], 'extra_day_fee' => ['sometimes', ...self::MONEY],
            'late_pickup_block_minutes' => ['sometimes', 'integer', 'between:1,120'], 'late_pickup_grace_minutes' => ['sometimes', 'integer', 'between:0,60'],
            'invoice_due_days' => ['sometimes', 'integer', 'between:0,60'],
        ]);
        $this->ensureSchool($data['school_id'], 'school_id');
        $settings = $this->daycare->settings($data['school_id']);
        $settings->fill(collect($data)->except('school_id')->all())->save();

        return response()->json(['data' => $settings]);
    }

    /** Rooms with places left on each weekday. */
    public function rooms(Request $request): JsonResponse
    {
        $school = $request->validate(['school_id' => ['required', 'uuid']])['school_id'];
        $this->ensureSchool($school, 'school_id');

        return response()->json(['data' => Room::query()->where('school_id', $school)->where('is_active', true)->orderBy('name_en')->get()->map(function (Room $room) {
            $o = $this->daycare->occupancy($room);

            return [
                'id' => $room->id, 'name_en' => $room->name_en, 'name_ar' => $room->name_ar, 'age_group' => $room->age_group,
                'children_per_staff' => $room->children_per_staff, 'capacity' => $o['capacity'], 'has_class' => (bool) $room->class_section_id,
                'places' => collect($o['taken'])->map(fn ($n) => $o['capacity'] === null ? null : max(0, $o['capacity'] - $n)),
            ];
        })]);
    }

    /** Accepted or offered applications that can be enrolled. */
    public function applications(Request $request): JsonResponse
    {
        $school = $request->validate(['school_id' => ['required', 'uuid']])['school_id'];
        $this->ensureSchool($school, 'school_id');

        return response()->json(['data' => AdmissionApplication::query()->where('school_id', $school)->whereIn('status', AdmissionService::APPROVABLE)->whereNull('student_id')
            ->orderByDesc('created_at')->limit(100)->get(['id', 'application_no', 'child_first_name_en', 'child_last_name_en', 'child_first_name_ar', 'child_last_name_ar', 'date_of_birth', 'status'])]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = DaycareEnrolment::query()->forAllowedSchools()
            ->with(['student:id,student_no,first_name_en,last_name_en,first_name_ar,last_name_ar,date_of_birth,family_id', 'package:id,name_en,name_ar,billing,price', 'room:id,name_en,name_ar'])
            ->when($request->query('state') === 'ended', fn ($q) => $q->whereNotNull('end_date')->where('end_date', '<', now(DaycareService::TZ)->toDateString()),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('end_date')->orWhere('end_date', '>=', now(DaycareService::TZ)->toDateString())));
        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->whereHas('student', fn ($q) => $q->where('first_name_en', 'like', $like)->orWhere('last_name_en', 'like', $like)->orWhere('first_name_ar', 'like', $like)->orWhere('student_no', 'like', $like));
        }
        $page = $this->listQuery($request, $query, filters: ['room_id', 'package_id', 'school_id'], sorts: ['start_date', 'created_at'], defaultSort: '-start_date');
        $balances = DaycareInvoice::query()->whereIn('enrolment_id', $page->pluck('id'))->join('invoices', 'invoices.id', '=', 'daycare_invoices.invoice_id')
            ->whereIn('invoices.status', ['ISSUED', 'PARTIALLY_PAID', 'OVERDUE'])->groupBy('enrolment_id')->selectRaw('enrolment_id, SUM(invoices.balance_due) as due')->pluck('due', 'enrolment_id');
        $page->getCollection()->each(fn ($e) => $e->setAttribute('balance_due', Money::format(Money::toFils((string) ($balances[$e->id] ?? 0)))));

        return ModelResource::collection($page);
    }

    public function show(DaycareEnrolment $enrolment): JsonResponse
    {
        $this->ensureSchool($enrolment->school_id);
        $enrolment->load(['student:id,student_no,first_name_en,last_name_en,first_name_ar,last_name_ar,date_of_birth,family_id', 'package', 'room:id,name_en,name_ar', 'visits']);
        $invoices = Invoice::query()->whereIn('id', DaycareInvoice::query()->where('enrolment_id', $enrolment->id)->select('invoice_id'))->orderByDesc('issue_date')
            ->get(['id', 'invoice_no', 'installment_label', 'issue_date', 'due_date', 'total', 'balance_due', 'status']);

        return response()->json(['data' => (new ModelResource($enrolment))->resolve() + ['invoices' => $invoices]]);
    }

    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'package_id' => ['required', 'uuid'], 'weekdays' => ['array'], 'weekdays.*' => ['integer', 'between:1,5'],
            'start_date' => ['required', 'date'], 'charge_registration' => ['boolean'], 'charge_deposit' => ['boolean'],
        ]);
        $package = DaycarePackage::query()->forAllowedSchools()->findOrFail($data['package_id']);
        $weekdays = $this->daycare->weekdays($package, $data['weekdays'] ?? []);
        $lines = $this->daycare->enrolmentLines($package, $weekdays, CarbonImmutable::parse($data['start_date'])->toDateString(), $data['charge_registration'] ?? true, $data['charge_deposit'] ?? true);

        return response()->json(['data' => $this->daycare->preview($lines) + ['monthly' => $package->billing === 'MONTHLY' ? $this->daycare->preview([[
            'fee_head_id' => $this->daycare->feeHead('DAYCARE')->id, 'description' => $package->name_en, 'unit_amount' => $package->price,
        ]])['total'] : null]]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'source' => ['required', Rule::in(['STUDENT', 'APPLICATION', 'NEW'])],
            'student_id' => ['required_if:source,STUDENT', 'nullable', 'uuid'],
            'application_id' => ['required_if:source,APPLICATION', 'nullable', 'uuid', Rule::exists('admission_applications', 'id')->where('tenant_id', $tenant)],
            'guardian' => ['nullable', 'array'], 'guardian.first_name_en' => ['nullable', 'string', 'max:100'], 'guardian.last_name_en' => ['nullable', 'string', 'max:100'], 'guardian.phone' => ['nullable', 'string', 'max:30'], 'guardian.relation' => ['nullable', Rule::in(['MOTHER', 'FATHER', 'GUARDIAN'])],
            'child' => ['required_if:source,NEW', 'nullable', 'array'],
            'child.first_name_en' => ['required_if:source,NEW', 'nullable', 'string', 'max:100'], 'child.last_name_en' => ['nullable', 'string', 'max:100'], 'child.first_name_ar' => ['nullable', 'string', 'max:100'],
            'child.date_of_birth' => ['required_if:source,NEW', 'nullable', 'date', 'before:today'], 'child.gender' => ['required_if:source,NEW', 'nullable', Rule::in(['MALE', 'FEMALE'])],
            'child.parent_name' => ['required_if:source,NEW', 'nullable', 'string', 'max:150'], 'child.parent_phone' => ['required_if:source,NEW', 'nullable', 'string', 'max:30'],
            'child.parent_email' => ['nullable', 'email', 'max:150'], 'child.parent_relation' => ['nullable', Rule::in(['MOTHER', 'FATHER', 'GUARDIAN'])],
            'package_id' => ['required', 'uuid', Rule::exists('daycare_packages', 'id')->where('tenant_id', $tenant)],
            'room_id' => ['required', 'uuid', Rule::exists('rooms', 'id')->where('tenant_id', $tenant)],
            'weekdays' => ['array'], 'weekdays.*' => ['integer', 'between:1,5'],
            'drop_off' => ['nullable', 'date_format:H:i'], 'pick_up' => ['nullable', 'date_format:H:i', 'after:drop_off'],
            'start_date' => ['required', 'date'], 'charge_registration' => ['boolean'], 'charge_deposit' => ['boolean'],
            'payment' => ['nullable', 'array'], 'payment.method' => ['required_with:payment', Rule::in(['POS_CARD', 'CASH', 'CHEQUE', 'BANK_TRANSFER'])],
            'payment.amount' => ['required_with:payment', ...self::MONEY], 'payment.reference' => ['nullable', 'required_if:payment.method,CHEQUE,BANK_TRANSFER', 'string', 'max:100'],
            'payment.cheque_date' => ['nullable', 'required_if:payment.method,CHEQUE', 'date'],
        ]);
        if (! empty($data['child']['parent_phone']) && ! PhoneNumber::normalize($data['child']['parent_phone'])) {
            throw ValidationException::withMessages(['child.parent_phone' => [__('validation.regex', ['attribute' => 'mobile'])]]);
        }
        $room = Room::query()->findOrFail($data['room_id']);
        $this->ensureSchool($room->school_id, 'room_id');
        $data['start_date'] = CarbonImmutable::parse($data['start_date'])->toDateString();
        $user = $request->user();
        if ($data['source'] === 'APPLICATION' && ! $user->hasPermission('admissions.application.approve', $room->school_id)) {
            abort(403);
        }

        $result = $this->daycare->enrol($data, $user->hasPermission('finance.payment.create', $room->school_id));

        return response()->json(['data' => [
            'enrolment' => $result['enrolment'],
            'invoice' => $result['invoice']?->only(['id', 'invoice_no', 'total', 'balance_due', 'status']),
            'payment' => $result['payment']?->only(['id', 'receipt_no', 'amount']),
        ]], 201);
    }

    public function update(Request $request, DaycareEnrolment $enrolment): ModelResource
    {
        $this->ensureSchool($enrolment->school_id);
        $data = $request->validate(['end_date' => ['required', 'date', 'after_or_equal:'.$enrolment->start_date->toDateString()]]);
        $enrolment->fill(['end_date' => $data['end_date'], 'status' => 'ENDED'])->save();

        return new ModelResource($enrolment);
    }

    public function visit(Request $request, DaycareEnrolment $enrolment): JsonResponse
    {
        $this->ensureSchool($enrolment->school_id);
        $data = $request->validate(['date' => ['required', 'date'], 'hours' => ['nullable', 'numeric', 'between:0.5,12']]);
        $visit = $this->daycare->visit($enrolment, CarbonImmutable::parse($data['date'])->toDateString(), isset($data['hours']) ? (float) $data['hours'] : null);

        return (new ModelResource($visit))->response()->setStatusCode(201);
    }

    public function bill(Request $request): JsonResponse
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m'], 'school_id' => ['nullable', 'uuid']]);
        if (! empty($data['school_id'])) {
            $this->ensureSchool($data['school_id'], 'school_id');
        }

        return response()->json(['data' => $this->daycare->billMonth($data['period'], $data['school_id'] ?? null)]);
    }

    private function packageData(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'school_id' => [$creating ? 'required' : 'prohibited', 'uuid'],
            'name_en' => [$req, 'string', 'max:100'], 'name_ar' => ['nullable', 'string', 'max:100'],
            'billing' => [$req, Rule::in(['MONTHLY', 'PER_DAY', 'PER_HOUR'])],
            'days_per_week' => ['nullable', 'integer', 'between:1,5'],
            'start_time' => [$req, 'date_format:H:i'], 'end_time' => [$req, 'date_format:H:i', 'after:start_time'],
            'price' => [$req, ...self::MONEY], 'min_hours' => ['nullable', 'integer', 'between:1,12'],
            'is_active' => ['sometimes', 'boolean'], 'sequence' => ['sometimes', 'integer', 'between:0,999'],
        ]);
    }

    /** GET /daycare/unplaced?school_id=: children with a daycare fee and no daycare place. */
    public function unplaced(Request $request): JsonResponse
    {
        $school = (string) $request->validate(['school_id' => ['required', 'uuid']])['school_id'];
        $this->ensureSchool($school);

        return response()->json(['data' => $this->daycare->unplaced($school)]);
    }

    /** POST /daycare/places {items: [{student_service_id, package_id, room_id, weekdays, start_date}]} */
    public function places(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.student_service_id' => ['required', 'uuid', 'distinct'],
            'items.*.package_id' => ['required', 'uuid'],
            'items.*.room_id' => ['required', 'uuid'],
            'items.*.weekdays' => ['nullable', 'array', 'max:7'],
            'items.*.weekdays.*' => ['integer', 'between:1,7'],
            'items.*.start_date' => ['nullable', 'date'],
        ]);
        $made = $this->daycare->place($data['items']);

        return response()->json(['data' => ['placed' => count($made)]], 201);
    }

    /** GET /daycare/today?school_id=&date=: today's daycare register. */
    public function today(Request $request): JsonResponse
    {
        $data = $request->validate(['school_id' => ['required', 'uuid'], 'date' => ['nullable', 'date']]);
        $this->ensureSchool($data['school_id']);

        return response()->json(['data' => $this->daycare->today($data['school_id'], $data['date'] ?? null)]);
    }

    private function ensureSchool(string $schoolId, ?string $field = null): void
    {
        if (TenantContext::current()->canAccessSchool($schoolId)) {
            return;
        }
        if ($field) {
            throw ValidationException::withMessages([$field => [__('messages.school_not_allowed')]]);
        }
        abort(403);
    }
}
