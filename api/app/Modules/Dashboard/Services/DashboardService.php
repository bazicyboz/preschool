<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\Dashboard\Models\UserPreference;
use App\Modules\Iam\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard each login opens on: today's numbers up top, what waits on
 * the user (approvals for managers, a short list for other roles), then two
 * short trends for the office roles. Which tiles a user gets depends on their
 * role's view; every tile and approval also needs its permission, and counts
 * only the branches the user can see. Each user arranges their own layout.
 */
class DashboardService
{
    public const LAYOUT_KEY = 'dashboard.layout';

    /** Tile key => [permission (any of), link]. */
    public const TILES = [
        'children_present' => ['attendance.student.read', '/attendance'],
        'staff_in' => ['attendance.staff.read', '/attendance/staff'],
        'fees_overdue' => ['finance.invoice.read', '/invoices?status=OVERDUE'],
        'new_enquiries' => ['crm.lead.read', '/leads'],
        'follow_ups_due' => ['crm.follow_up.read', '/leads?follow_up=due'],
        'applications_to_review' => ['admissions.application.read', '/applications'],
        'collected_today' => ['finance.payment.read', '/payments'],
        'leave_today' => ['staff.leave.read', '/leave-requests'],
        'lesson_plans_to_approve' => ['academics.lesson_plan.approve', '/lesson-plans?status=SUBMITTED'],
        'leave_requests_pending' => ['staff.leave.approve', '/leave-requests?status=PENDING'],
        'observations_week' => ['academics.observation.read', '/observations'],
        'converted_month' => ['crm.lead.read', '/leads?status=CONVERTED'],
        'tours_week' => ['crm.follow_up.read', '/leads?follow_up=visit'],
        'offers_out' => ['admissions.application.read', '/applications?status=OFFERED'],
        'waitlisted' => ['admissions.application.read', '/applications?status=WAITLISTED'],
        'lost_month' => ['crm.lead.read', '/leads?status=LOST'],
        'collected_month' => ['finance.payment.read', '/payments'],
        'invoices_due_week' => ['finance.invoice.read', '/invoices?status=ISSUED'],
        'invoices_draft' => ['finance.invoice.read', '/invoices?status=DRAFT'],
        'refunds_to_pay' => ['finance.refund.read', '/refunds?status=APPROVED'],
        'discounts_pending' => ['finance.discount.read', '/discounts?status=PENDING'],
        'payments_pending' => ['finance.payment.read', '/payments?status=PENDING'],
        'class_present' => ['attendance.student.read', '/attendance'],
        'daily_logs_to_write' => ['academics.daily_log.create', '/daily-logs'],
        'unread_messages' => [['communication.message.read', 'portal.message.read'], '/messages'],
        'my_observations_week' => ['academics.observation.read', '/observations'],
        'lesson_plans_next_week' => ['academics.lesson_plan.read', '/lesson-plans'],
        'class_allergies' => ['students.medical.read', '/students'],
        'class_picked_up' => ['attendance.student.read', '/attendance'],
        'picked_up' => ['attendance.student.read', '/attendance'],
        'late_arrivals' => ['attendance.student.read', '/attendance?status=LATE'],
        'tours_today' => ['crm.follow_up.read', '/leads?follow_up=visit'],
        'trips_today' => ['transport.trip.read', '/driver'],
        'children_on_board' => ['transport.trip.read', '/driver'],
        'next_stop' => ['transport.trip.read', '/driver'],
        'not_riding' => ['transport.trip.read', '/driver'],
        'children_today' => ['portal.child.read', '/portal'],
        'fees_due' => ['portal.invoice.read', '/portal/invoices'],
        'daily_logs_week' => ['portal.child.read', '/portal'],
        'attendance_term' => ['portal.child.read', '/portal'],
    ];

