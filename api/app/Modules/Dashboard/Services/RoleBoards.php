<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\Iam\Models\User;
use App\Modules\Parent\Services\ParentAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers and lists for the dashboards of roles other than the school admin:
 * principal, admissions, accounts, teacher, reception, driver and parent.
 * Teachers see only their own classes, drivers their own routes and parents
 * their own children. Branch-wide numbers count only the branches the user
 * can see, as the admin dashboard does.
 */
class RoleBoards
{
    private string $tenantId;

    private string $today;

    /** @var list<string>|null */
    private ?array $sections = null;

    /** @var list<string>|null */
    private ?array $children = null;

    public function __construct(private User $user, private ?array $schoolIds)
    {
        $this->tenantId = $user->tenant_id;
        $this->today = now('Asia/Dubai')->toDateString();
    }

    public function tile(string $key): array
    {
        return match ($key) {
            'lesson_plans_to_approve' => ['value' => $this->schoolFilter($this->lessonPlans()->where('lesson_plans.status', 'SUBMITTED'), 'class_sections.school_id')->count()],
            'leave_requests_pending' => ['value' => $this->schoolFilter($this->leave()->where('leave_requests.status', 'PENDING'), 'staff.school_id')->count()],
            'observations_week' => $this->observations(false),
            'converted_month' => $this->convertedMonth(),
            'tours_week' => ['value' => $this->visits(Carbon::parse($this->today)->addDays(6)->toDateString())->count()],
            'offers_out' => ['value' => $this->applications(['OFFERED'])->count()],
            'waitlisted' => ['value' => $this->applications(['WAITLISTED'])->count()],
            'lost_month' => ['value' => $this->leads()->where('status', 'LOST')->where('updated_at', '>=', $this->monthStartUtc())->count()],
            'collected_month' => $this->collectedMonth(),
            'invoices_due_week' => $this->money($this->invoices()->whereIn('status', ['ISSUED', 'PARTIALLY_PAID'])->whereBetween('due_date', [$this->today, Carbon::parse($this->today)->addDays(6)->toDateString()]), 'balance_due'),
            'invoices_draft' => ['value' => $this->invoices()->where('status', 'DRAFT')->count()],
            'refunds_to_pay' => $this->money($this->refunds()->where('refunds.status', 'APPROVED'), 'refunds.amount'),
            'discounts_pending' => ['value' => $this->schoolFilter(DB::table('student_discounts')->join('students', 'students.id', '=', 'student_discounts.student_id')
                ->where('student_discounts.tenant_id', $this->tenantId)->where('student_discounts.status', 'PENDING'), 'students.school_id')->count()],
            'payments_pending' => $this->money($this->schoolFilter(DB::table('payments')->where('tenant_id', $this->tenantId)->where('status', 'PENDING')), 'amount'),
            'class_present' => $this->classPresent(),
            'daily_logs_to_write' => $this->dailyLogsToWrite(),
            'unread_messages' => $this->unreadMessages(),
            'my_observations_week' => $this->observations(true),
            'lesson_plans_next_week' => $this->lessonPlansNextWeek(),
            'class_allergies' => $this->classAllergies(),
            'class_picked_up' => ['value' => $this->attendanceToday($this->mySections())->whereNotNull('student_attendance.check_out_at')->count()],
            'picked_up' => ['value' => $this->schoolFilter($this->attendanceToday(null)->whereNotNull('student_attendance.check_out_at'), 'class_sections.school_id')->count()],
            'late_arrivals' => ['value' => $this->schoolFilter($this->attendanceToday(null)->where('student_attendance.status', 'LATE'), 'class_sections.school_id')->count()],
            'tours_today' => ['value' => $this->visits($this->today)->count()],
            'trips_today' => $this->tripsToday(),
            'children_on_board' => $this->onBoard(),
            'next_stop' => $this->nextStop(),
            'not_riding' => ['value' => $this->myTripEvents()->where('trip_events.type', 'ABSENT')->distinct()->count('trip_events.student_id')],
            'children_today' => $this->childrenToday(),
            'fees_due' => $this->feesDue(),
            'daily_logs_week' => ['value' => DB::table('daily_logs')->where('tenant_id', $this->tenantId)->whereIn('student_id', $this->myChildren())->whereNotNull('published_at')
                ->whereBetween('log_date', [Carbon::parse($this->today)->subDays(6)->toDateString(), $this->today])->count()],
            'attendance_term' => $this->attendanceTerm(),
        };
    }

