<?php

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\Program;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProgramController
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Program::query()->orderBy('sequence')->orderBy('name_en')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        return (new ModelResource(Program::query()->create($request->validate($this->rules()))))->response()->setStatusCode(201);
    }

    public function update(Request $request, Program $program): ModelResource
    {
        $program->fill($request->validate($this->rules($program)))->save();

        return new ModelResource($program);
    }

    public function destroy(Program $program): JsonResponse
    {
        abort_if(ClassSection::query()->withTrashed()->where('program_id', $program->id)->exists(), 422, 'This program has classes. Deactivate it instead.');
        $program->delete();

        return response()->json(null, 204);
    }

    private function rules(?Program $program = null): array
    {
        $required = $program ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:20', Rule::unique('programs', 'code')->where('tenant_id', TenantContext::current()->id())->ignore($program?->id)],
            'name_en' => [$required, 'string', 'max:100'],
            'name_ar' => ['nullable', 'string', 'max:100'],
            'min_age_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'max_age_months' => ['nullable', 'integer', 'min:0', 'max:120', 'gte:min_age_months'],
            'age_cutoff_date' => ['nullable', 'regex:/^\d{2}-\d{2}$/'],
            'sequence' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
