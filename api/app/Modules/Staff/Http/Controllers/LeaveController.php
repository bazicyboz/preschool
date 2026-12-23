<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Models\LeaveRequest;
use App\Modules\Staff\Models\LeaveType;
use App\Modules\Staff\Models\Staff;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Leave requests. Staff request their own leave; people with
 * staff.leave.approve see and decide requests in their branches.
 * Days count Monday to Friday (the UAE working week).
 */
class LeaveController extends ApiController
{
    public function types(): JsonResponse
    {
        return response()->json(['data' => LeaveType::query()->orderBy('name')->get()]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'days_per_year' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_paid' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['data' => LeaveType::query()->create($data)], 201);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = LeaveRequest::query()->with(['staff:id,first_name_en,last_name_en,school_id', 'leaveType:id,name']);

        if ($user->hasPermission('staff.leave.approve')) {
            $schoolIds = TenantContext::current()->schoolIds();
            $query->when($schoolIds !== null, fn ($q) => $q->whereHas('staff', fn ($s) => $s->whereIn('school_id', $schoolIds)));
        } else {
            $query->where('staff_id', $this->ownStaff($request)->id);
        }

        return ModelResource::collection($this->listQuery(
            $request, $query, filters: ['status', 'staff_id', 'leave_type_id'], sorts: ['start_date', 'created_at'], defaultSort: '-start_date',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'staff_id' => ['nullable', 'uuid'],
            'leave_type_id' => ['required', 'uuid', Rule::exists('leave_types', 'id')->where('tenant_id', TenantContext::current()->id())],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $staff = empty($data['staff_id']) ? $this->ownStaff($request) : Staff::query()->findOrFail($data['staff_id']);
        $isOwn = $staff->user_id === $request->user()->id;
        abort_unless($isOwn || ($request->user()->hasPermission('staff.leave.approve') && TenantContext::current()->canAccessSchool($staff->school_id)), 403, __('messages.forbidden'));

        $days = self::workingDays($data['start_date'], $data['end_date']);
        if ($days === 0) {
            throw ValidationException::withMessages(['end_date' => ['The dates fall on a weekend.']]);
        }

        $overlap = LeaveRequest::query()->where('staff_id', $staff->id)->whereIn('status', ['PENDING', 'APPROVED'])
            ->where('start_date', '<=', $data['end_date'])->where('end_date', '>=', $data['start_date'])->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => ['These dates overlap another leave request.']]);
        }

        $leave = LeaveRequest::query()->create([
            'staff_id' => $staff->id,
            'leave_type_id' => $data['leave_type_id'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'days' => $days,
            'reason' => $data['reason'] ?? null,
            'status' => 'PENDING',
        ]);

        return (new ModelResource($leave))->response()->setStatusCode(201);
    }

    /** POST /leave-requests/{id}/decision {decision: APPROVED|REJECTED} */
    public function decide(Request $request, LeaveRequest $leaveRequest): ModelResource
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['APPROVED', 'REJECTED'])]]);
        $staff = Staff::query()->findOrFail($leaveRequest->staff_id);
        abort_unless(TenantContext::current()->canAccessSchool($staff->school_id), 404);
        abort_if($staff->user_id === $request->user()->id, 403, 'You cannot decide your own leave.');
        abort_unless($leaveRequest->status === 'PENDING', 422, 'This request has already been decided.');

        $leaveRequest->forceFill(['status' => $data['decision'], 'approved_by_id' => $request->user()->id, 'decided_at' => now()])->save();

        return new ModelResource($leaveRequest);
    }

    /** POST /leave-requests/{id}/cancel: the requester withdraws a pending or future request. */
    public function cancel(Request $request, LeaveRequest $leaveRequest): ModelResource
    {
        $staff = Staff::query()->findOrFail($leaveRequest->staff_id);
        abort_unless($staff->user_id === $request->user()->id || $request->user()->hasPermission('staff.leave.approve'), 403);
        abort_unless(in_array($leaveRequest->status, ['PENDING', 'APPROVED'], true) && $leaveRequest->start_date->isFuture(), 422, 'Only future requests can be cancelled.');
        $leaveRequest->forceFill(['status' => 'CANCELLED'])->save();

        return new ModelResource($leaveRequest);
    }

    public static function workingDays(string $start, string $end): int
    {
        return collect(CarbonPeriod::create(Carbon::parse($start), Carbon::parse($end)))
            ->filter(fn (Carbon $day) => ! $day->isWeekend())
            ->count();
    }

    private function ownStaff(Request $request): Staff
    {
        return Staff::query()->where('user_id', $request->user()->id)->first()
            ?? throw ValidationException::withMessages(['staff_id' => ['Your login is not linked to a staff record.']]);
    }
}