    /** The blocks on the right for this view, each a short list with a count and a link. */
    public function lists(string $view): array
    {
        $groups = match ($view) {
            'admissions' => [$this->followUpsList()],
            'accounts' => [$this->refundsList(), $this->overdueList(), $this->draftList()],
            'teacher' => [$this->allergyList(), $this->activitiesList(), $this->messagesList()],
            'reception' => [$this->toursList(), $this->lateList(), $this->followUpsList()],
            'driver' => [$this->stopsList()],
            'parent' => [$this->dailyLogList(), $this->parentInvoiceList(), $this->messagesList()],
            default => [],
        };

        return array_values(array_filter($groups, fn ($g) => $g !== null && $g['count'] > 0));
    }

    // ---- Principal, admissions and accounts ----------------------------------

    private function observations(bool $mine): array
    {
        $q = DB::table('development_observations')->join('students', 'students.id', '=', 'development_observations.student_id')
            ->where('development_observations.tenant_id', $this->tenantId)->whereNull('development_observations.deleted_at')
            ->whereBetween('development_observations.observed_on', [Carbon::parse($this->today)->subDays(6)->toDateString(), $this->today]);
        $q = $mine ? $q->where('development_observations.observer_id', $this->user->id) : $this->schoolFilter($q, 'students.school_id');

        return ['value' => (clone $q)->count(), 'shared' => $q->where('development_observations.shared_with_parent', true)->count()];
    }

    private function convertedMonth(): array
    {
        $start = $this->monthStartUtc();

        return ['value' => $this->leads()->where('status', 'CONVERTED')->where('converted_at', '>=', $start)->count(), 'of' => $this->leads()->where('created_at', '>=', $start)->count()];
    }

    private function collectedMonth(): array
    {
        $paid = $this->schoolFilter(DB::table('payments')->where('tenant_id', $this->tenantId)->whereIn('status', ['SUCCEEDED', 'PARTIALLY_REFUNDED'])
            ->whereBetween('paid_at', [$this->monthStartUtc(), $this->dayBoundsUtc($this->today)[1]]));
        $monthStart = Carbon::parse($this->today)->startOfMonth();
        $due = $this->invoices()->whereNotIn('status', ['DRAFT', 'VOID'])->whereBetween('due_date', [$monthStart->toDateString(), $monthStart->copy()->endOfMonth()->toDateString()])->sum('total');

        return ['value' => (clone $paid)->count(), 'amount' => $this->decimal($paid->sum('amount')), 'due' => $this->decimal($due), 'currency' => 'AED'];
    }

    // ---- Teacher ---------------------------------------------------------------

    private function classPresent(): array
    {
        $enrolled = $this->enrolled($this->mySections())->distinct()->count('enrollments.student_id');
        $marked = $this->attendanceToday($this->mySections());
        $present = (clone $marked)->whereIn('student_attendance.status', ['PRESENT', 'LATE', 'HALF_DAY'])->count();

        return ['value' => $present, 'of' => $enrolled, 'not_marked' => max(0, $enrolled - $marked->count())];
    }

    private function dailyLogsToWrite(): array
    {
        $present = $this->attendanceToday($this->mySections())->whereIn('student_attendance.status', ['PRESENT', 'LATE', 'HALF_DAY'])->pluck('student_attendance.student_id');
        $written = DB::table('daily_logs')->where('tenant_id', $this->tenantId)->whereDate('log_date', $this->today)->whereIn('student_id', $present)->count();

        return ['value' => max(0, $present->count() - $written), 'of' => $present->count()];
    }

    private function lessonPlansNextWeek(): array
    {
        $monday = Carbon::parse($this->today)->startOfWeek(Carbon::MONDAY)->addWeek()->toDateString();
        $sections = $this->mySections();
        $planned = DB::table('lesson_plans')->where('tenant_id', $this->tenantId)->whereNull('deleted_at')->whereIn('class_section_id', $sections)
            ->whereDate('week_start', $monday)->distinct()->count('class_section_id');

        return ['value' => $planned, 'of' => count($sections)];
    }

