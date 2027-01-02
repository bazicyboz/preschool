<?php

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\Program;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProgramController
{
    public function index(): JsonResponse
    {
        $programs = Program::query()->orderBy('sequence')->orderBy('name_en')->get();
        $ids = $programs->pluck('id');
        $classes = ClassSection::query()->whereIn('program_id', $ids)->selectRaw('program_id, COUNT(*) n')->groupBy('program_id')->pluck('n', 'program_id');
        $applications = DB::table('admission_applications')->where('tenant_id', TenantContext::current()->id())->whereIn('program_id', $ids)->whereNull('deleted_at')
            ->selectRaw('program_id, COUNT(*) n')->groupBy('program_id')->pluck('n', 'program_id');

        return response()->json(['data' => $programs->map(fn ($p) => $p->toArray() + [
            'classes_count' => (int) ($classes[$p->id] ?? 0),
            'applications_count' => (int) ($applications[$p->id] ?? 0),
        ])]);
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
        $tenant = TenantContext::current()->id();
        $used = ClassSection::query()->withTrashed()->where('program_id', $program->id)->exists()
            || DB::table('admission_applications')->where('tenant_id', $tenant)->where('program_id', $program->id)->exists()
            || DB::table('fee_structures')->where('tenant_id', $tenant)->where('program_id', $program->id)->exists()
            || DB::table('lead_children')->where('tenant_id', $tenant)->where('program_id', $program->id)->exists()
            || DB::table('service_fees')->where('tenant_id', $tenant)->where('service', 'CLASS')->where('ref_id', $program->id)->exists();
        if ($used) {
            throw ValidationException::withMessages(['program' => ['This program is used by classes, applications, enquiries or fees, so it can only be turned off.']]);
        }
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
