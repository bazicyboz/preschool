<?php

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Services\StudentAccess;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClassSectionController extends ApiController
{
    public function __construct(private StudentAccess $access) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $sections = $this->access->classSectionIds();
        $query = ClassSection::query()
            ->with(['program:id,code,name_en,name_ar', 'teachers.staff:id,first_name_en,last_name_en'])
            ->withCount(['enrollments as enrolled_count' => fn ($q) => $q->where('status', 'ACTIVE')])
            ->forAllowedSchools()
            ->when($sections !== null, fn ($q) => $q->whereIn('id', $sections));

        return ModelResource::collection($this->listQuery(
            $request, $query,
            filters: ['school_id', 'academic_year_id', 'program_id', 'is_active'],
            sorts: ['name', 'created_at'], searchable: ['name', 'room'], defaultSort: 'name',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules()) + ['capacity' => ClassSection::DEFAULT_CAPACITY];
        $this->ensureSchool($data['school_id']);

        return (new ModelResource(ClassSection::query()->create($data)))->response()->setStatusCode(201);
    }

    public function show(ClassSection $classSection): ModelResource
    {
        $this->authorizeSection($classSection);

        return new ModelResource($classSection->load(['program', 'teachers.staff:id,first_name_en,last_name_en'])
            ->loadCount(['enrollments as enrolled_count' => fn ($q) => $q->where('status', 'ACTIVE')]));
    }

    public function update(Request $request, ClassSection $classSection): ModelResource
    {
        $this->authorizeSection($classSection);
        $data = $request->validate(array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->rules()));
        if (isset($data['capacity'])) {
            $enrolled = Enrollment::query()->where('class_section_id', $classSection->id)->where('status', 'ACTIVE')->count();
            if ($data['capacity'] < $enrolled) {
                throw ValidationException::withMessages(['capacity' => ["$enrolled children are enrolled; capacity cannot be lower."]]);
            }
        }
        $classSection->fill($data)->save();

        return new ModelResource($classSection);
    }

    public function destroy(ClassSection $classSection): JsonResponse
    {
        $this->authorizeSection($classSection);
        $used = Enrollment::query()->where('class_section_id', $classSection->id)->exists()
            || DB::table('student_attendance')->where('class_section_id', $classSection->id)->exists()
            || DB::table('rooms')->where('class_section_id', $classSection->id)->exists();
        abort_if($used, 422, 'This class has children, attendance or a daycare room linked to it, so it can only be switched off, not deleted.');
        $classSection->delete();

        return response()->json(null, 204);
    }

    /** GET /class-sections/{id}/roster: children actively enrolled, with allergy flags. */
    public function roster(Request $request, ClassSection $classSection): JsonResponse
    {
        $this->authorizeSection($classSection);
        $withAllergies = $request->user()->hasPermission('students.medical.read', $classSection->school_id);

        $enrollments = Enrollment::query()->where('class_section_id', $classSection->id)->where('status', 'ACTIVE')
            ->with(['student' => fn ($q) => $q->select(['id', 'student_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar', 'preferred_name', 'date_of_birth', 'gender', 'photo_document_id', 'status'])
                ->when($withAllergies, fn ($s) => $s->with('allergies:id,student_id,allergen,severity'))])
            ->get();

        return response()->json(['data' => $enrollments->pluck('student')->sortBy('first_name_en')->values()]);
    }

    /** PUT /class-sections/{id}/teachers {teachers: [{staff_id, role}]} */
    public function syncTeachers(Request $request, ClassSection $classSection): ModelResource
    {
        $this->authorizeSection($classSection);
        $data = $request->validate([
            'teachers' => ['present', 'array'],
            'teachers.*.staff_id' => ['required', 'uuid', 'distinct'],
            'teachers.*.role' => ['nullable', Rule::in(['LEAD', 'ASSISTANT', 'SUBJECT'])],
        ]);
        foreach ($data['teachers'] as $i => $row) {
            if (! Staff::query()->whereKey($row['staff_id'])->where('school_id', $classSection->school_id)->exists()) {
                throw ValidationException::withMessages(["teachers.$i.staff_id" => ['Choose a staff member from this branch.']]);
            }
        }

        DB::transaction(function () use ($classSection, $data) {
            $classSection->teachers()->delete();
            foreach ($data['teachers'] as $row) {
                $classSection->teachers()->create(['staff_id' => $row['staff_id'], 'role' => $row['role'] ?? 'LEAD', 'start_date' => now()->toDateString()]);
            }
        });

        return $this->show($classSection->refresh());
    }

    private function authorizeSection(ClassSection $section): void
    {
        $sections = $this->access->classSectionIds();
        abort_unless(
            TenantContext::current()->canAccessSchool($section->school_id) && ($sections === null || in_array($section->id, $sections, true)),
            404,
        );
    }

    private function ensureSchool(string $schoolId): void
    {
        if (! TenantContext::current()->canAccessSchool($schoolId)) {
            throw ValidationException::withMessages(['school_id' => [__('messages.school_not_allowed')]]);
        }
    }

    private function rules(): array
    {
        $tenant = TenantContext::current()->id();

        return [
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'program_id' => ['required', 'uuid', Rule::exists('programs', 'id')->where('tenant_id', $tenant)],
            'name' => ['required', 'string', 'max:60'],
            'room' => ['nullable', 'string', 'max:60'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'session_type' => ['nullable', Rule::in(['FULL_DAY', 'MORNING', 'AFTERNOON'])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