    /**
     * Each login's dashboard: its tiles in their default order, and how many
     * of them show before the user customises it.
     */
    public const VIEWS = [
        'admin' => ['visible' => 6, 'tiles' => ['children_present', 'staff_in', 'fees_overdue', 'new_enquiries', 'follow_ups_due', 'applications_to_review', 'collected_today', 'leave_today']],
        'principal' => ['visible' => 8, 'tiles' => ['children_present', 'staff_in', 'applications_to_review', 'lesson_plans_to_approve', 'leave_requests_pending', 'observations_week', 'fees_overdue', 'leave_today', 'collected_today', 'new_enquiries']],
        'admissions' => ['visible' => 8, 'tiles' => ['new_enquiries', 'follow_ups_due', 'applications_to_review', 'converted_month', 'tours_week', 'offers_out', 'waitlisted', 'lost_month']],
        'accounts' => ['visible' => 8, 'tiles' => ['collected_today', 'fees_overdue', 'collected_month', 'invoices_due_week', 'refunds_to_pay', 'discounts_pending', 'invoices_draft', 'payments_pending']],
        'teacher' => ['visible' => 7, 'tiles' => ['class_present', 'daily_logs_to_write', 'unread_messages', 'my_observations_week', 'lesson_plans_next_week', 'class_allergies', 'class_picked_up']],
        'reception' => ['visible' => 6, 'tiles' => ['children_present', 'picked_up', 'late_arrivals', 'new_enquiries', 'follow_ups_due', 'tours_today']],
        'driver' => ['visible' => 4, 'tiles' => ['trips_today', 'children_on_board', 'next_stop', 'not_riding']],
        'parent' => ['visible' => 5, 'tiles' => ['children_today', 'fees_due', 'unread_messages', 'daily_logs_week', 'attendance_term']],
    ];

    /** Which dashboard a role opens on; a user with several roles gets the first that matches. */
    public const ROLE_VIEWS = [
        'school_admin' => 'admin', 'principal' => 'principal', 'accountant' => 'accounts', 'admission_officer' => 'admissions',
        'receptionist' => 'reception', 'teacher' => 'teacher', 'driver' => 'driver', 'parent' => 'parent',
    ];

    /** Views that show the 14-day charts. */
    private const TREND_VIEWS = ['admin', 'principal', 'admissions', 'accounts'];

    private ?string $view = null;

    private ?RoleBoards $boards = null;

    private string $tenantId;

    private ?array $schoolIds;

    private string $today;

    public function __construct(private User $user, ?array $schoolIds)
    {
        $this->tenantId = $user->tenant_id;
        $this->schoolIds = $schoolIds;
        $this->today = now('Asia/Dubai')->toDateString();
    }

    /** The tiles this user may see, in their saved order, each marked visible or not. */
    public function layout(): array
    {
        $view = self::VIEWS[$this->view()];
        $allowed = array_values(array_filter($view['tiles'], fn ($key) => $this->can(self::TILES[$key][0])));
        $defaults = array_slice($view['tiles'], 0, $view['visible']);
        $saved = UserPreference::query()->where('user_id', $this->user->id)->where('key', $this->layoutKey())->value('value');

        $rows = [];
        foreach ($saved['tiles'] ?? [] as $tile) {
            if (in_array($tile['key'] ?? null, $allowed, true) && ! isset($rows[$tile['key']])) {
                $rows[$tile['key']] = ['key' => $tile['key'], 'visible' => (bool) ($tile['visible'] ?? true)];
            }
        }
        // Tiles the user has never arranged (new ones, or a first visit) go at the end with the default visibility.
        foreach ($allowed as $key) {
            $rows[$key] ??= ['key' => $key, 'visible' => in_array($key, $defaults, true)];
        }

        return ['view' => $this->view(), 'tiles' => array_values($rows), 'customised' => $saved !== null];
    }

    public function saveLayout(array $tiles): array
    {
        UserPreference::query()->updateOrCreate(
            ['user_id' => $this->user->id, 'key' => $this->layoutKey()],
            ['value' => ['tiles' => array_map(fn ($t) => ['key' => $t['key'], 'visible' => (bool) $t['visible']], $tiles)]],
        );

        return $this->layout();
    }

    public function resetLayout(): array
    {
        UserPreference::query()->where('user_id', $this->user->id)->where('key', $this->layoutKey())->delete();

        return $this->layout();
    }

    public function build(): array
    {
        $layout = $this->layout();
        $tiles = [];
        foreach ($layout['tiles'] as $row) {
            $tiles[] = $row + $this->tile($row['key']) + ['link' => self::TILES[$row['key']][1]];
        }

        return [
            'date' => $this->today,
            'view' => $layout['view'],
            'tiles' => $tiles,
            'customised' => $layout['customised'],
            'approvals' => $this->approvals(),
            'lists' => array_map(fn ($group) => ['items' => array_map(fn ($item) => $this->isoTimes($item), $group['items'])] + $group, $this->boards()->lists($this->view())),
            'trends' => in_array($this->view(), self::TREND_VIEWS, true) ? $this->trends() : (object) [],
        ];
    }

