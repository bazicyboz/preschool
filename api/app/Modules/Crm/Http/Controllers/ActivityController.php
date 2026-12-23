<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Models\FollowUp;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadActivity;
use App\Modules\Crm\Services\LeadService;
use App\Modules\Iam\Models\User;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The lead timeline (calls, visits, notes) and scheduled follow-ups. */
class ActivityController extends ApiController
{
    private const CONTACT_TYPES = ['CALL', 'EMAIL', 'SMS', 'WHATSAPP', 'VISIT', 'MEETING'];

    public function __construct(private LeadService $leads) {}

    public function activities(Request $request, Lead $lead): AnonymousResourceCollection
    {
        $this->authorizeLead($lead);

        return ModelResource::collection($this->listQuery(
            $request, LeadActivity::query()->where('lead_id', $lead->id)->with('actor:id,first_name,last_name'),
            filters: ['type'], sorts: ['occurred_at'], defaultSort: '-occurred_at',
        ));
    }

    public function storeActivity(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);
        $data = $request->validate([
            'type' => ['required', Rule::in([...self::CONTACT_TYPES, 'NOTE'])],
            'direction' => ['nullable', Rule::in(['INBOUND', 'OUTBOUND'])],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:10000'],
            'outcome' => ['nullable', 'string', 'max:2000'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);

        $activity = DB::transaction(function () use ($lead, $data) {
            $activity = $this->leads->log($lead, $data['type'], array_filter($data, fn ($v) => $v !== null) + ['occurred_at' => now()]);
            if (in_array($data['type'], self::CONTACT_TYPES, true)) {
                $lead->forceFill(['last_contacted_at' => $activity->occurred_at])->save();
            }

            return $activity;
        });

        return (new ModelResource($activity))->response()->setStatusCode(201);
    }

    public function leadFollowUps(Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);

        return response()->json(['data' => $lead->followUps()->with('assignedTo:id,first_name,last_name')->get()]);
    }

    public function storeFollowUp(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);
        $data = $request->validate([
            'due_at' => ['required', 'date', 'after:now'],
            'type' => ['required', Rule::in([...self::CONTACT_TYPES, 'NOTE'])],
            'purpose' => ['nullable', 'string', 'max:2000'],
            'assigned_to_id' => ['nullable', 'uuid'],
            'remind_at' => ['nullable', 'date', 'before_or_equal:due_at'],
        ]);
        $assigneeId = $data['assigned_to_id'] ?? $lead->assigned_to_id ?? TenantContext::current()->user()->id;
        User::query()->where('status', 'ACTIVE')->findOrFail($assigneeId);

        $followUp = DB::transaction(function () use ($lead, $data, $assigneeId) {
            $followUp = $lead->followUps()->create($data + [
                'assigned_to_id' => $assigneeId,
                'status' => 'PENDING',
                'remind_at' => $data['remind_at'] ?? null,
                'created_by_id' => TenantContext::current()->user()->id,
            ]);
            $this->leads->refreshNextFollowUp($lead);

            return $followUp;
        });

        return (new ModelResource($followUp))->response()->setStatusCode(201);
    }

    /** GET /follow-ups: the follow-up calendar (?mine=1, ?from=, ?to=, ?overdue=1). */
    public function followUps(Request $request): AnonymousResourceCollection
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $schoolIds = TenantContext::current()->schoolIds();

        $query = FollowUp::query()
            ->with(['lead:id,lead_no,parent_first_name,parent_last_name,phone,school_id', 'assignedTo:id,first_name,last_name'])
            ->when($schoolIds !== null, fn ($q) => $q->whereHas('lead', fn ($l) => $l->forAllowedSchools()))
            ->when($request->boolean('mine'), fn ($q) => $q->where('assigned_to_id', TenantContext::current()->user()->id))
            ->when($request->boolean('overdue'), fn ($q) => $q->where('status', 'PENDING')->where('due_at', '<', now()))
            ->when($request->query('from'), fn ($q, $from) => $q->where('due_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->where('due_at', '<=', $to));

        return ModelResource::collection($this->listQuery(
            $request, $query, filters: ['status', 'type', 'assigned_to_id', 'lead_id'], sorts: ['due_at'], defaultSort: 'due_at',
        ));
    }

    /** PATCH /follow-ups/{followUp}: complete, cancel or reschedule. */
    public function updateFollowUp(Request $request, FollowUp $followUp): ModelResource
    {
        $lead = Lead::query()->findOrFail($followUp->lead_id);
        $this->authorizeLead($lead);
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['PENDING', 'DONE', 'MISSED', 'CANCELLED'])],
            'outcome' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['sometimes', 'date'],
            'remind_at' => ['nullable', 'date'],
            'assigned_to_id' => ['sometimes', 'uuid'],
            'purpose' => ['nullable', 'string', 'max:2000'],
        ]);
        if (isset($data['assigned_to_id'])) {
            User::query()->where('status', 'ACTIVE')->findOrFail($data['assigned_to_id']);
        }

        DB::transaction(function () use ($followUp, $lead, $data) {
            if (($data['status'] ?? null) === 'DONE' && $followUp->status !== 'DONE') {
                $data['completed_at'] = now();
                $this->leads->log($lead, $followUp->type === 'NOTE' ? 'NOTE' : $followUp->type, [
                    'subject' => 'Follow-up completed', 'body' => $followUp->purpose, 'outcome' => $data['outcome'] ?? null,
                ]);
                if ($followUp->type !== 'NOTE') {
                    $lead->forceFill(['last_contacted_at' => now()])->save();
                }
            }
            if (isset($data['due_at']) && ! isset($data['remind_at'])) {
                $data['reminder_sent_at'] = null;
            }
            $followUp->fill($data)->save();
            $this->leads->refreshNextFollowUp($lead);
        });

        return new ModelResource($followUp->refresh());
    }

    private function authorizeLead(Lead $lead): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($lead->school_id), 404);
    }
}
