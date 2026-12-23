<?php

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\Activity;
use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\DailyLog;
use App\Modules\Academics\Models\LearningArea;
use App\Modules\Academics\Models\LessonPlan;
use App\Modules\Students\Models\DevelopmentDomain;
use App\Modules\Students\Models\DevelopmentObservation;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Student;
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

/**
 * Classroom work: learning areas, weekly lesson plans, activities and
 * events, daily care logs and development observations. Teachers are
 * limited to their own classes.
 */
class ClassroomController extends ApiController
{
    public function __construct(private StudentAccess $access) {}

    // ---- Learning areas and development domains (lookup lists) ----

    public function learningAreas(): JsonResponse
    {
        return response()->json(['data' => LearningArea::query()->orderBy('code')->get()]);
    }

    public function storeLearningArea(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('learning_areas', 'code')->where('tenant_id', TenantContext::current()->id())],
            'name_en' => ['required', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
        ]);

        return response()->json(['data' => LearningArea::query()->create($data)], 201);
    }

    public function domains(): JsonResponse
    {
        return response()->json(['data' => DevelopmentDomain::query()->orderBy('sequence')->get()]);
    }

    public function storeDomain(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('development_domains', 'key')->where('tenant_id', TenantContext::current()->id())],
            'name_en' => ['required', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'sequence' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json(['data' => DevelopmentDomain::query()->create($data)], 201);
    }

    // ---- Lesson plans ----

    public function lessonPlans(Request $request): AnonymousResourceCollection
    {
        return ModelResource::collection($this->listQuery(
            $request, $this->inMyClasses(LessonPlan::query())->with(['classSection:id,name', 'learningArea:id,code,name_en,name_ar', 'author:id,first_name,last_name']),
            filters: ['class_section_id', 'learning_area_id', 'status', 'week_start'], sorts: ['week_start', 'created_at'], searchable: ['title'], defaultSort: '-week_start',
        ));
    }

    public function storeLessonPlan(Request $request): JsonResponse
    {
        $data = $request->validate($this->lessonPlanRules());
        $this->ensureClass($data['class_section_id']);
        $plan = LessonPlan::query()->create($data + ['status' => 'DRAFT', 'author_id' => $request->user()->id]);

        return (new ModelResource($plan))->response()->setStatusCode(201);
    }

    public function updateLessonPlan(Request $request, LessonPlan $lessonPlan): ModelResource
    {
        $this->ensureClass($lessonPlan->class_section_id);
        abort_if($lessonPlan->status === 'APPROVED', 422, 'An approved plan cannot be edited.');
        $data = $request->validate(array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->lessonPlanRules()) + [
            'status' => ['sometimes', Rule::in(['DRAFT', 'SUBMITTED'])],
        ]);
        if (isset($data['class_section_id'])) {
            $this->ensureClass($data['class_section_id']);
        }
        $lessonPlan->fill($data)->save();

        return new ModelResource($lessonPlan);
    }

    public function approveLessonPlan(Request $request, LessonPlan $lessonPlan): ModelResource
    {
        $this->ensureClass($lessonPlan->class_section_id);
        abort_unless($lessonPlan->status === 'SUBMITTED', 422, 'Only submitted plans can be approved.');
        $lessonPlan->forceFill(['status' => 'APPROVED', 'approved_by_id' => $request->user()->id])->save();

        return new ModelResource($lessonPlan);
    }

    public function destroyLessonPlan(LessonPlan $lessonPlan): JsonResponse
    {
        $this->ensureClass($lessonPlan->class_section_id);
        $lessonPlan->delete();

        return response()->json(null, 204);
    }

    // ---- Activities and events ----

    public function activities(Request $request): AnonymousResourceCollection
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $sections = $this->access->classSectionIds();
        $query = Activity::query()->forAllowedSchools()
            ->when($sections !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('class_section_id')->orWhereIn('class_section_id', $sections)))
            ->when($request->query('from'), fn ($q, $from) => $q->where('starts_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->where('starts_at', '<=', $to));

        return ModelResource::collection($this->listQuery(
            $request, $query, filters: ['school_id', 'class_section_id', 'category'], sorts: ['starts_at'], searchable: ['title'], defaultSort: 'starts_at',
        ));
    }

    public function storeActivity(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'class_section_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:60'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'location' => ['nullable', 'string', 'max:150'],
            'requires_consent' => ['sometimes', 'boolean'],
        ]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 422, __('messages.school_not_allowed'));
        if (! empty($data['class_section_id'])) {
            $section = $this->ensureClass($data['class_section_id']);
            abort_unless($section->school_id === $data['school_id'], 422, 'The class belongs to another branch.');
        } elseif ($this->access->classSectionIds() !== null) {
            throw ValidationException::withMessages(['class_section_id' => ['Choose one of your classes.']]);
        }

        return (new ModelResource(Activity::query()->create($data + ['created_by_id' => $request->user()->id])))->response()->setStatusCode(201);
    }

    // ---- Daily logs ----

    /** GET /daily-logs?class_section_id=&date= : one row per child in the class, with the log if written. */
    public function dailyLogs(Request $request): JsonResponse
    {
        $data = $request->validate(['class_section_id' => ['required', 'uuid'], 'date' => ['required', 'date']]);
        $this->ensureClass($data['class_section_id']);

        $studentIds = Enrollment::query()->where('class_section_id', $data['class_section_id'])->where('status', 'ACTIVE')->pluck('student_id');
        $logs = DailyLog::query()->whereIn('student_id', $studentIds)->whereDate('log_date', $data['date'])->get()->keyBy('student_id');
        $students = Student::query()->whereIn('id', $studentIds)->orderBy('first_name_en')->get(['id', 'student_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar']);

        return response()->json(['data' => $students->map(fn ($s) => ['student' => $s, 'log' => $logs->get($s->id)])->values()]);
    }

    /** PUT /daily-logs: write or update one child's log for a day. */
    public function upsertDailyLog(Request $request): ModelResource
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'log_date' => ['required', 'date', 'before_or_equal:today'],
            'mood' => ['nullable', Rule::in(['HAPPY', 'CALM', 'TIRED', 'UPSET', 'UNWELL'])],
            'meals' => ['nullable', 'array'],
            'meals.*.meal' => ['required', Rule::in(['BREAKFAST', 'SNACK', 'LUNCH', 'AFTERNOON_SNACK'])],
            'meals.*.amount' => ['required', Rule::in(['ALL', 'MOST', 'SOME', 'NONE'])],
            'nap_start' => ['nullable', 'date'],
            'nap_end' => ['nullable', 'date', 'after:nap_start'],
            'toileting' => ['nullable', 'array'],
            'activities' => ['nullable', 'string', 'max:5000'],
            'teacher_note' => ['nullable', 'string', 'max:5000'],
            'photo_document_ids' => ['nullable', 'array', 'max:10'],
            'photo_document_ids.*' => ['uuid'],
        ]);
        $this->ensureStudentInMyClasses($data['student_id']);

        $log = DailyLog::query()->where('student_id', $data['student_id'])->whereDate('log_date', $data['log_date'])->first()
            ?? new DailyLog(['student_id' => $data['student_id'], 'log_date' => $data['log_date'], 'photo_document_ids' => [], 'author_id' => $request->user()->id]);
        $log->fill(collect($data)->except(['student_id', 'log_date'])->all())->save();

        return new ModelResource($log);
    }

    /** POST /daily-logs/publish {class_section_id, date}: share the day's logs with parents. */
    public function publishDailyLogs(Request $request): JsonResponse
    {
        $data = $request->validate(['class_section_id' => ['required', 'uuid'], 'date' => ['required', 'date']]);
        $this->ensureClass($data['class_section_id']);
        $studentIds = Enrollment::query()->where('class_section_id', $data['class_section_id'])->where('status', 'ACTIVE')->pluck('student_id');

        $count = DB::transaction(fn () => DailyLog::query()->whereIn('student_id', $studentIds)->whereDate('log_date', $data['date'])
            ->whereNull('published_at')->get()->each(fn ($log) => $log->forceFill(['published_at' => now()])->save())->count());

        return response()->json(['data' => ['published' => $count]]);
    }

    // ---- Development observations ----

    public function observations(Request $request): AnonymousResourceCollection
    {
        $query = DevelopmentObservation::query()->with(['domain:id,key,name_en,name_ar', 'observer:id,first_name,last_name'])
            ->whereIn('student_id', $this->access->apply(Student::query())->select('id'));

        return ModelResource::collection($this->listQuery(
            $request, $query, filters: ['student_id', 'domain_id', 'term_id', 'rating', 'shared_with_parent'], sorts: ['observed_on'], defaultSort: '-observed_on',
        ));
    }

    public function storeObservation(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'domain_id' => ['required', 'uuid', Rule::exists('development_domains', 'id')->where('tenant_id', $tenant)],
            'term_id' => ['nullable', 'uuid', Rule::exists('terms', 'id')->where('tenant_id', $tenant)],
            'observed_on' => ['required', 'date', 'before_or_equal:today'],
            'milestone' => ['nullable', 'string', 'max:255'],
            'rating' => ['nullable', Rule::in(DevelopmentObservation::ENUMS['rating'])],
            'note' => ['required', 'string', 'max:5000'],
            'shared_with_parent' => ['sometimes', 'boolean'],
        ]);
        $this->ensureStudentInMyClasses($data['student_id']);

        return (new ModelResource(DevelopmentObservation::query()->create($data + ['observer_id' => $request->user()->id])))->response()->setStatusCode(201);
    }

    public function updateObservation(Request $request, DevelopmentObservation $observation): ModelResource
    {
        $this->ensureStudentInMyClasses($observation->student_id);
        $observation->fill($request->validate([
            'milestone' => ['sometimes', 'nullable', 'string', 'max:255'],
            'rating' => ['sometimes', 'nullable', Rule::in(DevelopmentObservation::ENUMS['rating'])],
            'note' => ['sometimes', 'string', 'max:5000'],
            'shared_with_parent' => ['sometimes', 'boolean'],
        ]))->save();

        return new ModelResource($observation);
    }

    // ---- helpers ----

    private function inMyClasses($query)
    {
        $sections = $this->access->classSectionIds();

        return $query->whereHas('classSection', fn ($c) => $c->forAllowedSchools())
            ->when($sections !== null, fn ($q) => $q->whereIn('class_section_id', $sections));
    }

    private function ensureClass(string $sectionId): ClassSection
    {
        $section = ClassSection::query()->find($sectionId);
        $sections = $this->access->classSectionIds();
        if (! $section || ! TenantContext::current()->canAccessSchool($section->school_id) || ($sections !== null && ! in_array($section->id, $sections, true))) {
            abort(404);
        }

        return $section;
    }

    private function ensureStudentInMyClasses(string $studentId): void
    {
        abort_unless($this->access->apply(Student::query()->whereKey($studentId))->exists(), 404);
    }

    private function lessonPlanRules(): array
    {
        return [
            'class_section_id' => ['required', 'uuid'],
            'learning_area_id' => ['nullable', 'uuid', Rule::exists('learning_areas', 'id')->where('tenant_id', TenantContext::current()->id())],
            'week_start' => ['required', 'date'],
            'title' => ['required', 'string', 'max:200'],
            'objectives' => ['nullable', 'string', 'max:5000'],
            'content' => ['nullable', 'array'],
            'resources' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