    private function classAllergies(): array
    {
        $q = $this->allergies();

        return ['value' => (clone $q)->distinct()->count('allergies.student_id'), 'severe' => $q->whereIn('allergies.severity', ['SEVERE', 'LIFE_THREATENING'])->distinct()->count('allergies.student_id')];
    }

    private function unreadMessages(): array
    {
        $unread = $this->unreadByConversation();

        return ['value' => $unread->sum(), 'conversations' => $unread->filter()->count()];
    }

    // ---- Driver ----------------------------------------------------------------

    private function tripsToday(): array
    {
        $trips = $this->myTrips()->get(['trips.status']);
        $of = $trips->count() ?: $this->myRoutes()->count() * 2;

        return ['value' => $trips->where('status', 'COMPLETED')->count(), 'of' => $of];
    }

    private function onBoard(): array
    {
        $trip = $this->currentTrip();
        if (! $trip) {
            return ['value' => 0, 'of' => 0];
        }
        $events = DB::table('trip_events')->where('trip_id', $trip->id)->get(['student_id', 'type']);
        $boarded = $events->where('type', 'BOARDED')->pluck('student_id')->unique();
        $dropped = $events->where('type', 'DROPPED')->pluck('student_id')->unique();

        return ['value' => $boarded->diff($dropped)->count(), 'of' => $this->riderIds($trip)->count(), 'direction' => $trip->direction];
    }

    private function nextStop(): array
    {
        $stop = $this->stopsAhead()->first();

        return $stop ? ['value' => 1, 'name' => $stop['name'], 'time' => $stop['time'], 'children' => $stop['children']] : ['value' => 0];
    }

    // ---- Parent ----------------------------------------------------------------

    private function childrenToday(): array
    {
        $children = DB::table('students')->whereIn('id', $this->myChildren())->where('tenant_id', $this->tenantId)->whereNull('deleted_at')
            ->orderBy('date_of_birth')->get(['id', 'first_name_en', 'first_name_ar']);
        $marks = DB::table('student_attendance')->where('tenant_id', $this->tenantId)->whereIn('student_id', $children->pluck('id'))->whereDate('date', $this->today)
            ->get(['student_id', 'status', 'check_in_at', 'check_out_at'])->keyBy('student_id');

        $rows = $children->map(fn ($c) => [
            'id' => $c->id, 'name_en' => $c->first_name_en, 'name_ar' => $c->first_name_ar,
            'status' => $marks[$c->id]->status ?? null,
            'check_in_at' => $this->dubaiTime($marks[$c->id]->check_in_at ?? null),
            'check_out_at' => $this->dubaiTime($marks[$c->id]->check_out_at ?? null),
        ])->values();

        return ['value' => $rows->whereIn('status', ['PRESENT', 'LATE', 'HALF_DAY'])->count(), 'of' => $rows->count(), 'children' => $rows->all()];
    }

    private function feesDue(): array
    {
        $q = $this->familyInvoices()->whereIn('status', ['ISSUED', 'PARTIALLY_PAID', 'OVERDUE']);

        return ['value' => (clone $q)->count(), 'amount' => $this->decimal((clone $q)->sum('balance_due')), 'currency' => 'AED', 'next_due' => $q->min('due_date')];
    }

    private function attendanceTerm(): array
    {
        $term = DB::table('terms')->where('tenant_id', $this->tenantId)->whereDate('start_date', '<=', $this->today)->whereDate('end_date', '>=', $this->today)->first();
        $from = $term->start_date ?? Carbon::parse($this->today)->subDays(29)->toDateString();
        $marks = DB::table('student_attendance')->where('tenant_id', $this->tenantId)->whereIn('student_id', $this->myChildren())
            ->whereBetween('date', [substr((string) $from, 0, 10), $this->today]);
        $total = (clone $marks)->count();
        $present = $marks->whereIn('status', ['PRESENT', 'LATE', 'HALF_DAY'])->count();

        return ['value' => $total ? (int) round($present / $total * 100) : null, 'marked' => $total];
    }

    // ---- Lists -------------------------------------------------------------------

