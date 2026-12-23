<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Services\LeadService;
use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\School;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadController extends ApiController
{
    public function __construct(private LeadService $leads) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Lead::query()->with(['stage:id,key,name_en,name_ar,color', 'source:id,key,name_en,name_ar', 'assignedTo:id,first_name,last_name'])
            ->withCount('children')
            ->forAllowedSchools()
            ->when($request->boolean('overdue'), fn ($q) => $q->where('next_follow_up_at', '<', now()));

        return ModelResource::collection($this->listQuery(
            $request, $query,
            filters: ['status', 'stage_id', 'source_id', 'assigned_to_id', 'school_id', 'preferred_locale'],
            sorts: ['created_at', 'next_follow_up_at', 'last_contacted_at', 'score', 'lead_no', 'parent_first_name'],
            searchable: ['lead_no', 'parent_first_name', 'parent_last_name', 'parent_name_ar', 'email', 'phone', 'phone_normalized'],
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules() + [
            'children' => ['array', 'max:10'],
            'children.*.first_name' => ['required', 'string', 'max:100'],
            'children.*.last_name' => ['nullable', 'string', 'max:100'],
            'children.*.date_of_birth' => ['nullable', 'date', 'before:today'],
            'children.*.gender' => ['nullable', Rule::in(['MALE', 'FEMALE'])],
            'children.*.program_id' => ['nullable', 'uuid', Rule::exists('programs', 'id')->where('tenant_id', TenantContext::current()->id())],
            'children.*.current_school' => ['nullable', 'string', 'max:150'],
        ]);
        $this->ensureContact($data);
        $this->ensureSchool($data['school_id'] ?? null);

        $duplicates = $this->leads->duplicatesOf($data['phone'] ?? null, $data['email'] ?? null);
        $children = $data['children'] ?? [];
        unset($data['children']);
        $lead = $this->leads->create($data, $children);

        return response()->json([
            'data' => $this->load($lead),
            'possible_duplicates' => $duplicates,
        ], 201);
    }

    public function show(Lead $lead): ModelResource
    {
        $this->authorizeLead($lead);

        return new ModelResource($this->load($lead));
    }

    public function update(Request $request, Lead $lead): ModelResource
    {
        $this->authorizeLead($lead);
        $data = $request->validate($this->rules($lead));
        $this->ensureSchool($data['school_id'] ?? null);
        $this->ensureContact(array_merge($lead->only(['phone', 'email']), $data));

        return new ModelResource($this->load($this->leads->update($lead, $data)));
    }

    public function destroy(Lead $lead): JsonResponse
    {
        $this->authorizeLead($lead);
        $lead->delete();

        return response()->json(null, 204);
    }

    /** POST /leads/{lead}/assign */
    public function assign(Request $request, Lead $lead): ModelResource
    {
        $this->authorizeLead($lead);
        $data = $request->validate(['assigned_to_id' => ['required', 'uuid']]);
        $assignee = User::query()->where('status', 'ACTIVE')->findOrFail($data['assigned_to_id']);

        if (! $assignee->hasPermission('crm.lead.read', $lead->school_id)) {
            throw ValidationException::withMessages(['assigned_to_id' => ['This person cannot work on leads.']]);
        }

        $this->leads->assign($lead, $assignee);

        return new ModelResource($this->load($lead));
    }

    /** GET /leads/duplicates?phone=&email= */
    public function duplicates(Request $request): JsonResponse
    {
        $request->validate(['phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email']]);

        return response()->json(['data' => $this->leads->duplicatesOf($request->query('phone'), $request->query('email'), $request->query('except_id'))]);
    }

    /** POST /leads/{lead}/merge {into_lead_id}: merge this lead into another. */
    public function merge(Request $request, Lead $lead): ModelResource
    {
        $this->authorizeLead($lead);
        $data = $request->validate(['into_lead_id' => ['required', 'uuid']]);
        $target = Lead::query()->findOrFail($data['into_lead_id']);
        $this->authorizeLead($target);

        return new ModelResource($this->load($this->leads->merge($lead, $target)));
    }

    private function load(Lead $lead): Lead
    {
        return $lead->refresh()->load([
            'children', 'stage', 'source', 'assignedTo:id,first_name,last_name,email',
            'followUps' => fn ($q) => $q->where('status', 'PENDING'),
            'activities' => fn ($q) => $q->limit(50),
        ]);
    }

    private function authorizeLead(Lead $lead): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($lead->school_id), 404);
    }

    private function ensureSchool(?string $schoolId): void
    {
        if ($schoolId !== null && ! TenantContext::current()->canAccessSchool($schoolId)) {
            throw ValidationException::withMessages(['school_id' => [__('messages.school_not_allowed')]]);
        }
    }

    private function ensureContact(array $data): void
    {
        if (empty($data['phone']) && empty($data['email'])) {
            throw ValidationException::withMessages(['phone' => ['Give a phone number or an email address.']]);
        }
    }

    private function rules(?Lead $lead = null): array
    {
        $tenant = TenantContext::current()->id();
        $required = $lead ? 'sometimes' : 'required';

        return [
            'school_id' => ['nullable', 'uuid', Rule::exists(School::class, 'id')->where('tenant_id', $tenant)],
            'parent_first_name' => [$required, 'string', 'max:100'],
            'parent_last_name' => ['nullable', 'string', 'max:100'],
            'parent_name_ar' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'preferred_locale' => ['sometimes', Rule::in(Lead::ENUMS['preferred_locale'])],
            'nationality' => ['nullable', 'string', 'size:2'],
            'area' => ['nullable', 'string', 'max:100'],
            'source_id' => ['nullable', 'uuid', Rule::exists('lead_sources', 'id')->where('tenant_id', $tenant)],
            'campaign' => ['nullable', 'string', 'max:150'],
            'utm' => ['nullable', 'array'],
            'stage_id' => ['sometimes', 'uuid', Rule::exists('pipeline_stages', 'id')->where('tenant_id', $tenant)],
            'lost_reason' => ['nullable', 'string', 'max:2000'],
            'expected_start_date' => ['nullable', 'date'],
            'score' => ['nullable', 'integer', 'between:0,100'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
