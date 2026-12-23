<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\Term;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class TermController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return ModelResource::collection($this->listQuery(
            $request, Term::query(),
            filters: ['academic_year_id'],
            sorts: ['start_date', 'sequence'],
            defaultSort: 'start_date',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'academic_year_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:50'],
            'sequence' => ['required', 'integer', 'min:1', Rule::unique('terms')->where('academic_year_id', $request->input('academic_year_id'))],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);
        $year = AcademicYear::query()->findOrFail($data['academic_year_id']);
        $this->ensureInsideYear($year, $data['start_date'], $data['end_date']);

        return (new ModelResource(Term::query()->create($data)))->response()->setStatusCode(201);
    }

    public function show(Term $term): ModelResource
    {
        return new ModelResource($term);
    }

    public function update(Request $request, Term $term): ModelResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:50'],
            'sequence' => ['sometimes', 'integer', 'min:1', Rule::unique('terms')->where('academic_year_id', $term->academic_year_id)->ignore($term->id)],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
        ]);
        $start = $data['start_date'] ?? $term->start_date->toDateString();
        $end = $data['end_date'] ?? $term->end_date->toDateString();
        abort_if($end <= $start, 422, 'The end date must be after the start date.');
        $this->ensureInsideYear($term->academicYear, $start, $end);
        $term->fill($data)->save();

        return new ModelResource($term);
    }

    public function destroy(Term $term): JsonResponse
    {
        $term->delete();

        return response()->json(null, 204);
    }

    private function ensureInsideYear(AcademicYear $year, string $start, string $end): void
    {
        abort_if(
            $start < $year->start_date->toDateString() || $end > $year->end_date->toDateString(),
            422,
            'A term must fall inside its academic year.',
        );
    }
}