    private function followUpsList(): ?array
    {
        if (! $this->user->hasPermission('crm.follow_up.read')) {
            return null;
        }
        $q = $this->followUps()->where('follow_ups.due_at', '<=', $this->dayBoundsUtc($this->today)[1]);

        return ['type' => 'follow_ups', 'count' => (clone $q)->count(), 'link' => '/leads?follow_up=due', 'items' => $q->orderBy('follow_ups.due_at')->limit(5)
            ->get(['follow_ups.id', 'follow_ups.lead_id', DB::raw("CONCAT(leads.parent_first_name, ' ', COALESCE(leads.parent_last_name, '')) as title"), 'follow_ups.type as kind', 'follow_ups.due_at as at'])
            ->map(fn ($r) => (array) $r + ['late' => Carbon::parse($r->at)->lt(now())])->all()];
    }

    private function toursList(): ?array
    {
        if (! $this->user->hasPermission('crm.follow_up.read')) {
            return null;
        }
        $q = $this->visits($this->today);

        return ['type' => 'tours', 'count' => (clone $q)->count(), 'link' => '/leads?follow_up=visit', 'items' => $q->orderBy('follow_ups.due_at')->limit(5)
            ->get(['follow_ups.id', 'follow_ups.lead_id', DB::raw("CONCAT(leads.parent_first_name, ' ', COALESCE(leads.parent_last_name, '')) as title"), 'follow_ups.due_at as at'])->map(fn ($r) => (array) $r)->all()];
    }

    private function lateList(): ?array
    {
        if (! $this->user->hasPermission('attendance.student.read')) {
            return null;
        }
        $q = $this->schoolFilter($this->attendanceToday(null)->where('student_attendance.status', 'LATE'), 'class_sections.school_id')
            ->join('students', 'students.id', '=', 'student_attendance.student_id');

        return ['type' => 'late', 'count' => (clone $q)->count(), 'link' => '/attendance?status=LATE', 'items' => $q->orderBy('student_attendance.check_in_at')->limit(5)
            ->get(['student_attendance.id', DB::raw("CONCAT(students.first_name_en, ' ', COALESCE(students.last_name_en, '')) as title"), 'class_sections.name as detail', 'student_attendance.check_in_at as at'])
            ->map(fn ($r) => (array) $r)->all()];
    }

    private function refundsList(): ?array
    {
        if (! $this->user->hasPermission('finance.refund.read')) {
            return null;
        }
        $q = $this->refunds()->where('refunds.status', 'APPROVED');

        return ['type' => 'refunds_to_pay', 'count' => (clone $q)->count(), 'link' => '/refunds?status=APPROVED', 'items' => $q->orderBy('refunds.approved_at')->limit(5)
            ->get(['refunds.id', 'refunds.refund_no as title', 'refunds.amount', 'refunds.reason as detail'])->map(fn ($r) => (array) $r)->all()];
    }

    private function overdueList(): ?array
    {
        if (! $this->user->hasPermission('finance.invoice.read')) {
            return null;
        }
        $q = $this->invoices()->where('invoices.status', 'OVERDUE')->leftJoin('families', 'families.id', '=', 'invoices.family_id');

        return ['type' => 'overdue', 'count' => (clone $q)->count(), 'link' => '/invoices?status=OVERDUE', 'items' => $q->orderBy('invoices.due_date')->limit(5)
            ->get(['invoices.id', 'invoices.invoice_no as title', 'families.name as detail', 'invoices.balance_due as amount', 'invoices.due_date as at'])->map(fn ($r) => (array) $r)->all()];
    }

    private function draftList(): ?array
    {
        if (! $this->user->hasPermission('finance.invoice.read')) {
            return null;
        }
        $q = $this->invoices()->where('invoices.status', 'DRAFT');

        return ['type' => 'drafts', 'count' => (clone $q)->count(), 'link' => '/invoices?status=DRAFT', 'items' => $q->orderBy('invoices.due_date')->limit(5)
            ->get(['invoices.id', 'invoices.invoice_no as title', 'invoices.installment_label as detail', 'invoices.total as amount', 'invoices.due_date as at'])->map(fn ($r) => (array) $r)->all()];
    }

