<?php

namespace App\Modules\Parent\Http\Controllers;

use App\Modules\Academics\Models\DailyLog;
use App\Modules\Attendance\Models\StudentAttendance;
use App\Modules\Facility\Models\CareEntry;
use App\Modules\Facility\Models\Incident;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\PaymentAllocation;
use App\Modules\Parent\Services\ParentAccess;
use App\Modules\Students\Models\DevelopmentObservation;
use App\Modules\Students\Models\EmergencyContact;
use App\Modules\Students\Models\Student;
use App\Support\Money\Money;
use App\Support\Phone\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Parent portal: only the signed-in parent's own children and family.
 * Daily logs show once the teacher publishes them; observations only when
 * shared with parents. Online payment goes through the gateway's hosted page.
 */
class ParentPortalController
{
    public function __construct(private ParentAccess $access) {}

    public function children(Request $request): JsonResponse
    {
        $ids = $this->access->childIds($request->user());
        $today = now('Asia/Dubai')->toDateString();

        $children = Student::query()->whereIn('id', $ids)
            ->with(['activeEnrollment.classSection:id,name,program_id'])
            ->get(['id', 'student_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar', 'preferred_name', 'date_of_birth', 'status', 'school_id']);
        $attendance = StudentAttendance::query()->whereIn('student_id', $ids)->whereDate('date', $today)->get()->keyBy('student_id');

        return response()->json(['data' => $children->map(fn ($c) => $c->toArray() + ['today' => $attendance->get($c->id)?->only(['status', 'check_in_at', 'check_out_at', 'picked_up_by'])])]);
    }

    public function child(Request $request, Student $student): JsonResponse
    {
        $this->access->ensureChild($request->user(), $student->id);

        return response()->json(['data' => $student->load(['allergies', 'emergencyContacts', 'activeEnrollment.classSection:id,name'])
            ->makeHidden(['emirates_id_last_4'])]);
    }

    public function attendance(Request $request, Student $student): JsonResponse
    {
        $this->access->ensureChild($request->user(), $student->id);
        [$from, $to] = $this->range($request, 30);

        return response()->json(['data' => StudentAttendance::query()->where('student_id', $student->id)
            ->whereBetween('date', [$from, $to])->orderByDesc('date')
            ->get(['date', 'status', 'check_in_at', 'check_out_at', 'picked_up_by', 'absence_reason'])]);
    }

    public function dailyLogs(Request $request, Student $student): JsonResponse
    {
        $this->access->ensureChild($request->user(), $student->id);
        [$from, $to] = $this->range($request, 14);

        return response()->json(['data' => DailyLog::query()->where('student_id', $student->id)->whereNotNull('published_at')
            ->whereBetween('log_date', [$from, $to])->orderByDesc('log_date')->get()]);
    }

    public function observations(Request $request, Student $student): JsonResponse
    {
        $this->access->ensureChild($request->user(), $student->id);

        return response()->json(['data' => DevelopmentObservation::query()->where('student_id', $student->id)->where('shared_with_parent', true)
            ->with('domain:id,key,name_en,name_ar')->orderByDesc('observed_on')->get(['id', 'domain_id', 'observed_on', 'milestone', 'rating', 'note'])]);
    }

    /** GET /parent/children/{id}/incidents: accident, incident and illness reports for the child. */
    public function incidents(Request $request, Student $student): JsonResponse
    {
        $this->access->ensureChild($request->user(), $student->id);

        return response()->json(['data' => Incident::query()->where('student_id', $student->id)->orderByDesc('occurred_at')->limit(50)
            ->get(['id', 'kind', 'occurred_at', 'location', 'description', 'injury', 'first_aid', 'parent_notified_at', 'parent_acknowledged_at', 'status'])]);
    }

    /** POST /parent/incidents/{id}/acknowledge: the parent confirms they have read the report. */
    public function acknowledgeIncident(Request $request, Incident $incident): JsonResponse
    {
        $this->access->ensureChild($request->user(), $incident->student_id);
        if (! $incident->parent_acknowledged_at) {
            $incident->forceFill(['parent_acknowledged_at' => now(), 'parent_acknowledged_by_id' => $request->user()->id])->save();
        }

        return response()->json(['data' => $incident->only(['id', 'parent_acknowledged_at'])]);
    }

