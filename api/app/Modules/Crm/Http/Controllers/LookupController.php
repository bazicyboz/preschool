<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadSource;
use App\Modules\Crm\Models\PipelineStage;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pipeline stages and lead sources: the tenant's configurable CRM lists. */
class LookupController
{
    public function stages(): JsonResponse
    {
        return response()->json(['data' => PipelineStage::query()->orderBy('sequence')->get()]);
    }

    public function storeStage(Request $request): JsonResponse
    {
        $data = $request->validate($this->stageRules());

        return response()->json(['data' => PipelineStage::query()->create($data)], 201);
    }

    public function updateStage(Request $request, PipelineStage $stage): JsonResponse
    {
        $stage->fill($request->validate($this->stageRules($stage)))->save();

        return response()->json(['data' => $stage]);
    }

    public function destroyStage(PipelineStage $stage): JsonResponse
    {
        abort_if(Lead::query()->withTrashed()->where('stage_id', $stage->id)->exists(), 422, 'Move the leads in this stage before deleting it.');
        $stage->delete();

        return response()->json(null, 204);
    }

    public function sources(): JsonResponse
    {
        return response()->json(['data' => LeadSource::query()->orderBy('name_en')->get()]);
    }

    public function storeSource(Request $request): JsonResponse
    {
        return response()->json(['data' => LeadSource::query()->create($request->validate($this->sourceRules()))], 201);
    }

    public function updateSource(Request $request, LeadSource $source): JsonResponse
    {
        $source->fill($request->validate($this->sourceRules($source)))->save();

        return response()->json(['data' => $source]);
    }

    private function stageRules(?PipelineStage $stage = null): array
    {
        $required = $stage ? 'sometimes' : 'required';

        return [
            'key' => [$required, 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('pipeline_stages', 'key')->where('tenant_id', TenantContext::current()->id())->ignore($stage?->id)],
            'name_en' => [$required, 'string', 'max:100'],
            'name_ar' => ['nullable', 'string', 'max:100'],
            'sequence' => [$required, 'integer', 'min:0'],
            'is_won' => ['sometimes', 'boolean'],
            'is_lost' => ['sometimes', 'boolean', 'prohibited_if:is_won,true'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    private function sourceRules(?LeadSource $source = null): array
    {
        $required = $source ? 'sometimes' : 'required';

        return [
            'key' => [$required, 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('lead_sources', 'key')->where('tenant_id', TenantContext::current()->id())->ignore($source?->id)],
            'name_en' => [$required, 'string', 'max:100'],
            'name_ar' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