    private function allergyList(): ?array
    {
        if (! $this->user->hasPermission('students.medical.read')) {
            return null;
        }
        $q = $this->allergies()->join('students', 'students.id', '=', 'allergies.student_id');

        return ['type' => 'allergies', 'count' => (clone $q)->count(), 'link' => '/students', 'items' => $q
            ->orderByRaw("FIELD(allergies.severity, 'LIFE_THREATENING', 'SEVERE', 'MODERATE', 'MILD')")->limit(5)
            ->get(['allergies.id', DB::raw("CONCAT(students.first_name_en, ' ', COALESCE(students.last_name_en, '')) as title"), 'allergies.allergen as detail', 'allergies.severity as kind', 'allergies.action_plan as note'])
            ->map(fn ($r) => (array) $r)->all()];
    }

    private function activitiesList(): ?array
    {
        [$start, $end] = $this->dayBoundsUtc($this->today);
        $q = DB::table('activities')->where('tenant_id', $this->tenantId)->whereNull('deleted_at')->whereIn('class_section_id', $this->mySections())
            ->whereBetween('starts_at', [$start, $end]);

        return ['type' => 'activities', 'count' => (clone $q)->count(), 'link' => '/activities', 'items' => $q->orderBy('starts_at')->limit(5)
            ->get(['id', 'title', 'location as detail', 'starts_at as at'])->map(fn ($r) => (array) $r)->all()];
    }

    private function messagesList(): ?array
    {
        $unread = $this->unreadByConversation()->filter();
        if ($unread->isEmpty()) {
            return null;
        }
        $items = DB::table('conversations')->whereIn('id', $unread->keys())->orderByDesc('last_message_at')->limit(5)->get(['id', 'subject as title', 'last_message_at as at'])
            ->map(fn ($r) => (array) $r + ['unread' => $unread[$r->id]])->all();

        return ['type' => 'messages', 'count' => $unread->sum(), 'link' => '/messages', 'items' => $items];
    }

    private function stopsList(): ?array
    {
        $stops = $this->stopsAhead();
        $trip = $this->currentTrip();

        return ['type' => 'stops', 'count' => $stops->count(), 'link' => '/driver', 'direction' => $trip->direction ?? null, 'items' => $stops->take(6)->values()->all()];
    }

    private function dailyLogList(): ?array
    {
        $q = DB::table('daily_logs')->join('students', 'students.id', '=', 'daily_logs.student_id')
            ->where('daily_logs.tenant_id', $this->tenantId)->whereIn('daily_logs.student_id', $this->myChildren())->whereNotNull('daily_logs.published_at')
            ->whereBetween('daily_logs.log_date', [Carbon::parse($this->today)->subDays(2)->toDateString(), $this->today]);

        return ['type' => 'daily_logs', 'count' => (clone $q)->count(), 'link' => '/portal', 'items' => $q->orderByDesc('daily_logs.log_date')->limit(4)
            ->get(['daily_logs.id', 'students.first_name_en as title', 'students.first_name_ar as title_ar', 'daily_logs.teacher_note as detail', 'daily_logs.log_date as at'])
            ->map(fn ($r) => (array) $r)->all()];
    }

    private function parentInvoiceList(): ?array
    {
        $q = $this->familyInvoices()->whereIn('status', ['ISSUED', 'PARTIALLY_PAID', 'OVERDUE']);

        return ['type' => 'invoices', 'count' => (clone $q)->count(), 'link' => '/portal/invoices', 'items' => $q->orderBy('due_date')->limit(5)
            ->get(['id', 'invoice_no as title', 'installment_label as detail', 'balance_due as amount', 'due_date as at', 'status as kind'])->map(fn ($r) => (array) $r)->all()];
    }

    // ---- Queries -------------------------------------------------------------------

    private function leads(): Builder
    {
        return $this->schoolFilter(DB::table('leads')->where('tenant_id', $this->tenantId)->whereNull('deleted_at'));
    }

    private function followUps(): Builder
    {
        return $this->schoolFilter(
            DB::table('follow_ups')->join('leads', 'leads.id', '=', 'follow_ups.lead_id')
                ->where('follow_ups.tenant_id', $this->tenantId)->where('follow_ups.status', 'PENDING')->whereNull('leads.deleted_at'),
            'leads.school_id',
        );
    }

    /** Pending visit follow-ups (tours) due from the start of today up to the end of the given day. */
    private function visits(string $until): Builder
    {
        return $this->followUps()->where('follow_ups.type', 'VISIT')
            ->whereBetween('follow_ups.due_at', [$this->dayBoundsUtc($this->today)[0], $this->dayBoundsUtc($until)[1]]);
    }