    /** GET /parent/children/{id}/care: nappy, toilet and sleep entries for one day. */
    public function care(Request $request, Student $student): JsonResponse
    {
        $this->access->ensureChild($request->user(), $student->id);
        $date = $request->validate(['date' => ['nullable', 'date']])['date'] ?? now()->toDateString();

        return response()->json(['data' => CareEntry::query()->where('student_id', $student->id)->whereDate('occurred_at', $date)
            ->orderBy('occurred_at')->get(['id', 'kind', 'occurred_at', 'note'])]);
    }

    /** POST /parent/children/{id}/emergency-contacts: add someone allowed to call or collect. */
    public function addEmergencyContact(Request $request, Student $student): JsonResponse
    {
        $this->access->ensureChild($request->user(), $student->id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'relation' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'string', 'max:30'],
            'can_pickup' => ['sometimes', 'boolean'],
        ]);
        $data['phone'] = PhoneNumber::normalize($data['phone']) ?? $data['phone'];
        $contact = EmergencyContact::query()->create($data + ['student_id' => $student->id, 'priority' => 9]);

        return response()->json(['data' => $contact], 201);
    }

    public function invoices(Request $request): JsonResponse
    {
        $families = $this->access->familyIds($request->user());

        return response()->json(['data' => Invoice::query()->whereIn('family_id', $families)->whereNotIn('status', ['DRAFT', 'VOID'])
            ->with(['lines:id,invoice_id,description,line_total', 'student:id,first_name_en,first_name_ar'])
            ->orderByDesc('issue_date')->get()]);
    }

    /**
     * POST /parent/payments/checkout {invoice_ids}: records a pending card
     * payment for the balances and returns the gateway's payment page.
     * The invoices change only when the signed webhook confirms payment.
     */
    public function checkout(Request $request): JsonResponse
    {
        $data = $request->validate(['invoice_ids' => ['required', 'array', 'min:1', 'max:20'], 'invoice_ids.*' => ['uuid', 'distinct']]);
        $gatewayName = (string) config('preschool.payments.default');
        $gatewayClass = config("preschool.payments.gateways.$gatewayName");
        abort_unless($gatewayClass, 503, 'Online payment is not available yet. Please pay at the school office.');

        $families = $this->access->familyIds($request->user());
        $invoices = Invoice::query()->whereIn('id', $data['invoice_ids'])->whereIn('family_id', $families)
            ->whereIn('status', ['ISSUED', 'PARTIALLY_PAID', 'OVERDUE'])->get();
        if ($invoices->count() !== count($data['invoice_ids'])) {
            throw ValidationException::withMessages(['invoice_ids' => ['Choose open invoices of your family.']]);
        }
        if ($invoices->pluck('school_id')->unique()->count() > 1) {
            throw ValidationException::withMessages(['invoice_ids' => ['Pay invoices of one branch at a time.']]);
        }

        $payment = DB::transaction(function () use ($invoices, $gatewayName, $request) {
            $total = $invoices->sum(fn ($i) => Money::toFils($i->balance_due));
            $payment = Payment::query()->create([
                'school_id' => $invoices->first()->school_id,
                'family_id' => $invoices->first()->family_id,
                'payer_guardian_id' => $this->access->guardianIds($request->user())->first(),
                'amount' => Money::format($total),
                'currency' => 'AED',
                'method' => 'CARD_ONLINE',
                'status' => 'PENDING',
                'gateway' => $gatewayName,
                'gateway_order_ref' => 'ORD-'.Str::upper(Str::random(16)),
            ]);
            foreach ($invoices as $invoice) {
                PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $invoice->balance_due]);
            }

            return $payment;
        });

        $url = app($gatewayClass)->createCheckout($payment, rtrim((string) config('preschool.frontend_url'), '/').'/parent/payments/'.$payment->id);

        return response()->json(['data' => ['payment_id' => $payment->id, 'amount' => $payment->amount, 'checkout_url' => $url]], 201);
    }

    /** @return array{0: string, 1: string} */
    private function range(Request $request, int $days): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $to = $request->query('to', now('Asia/Dubai')->toDateString());
        $from = $request->query('from', now('Asia/Dubai')->subDays($days)->toDateString());

        return [$from, $to];
    }
}