    /** The dashboard this user opens on, from their roles; a custom role gets the admin view, showing only what it may see. */
    public function view(): string
    {
        if ($this->view !== null) {
            return $this->view;
        }
        $roles = $this->user->roleKeys();
        foreach (self::ROLE_VIEWS as $role => $view) {
            if ($roles->contains($role)) {
                return $this->view = $view;
            }
        }

        return $this->view = 'admin';
    }

    /** Every view keeps its own layout, so a user given a new role starts that dashboard fresh. */
    private function layoutKey(): string
    {
        return $this->view() === 'admin' ? self::LAYOUT_KEY : self::LAYOUT_KEY.'.'.$this->view();
    }

    private function boards(): RoleBoards
    {
        return $this->boards ??= new RoleBoards($this->user, $this->schoolIds);
    }

    /** Stored UTC date-times go out as ISO 8601 with a Z, so the browser shows them in Dubai time; plain dates stay as they are. */
    private function isoTimes(array $item): array
    {
        foreach (['at', 'check_in_at', 'check_out_at'] as $field) {
            if (isset($item[$field]) && is_string($item[$field]) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $item[$field])) {
                $item[$field] = Carbon::parse($item[$field], 'UTC')->toIso8601ZuluString();
            }
        }

        return $item;
    }

    private function tile(string $key): array
    {
        return match ($key) {
            'children_present' => $this->childrenPresent(),
            'staff_in' => $this->staffIn(),
            'fees_overdue' => $this->feesOverdue(),
            'new_enquiries' => $this->newEnquiries(),
            'follow_ups_due' => $this->followUpsDue(),
            'applications_to_review' => ['value' => $this->schoolFilter(DB::table('admission_applications')->where('tenant_id', $this->tenantId)->whereNull('deleted_at')->whereIn('status', ['SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED']))->count()],
            'collected_today' => $this->collectedToday(),
            'leave_today' => $this->leaveToday(),
            default => $this->boards()->tile($key),
        };
    }

    private function childrenPresent(): array
    {
        $enrolled = $this->schoolFilter(
            DB::table('enrollments')->join('class_sections', 'class_sections.id', '=', 'enrollments.class_section_id')
                ->where('enrollments.tenant_id', $this->tenantId)->where('enrollments.status', 'ACTIVE'),
            'class_sections.school_id',
        );
        $marked = $this->schoolFilter(
            DB::table('student_attendance')->join('class_sections', 'class_sections.id', '=', 'student_attendance.class_section_id')
                ->where('student_attendance.tenant_id', $this->tenantId)->whereDate('student_attendance.date', $this->today),
            'class_sections.school_id',
        );
        $present = (clone $marked)->whereIn('student_attendance.status', ['PRESENT', 'LATE', 'HALF_DAY'])->count();

        return ['value' => $present, 'of' => $enrolled->distinct()->count('enrollments.student_id'), 'not_marked' => max(0, $enrolled->distinct()->count('enrollments.student_id') - $marked->count())];
    }

    private function staffIn(): array
    {
        $staff = $this->schoolFilter(DB::table('staff')->where('tenant_id', $this->tenantId)->whereNull('deleted_at')->where('status', 'ACTIVE'), 'staff.school_id');
        $in = $this->schoolFilter(
            DB::table('staff_attendance')->join('staff', 'staff.id', '=', 'staff_attendance.staff_id')
                ->where('staff_attendance.tenant_id', $this->tenantId)->whereDate('staff_attendance.date', $this->today)
                ->whereIn('staff_attendance.status', ['PRESENT', 'LATE', 'HALF_DAY']),
            'staff.school_id',
        )->count();

        return ['value' => $in, 'of' => $staff->count()];
    }

    private function feesOverdue(): array
    {
        $q = $this->schoolFilter(DB::table('invoices')->where('tenant_id', $this->tenantId)->where('status', 'OVERDUE'));

        return ['value' => (clone $q)->count(), 'amount' => number_format((float) $q->sum('balance_due'), 2, '.', ''), 'currency' => 'AED'];
    }

    private function newEnquiries(): array
    {
        $q = $this->schoolFilter(DB::table('leads')->where('tenant_id', $this->tenantId)->whereNull('deleted_at'));
        [$start, $end] = $this->dayBoundsUtc($this->today);
        $weekStart = $this->dayBoundsUtc(Carbon::parse($this->today)->subDays(6)->toDateString())[0];

        return ['value' => (clone $q)->whereBetween('created_at', [$start, $end])->count(), 'this_week' => $q->whereBetween('created_at', [$weekStart, $end])->count()];
    }

    private function followUpsDue(): array
    {
        $end = $this->dayBoundsUtc($this->today)[1];
        $q = $this->schoolFilter(
            DB::table('follow_ups')->join('leads', 'leads.id', '=', 'follow_ups.lead_id')
                ->where('follow_ups.tenant_id', $this->tenantId)->where('follow_ups.status', 'PENDING')->where('follow_ups.due_at', '<=', $end),
            'leads.school_id',
        );
        $overdue = (clone $q)->where('follow_ups.due_at', '<', now())->count();

        return ['value' => $q->count(), 'overdue' => $overdue];
    }

    private function collectedToday(): array
    {
        [$start, $end] = $this->dayBoundsUtc($this->today);
        $q = $this->schoolFilter(DB::table('payments')->where('tenant_id', $this->tenantId)->whereIn('status', ['SUCCEEDED', 'PARTIALLY_REFUNDED'])->whereBetween('paid_at', [$start, $end]));

        return ['value' => (clone $q)->count(), 'amount' => number_format((float) $q->sum('amount'), 2, '.', ''), 'currency' => 'AED'];
    }

    private function leaveToday(): array
    {
        return ['value' => $this->schoolFilter(
            DB::table('leave_requests')->join('staff', 'staff.id', '=', 'leave_requests.staff_id')
                ->where('leave_requests.tenant_id', $this->tenantId)->where('leave_requests.status', 'APPROVED')
                ->whereDate('leave_requests.start_date', '<=', $this->today)->whereDate('leave_requests.end_date', '>=', $this->today),
            'staff.school_id',
        )->count()];
    }

    /** What waits on this user's OK, newest first, five of each at most. */
    private function approvals(): array
    {
        $groups = [];

        if ($this->can('finance.refund.approve')) {
            $q = $this->schoolFilter(
                DB::table('refunds')->join('invoices', 'invoices.id', '=', 'refunds.invoice_id')
                    ->where('refunds.tenant_id', $this->tenantId)->where('refunds.status', 'REQUESTED')
                    ->where('refunds.requested_by_id', '!=', $this->user->id),
                'invoices.school_id',
            );
            $groups[] = ['type' => 'refund', 'count' => (clone $q)->count(), 'link' => '/refunds', 'items' => $q->orderByDesc('refunds.created_at')->limit(5)
                ->get(['refunds.id', 'refunds.refund_no as title', 'refunds.amount', 'refunds.reason as detail', 'refunds.created_at'])];
        }
        if ($this->can('staff.leave.approve')) {
            $q = $this->schoolFilter(
                DB::table('leave_requests')->join('staff', 'staff.id', '=', 'leave_requests.staff_id')
                    ->where('leave_requests.tenant_id', $this->tenantId)->where('leave_requests.status', 'PENDING')
                    ->where(fn ($w) => $w->whereNull('staff.user_id')->orWhere('staff.user_id', '!=', $this->user->id)),
                'staff.school_id',
            );
            $groups[] = ['type' => 'leave', 'count' => (clone $q)->count(), 'link' => '/leave-requests?status=PENDING', 'items' => $q->orderBy('leave_requests.start_date')->limit(5)
                ->get(['leave_requests.id', DB::raw("CONCAT(staff.first_name_en, ' ', staff.last_name_en) as title"), 'leave_requests.start_date', 'leave_requests.end_date', 'leave_requests.days', 'leave_requests.created_at'])];
        }
        if ($this->can('admissions.application.approve')) {
            $q = $this->schoolFilter(DB::table('admission_applications')->where('tenant_id', $this->tenantId)->whereNull('deleted_at')->where('status', 'UNDER_REVIEW'));
            $groups[] = ['type' => 'admission', 'count' => (clone $q)->count(), 'link' => '/applications?status=UNDER_REVIEW', 'items' => $q->orderBy('created_at')->limit(5)
                ->get(['id', 'application_no as title', DB::raw("CONCAT(child_first_name_en, ' ', child_last_name_en) as detail"), 'created_at'])];
        }
        if ($this->can('academics.lesson_plan.approve')) {
            $q = $this->schoolFilter(
                DB::table('lesson_plans')->join('class_sections', 'class_sections.id', '=', 'lesson_plans.class_section_id')
                    ->where('lesson_plans.tenant_id', $this->tenantId)->where('lesson_plans.status', 'SUBMITTED'),
                'class_sections.school_id',
            );
            $groups[] = ['type' => 'lesson_plan', 'count' => (clone $q)->count(), 'link' => '/lesson-plans?status=SUBMITTED', 'items' => $q->orderBy('lesson_plans.week_start')->limit(5)
                ->get(['lesson_plans.id', 'class_sections.name as title', 'lesson_plans.week_start as detail', 'lesson_plans.created_at'])];
        }

        return array_values(array_filter($groups, fn ($g) => $g['count'] > 0));
    }

    /** 14-day series for the tile sparklines and the charts: enquiries, attendance % (null on days not marked) and collections. */
    private function trends(): array
    {
        $days = collect(range(13, 0))->map(fn ($n) => Carbon::parse($this->today)->subDays($n)->toDateString());
        $from = $this->dayBoundsUtc($days->first())[0];
        $to = $this->dayBoundsUtc($this->today)[1];
        $trends = [];

        if ($this->can('crm.lead.read')) {
            $rows = $this->schoolFilter(DB::table('leads')->where('tenant_id', $this->tenantId)->whereNull('deleted_at')->whereBetween('created_at', [$from, $to]))
                ->selectRaw("DATE(CONVERT_TZ(created_at, '+00:00', '+04:00')) as d, COUNT(*) as n")->groupBy('d')->pluck('n', 'd');
            $trends['enquiries'] = $days->map(fn ($d) => ['date' => $d, 'value' => (int) ($rows[$d] ?? 0)])->all();
        }
        if ($this->can('attendance.student.read')) {
            $rows = $this->schoolFilter(
                DB::table('student_attendance')->join('class_sections', 'class_sections.id', '=', 'student_attendance.class_section_id')
                    ->where('student_attendance.tenant_id', $this->tenantId)->whereBetween('student_attendance.date', [$days->first(), $this->today]),
                'class_sections.school_id',
            )->selectRaw("student_attendance.date as d, SUM(student_attendance.status IN ('PRESENT','LATE','HALF_DAY')) as present, COUNT(*) as marked")
                ->groupBy('d')->get()->keyBy(fn ($r) => substr((string) $r->d, 0, 10));
            $trends['attendance'] = $days->map(fn ($d) => ['date' => $d, 'value' => isset($rows[$d]) && $rows[$d]->marked > 0 ? round($rows[$d]->present / $rows[$d]->marked * 100, 1) : null])->all();
        }
        if ($this->can('finance.payment.read')) {
            $rows = $this->schoolFilter(DB::table('payments')->where('tenant_id', $this->tenantId)->whereIn('status', ['SUCCEEDED', 'PARTIALLY_REFUNDED'])->whereBetween('paid_at', [$from, $to]))
                ->selectRaw("DATE(CONVERT_TZ(paid_at, '+00:00', '+04:00')) as d, SUM(amount) as n")->groupBy('d')->pluck('n', 'd');
            $trends['collections'] = $days->map(fn ($d) => ['date' => $d, 'value' => round((float) ($rows[$d] ?? 0), 2)])->all();
        }

        return $trends;
    }

    private function schoolFilter(Builder $q, string $column = 'school_id'): Builder
    {
        return $this->schoolIds === null ? $q : $q->whereIn($column, $this->schoolIds);
    }

    private function can(string|array $permission): bool
    {
        foreach ((array) $permission as $key) {
            if ($this->user->hasPermission($key)) {
                return true;
            }
        }

        return false;
    }

    /** Start and end of a Dubai calendar day, in UTC as stored. */
    private function dayBoundsUtc(string $date): array
    {
        $start = Carbon::parse($date, 'Asia/Dubai')->startOfDay()->utc();

        return [$start->format('Y-m-d H:i:s.v'), $start->copy()->addDay()->subMillisecond()->format('Y-m-d H:i:s.v')];
    }
}