    private function applications(array $statuses): Builder
    {
        return $this->schoolFilter(DB::table('admission_applications')->where('tenant_id', $this->tenantId)->whereNull('deleted_at')->whereIn('status', $statuses));
    }

    private function invoices(): Builder
    {
        return $this->schoolFilter(DB::table('invoices')->where('invoices.tenant_id', $this->tenantId), 'invoices.school_id');
    }

    private function refunds(): Builder
    {
        return $this->schoolFilter(
            DB::table('refunds')->join('invoices', 'invoices.id', '=', 'refunds.invoice_id')->where('refunds.tenant_id', $this->tenantId),
            'invoices.school_id',
        );
    }

    private function lessonPlans(): Builder
    {
        return DB::table('lesson_plans')->join('class_sections', 'class_sections.id', '=', 'lesson_plans.class_section_id')
            ->where('lesson_plans.tenant_id', $this->tenantId)->whereNull('lesson_plans.deleted_at');
    }

    private function leave(): Builder
    {
        return DB::table('leave_requests')->join('staff', 'staff.id', '=', 'leave_requests.staff_id')->where('leave_requests.tenant_id', $this->tenantId);
    }

    /** Today's attendance marks, in the given class sections or (null) every section. */
    private function attendanceToday(?array $sections): Builder
    {
        return DB::table('student_attendance')->join('class_sections', 'class_sections.id', '=', 'student_attendance.class_section_id')
            ->where('student_attendance.tenant_id', $this->tenantId)->whereDate('student_attendance.date', $this->today)
            ->when($sections !== null, fn ($q) => $q->whereIn('student_attendance.class_section_id', $sections));
    }

    private function enrolled(array $sections): Builder
    {
        return DB::table('enrollments')->where('tenant_id', $this->tenantId)->where('status', 'ACTIVE')->whereIn('class_section_id', $sections);
    }

    private function allergies(): Builder
    {
        $children = $this->enrolled($this->mySections())->pluck('student_id');

        return DB::table('allergies')->where('allergies.tenant_id', $this->tenantId)->whereIn('allergies.student_id', $children);
    }

    /** Class sections the user teaches now. */
    private function mySections(): array
    {
        return $this->sections ??= DB::table('class_teachers')->join('staff', 'staff.id', '=', 'class_teachers.staff_id')
            ->where('class_teachers.tenant_id', $this->tenantId)->where('staff.user_id', $this->user->id)
            ->where(fn ($q) => $q->whereNull('class_teachers.end_date')->orWhere('class_teachers.end_date', '>=', $this->today))
            ->pluck('class_teachers.class_section_id')->unique()->values()->all();
    }

    private function myChildren(): array
    {
        return $this->children ??= app(ParentAccess::class)->childIds($this->user)->all();
    }

    private function familyInvoices(): Builder
    {
        $families = app(ParentAccess::class)->familyIds($this->user);

        return DB::table('invoices')->where('tenant_id', $this->tenantId)
            ->where(fn ($q) => $q->whereIn('family_id', $families)->orWhereIn('student_id', $this->myChildren()));
    }

    /** Unread messages for this user, keyed by conversation. */
    private function unreadByConversation(): Collection
    {
        $lastRead = DB::table('conversation_participants')->where('tenant_id', $this->tenantId)->where('user_id', $this->user->id)->pluck('last_read_at', 'conversation_id');
        if ($lastRead->isEmpty()) {
            return collect();
        }

        return DB::table('messages')->whereIn('conversation_id', $lastRead->keys())->whereNull('deleted_at')->where('sender_id', '!=', $this->user->id)
            ->get(['conversation_id', 'created_at'])->groupBy('conversation_id')
            ->map(fn ($msgs, $id) => $msgs->filter(fn ($m) => ! $lastRead[$id] || Carbon::parse($m->created_at)->gt(Carbon::parse($lastRead[$id])))->count());
    }

    private function myStaffIds(): Collection
    {
        return DB::table('staff')->where('tenant_id', $this->tenantId)->where('user_id', $this->user->id)->whereNull('deleted_at')->pluck('id');
    }

