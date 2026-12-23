<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\AcademicYear;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademicYearController extends ApiController
{
    public function __construct(private TenantContext $context) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ModelResource::collection($this->listQuery(
            $request, AcademicYear::query()->with('terms'),
            filters: ['is_current'],
            sorts: ['start_date', 'name'],
            defaultSort: '-start_date',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $year = DB::transaction(function () use ($data) {
            $year = AcademicYear::query()->create($data);
            if ($year->is_current) {
                $this->makeOnlyCurrent($year);
            }

            return $year;
        });

        return (new ModelResource($year->load('terms')))->response()->setStatusCode(201);
    }

    public function show(AcademicYear $academicYear): ModelResource
    {
        return new ModelResource($academicYear->load('terms'));
    }

    public function update(Request $request, AcademicYear $academicYear): ModelResource
    {
        $data = $request->validate($this->rules($academicYear));
        $start = $data['start_date'] ?? $academicYear->start_date->toDateString();
        $end = $data['end_date'] ?? $academicYear->end_date->toDateString();
        abort_if($end <= $start, 422, 'The end date must be after the start date.');

        DB::transaction(function () use ($academicYear, $data) {
            $academicYear->fill($data)->save();
            if ($academicYear->is_current) {
                $this->makeOnlyCurrent($academicYear);
            }
        });

        return new ModelResource($academicYear->load('terms'));
    }

    public function destroy(AcademicYear $academicYear): JsonResponse
    {
        DB::transaction(function () use ($academicYear) {
            $academicYear->terms()->delete();
            $academicYear->delete();
        });

        return response()->json(null, 204);
    }

    /** POST /academic-years/{id}/make-current */
    public function makeCurrent(AcademicYear $academicYear): ModelResource
    {
        DB::transaction(fn () => $this->makeOnlyCurrent($academicYear));

        return new ModelResource($academicYear->refresh()->load('terms'));
    }

    private function makeOnlyCurrent(AcademicYear $year): void
    {
        AcademicYear::query()->whereKeyNot($year->id)->where('is_current', true)->get()
            ->each(fn (AcademicYear $other) => $other->forceFill(['is_current' => false])->save());
        if (! $year->is_current) {
            $year->forceFill(['is_current' => true])->save();
        }
    }

    private function rules(?AcademicYear $year = null): array
    {
        $required = $year ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:20', Rule::unique('academic_years', 'name')->where('tenant_id', $this->context->id())->ignore($year?->id)],
            'start_date' => [$required, 'date'],
            'end_date' => [$required, 'date', $year ? 'nullable' : 'after:start_date'],
            'is_current' => ['sometimes', 'boolean'],
        ];
    }
}