    private function myRoutes(): Builder
    {
        return DB::table('transport_routes')->where('tenant_id', $this->tenantId)->where('is_active', true)->whereIn('driver_id', $this->myStaffIds());
    }

    private function myTrips(): Builder
    {
        $staff = $this->myStaffIds();

        return DB::table('trips')->where('trips.tenant_id', $this->tenantId)->whereDate('trips.trip_date', $this->today)
            ->where(fn ($q) => $q->whereIn('trips.driver_id', $staff)->orWhereIn('trips.route_id', $this->myRoutes()->select('id')));
    }

    private function myTripEvents(): Builder
    {
        return DB::table('trip_events')->whereIn('trip_id', $this->myTrips()->select('trips.id'));
    }

    /** The trip under way, else the next one not yet started today. */
    private function currentTrip(): ?object
    {
        return $this->myTrips()->where('trips.status', 'IN_PROGRESS')->first()
            ?? $this->myTrips()->where('trips.status', 'SCHEDULED')->orderByRaw("FIELD(trips.direction, 'PICKUP', 'DROP', 'BOTH')")->first();
    }

    private function riders(object $trip): Collection
    {
        return DB::table('student_transport')->where('tenant_id', $this->tenantId)->where('route_id', $trip->route_id)->whereNull('end_date')
            ->whereIn('direction', [$trip->direction, 'BOTH'])->get(['student_id', 'stop_id']);
    }

    private function riderIds(object $trip): Collection
    {
        return $this->riders($trip)->pluck('student_id')->unique();
    }

    /** Stops on the current trip that still have a child to collect or drop, in order. */
    private function stopsAhead(): Collection
    {
        $trip = $this->currentTrip();
        if (! $trip) {
            return collect();
        }
        $riders = $this->riders($trip);
        $done = DB::table('trip_events')->where('trip_id', $trip->id)
            ->whereIn('type', $trip->direction === 'DROP' ? ['DROPPED', 'ABSENT'] : ['BOARDED', 'ABSENT'])->pluck('student_id')->unique();
        $names = DB::table('students')->whereIn('id', $riders->pluck('student_id'))->pluck('first_name_en', 'id');
        $timeColumn = $trip->direction === 'DROP' ? 'drop_time' : 'pickup_time';

        return DB::table('route_stops')->where('route_id', $trip->route_id)->orderBy('sequence')->get(['id', 'name', 'pickup_time', 'drop_time'])
            ->map(function ($stop) use ($riders, $done, $names, $timeColumn) {
                $waiting = $riders->where('stop_id', $stop->id)->pluck('student_id')->unique()->reject(fn ($id) => $done->contains($id));

                return ['id' => $stop->id, 'name' => $stop->name, 'time' => $stop->{$timeColumn} ? substr((string) $stop->{$timeColumn}, 0, 5) : null,
                    'children' => $waiting->count(), 'detail' => $waiting->map(fn ($id) => $names[$id] ?? null)->filter()->implode(', ')];
            })
            ->filter(fn ($s) => $s['children'] > 0)->values();
    }

    // ---- Helpers ---------------------------------------------------------------------

    private function money(Builder $q, string $column): array
    {
        return ['value' => (clone $q)->count(), 'amount' => $this->decimal($q->sum($column)), 'currency' => 'AED'];
    }

    private function decimal(mixed $n): string
    {
        return number_format((float) $n, 2, '.', '');
    }

    private function schoolFilter(Builder $q, string $column = 'school_id'): Builder
    {
        return $this->schoolIds === null ? $q : $q->whereIn($column, $this->schoolIds);
    }

    private function monthStartUtc(): string
    {
        return $this->dayBoundsUtc(Carbon::parse($this->today)->startOfMonth()->toDateString())[0];
    }

    private function dubaiTime(?string $utc): ?string
    {
        return $utc ? Carbon::parse($utc, 'UTC')->setTimezone('Asia/Dubai')->format('H:i') : null;
    }

    private function dayBoundsUtc(string $date): array
    {
        $start = Carbon::parse($date, 'Asia/Dubai')->startOfDay()->utc();

        return [$start->format('Y-m-d H:i:s.v'), $start->copy()->addDay()->subMillisecond()->format('Y-m-d H:i:s.v')];
    }
}
