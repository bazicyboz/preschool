<?php

namespace App\Modules\Facility\Http\Controllers;

use App\Modules\Attendance\Models\StudentAttendance;
use App\Modules\Facility\Models\CareEntry;
use App\Modules\Facility\Models\Equipment;
use App\Modules\Facility\Models\Incident;
use App\Modules\Facility\Models\MaintenanceRequest;
use App\Modules\Facility\Models\Room;
use App\Modules\Facility\Models\RoomStaffSession;
use App\Modules\Facility\Models\SafetyCheck;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentAccess;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Daycare facility: rooms and staff-to-child ratios, care entries,
 * incidents, safety checks and drills, repairs and equipment.
 */
class FacilityController extends ApiController
{
    public function __construct(private StudentAccess $access) {}

    // ---- Rooms and ratios ------------------------------------------------

    /** GET /facility/rooms: each room with children and staff in it now. */
    public function rooms(Request $request): JsonResponse
    {
        $rooms = Room::query()->forAllowedSchools()
            ->with(['classSection:id,name', 'staffSessions' => fn ($q) => $q->whereNull('ended_at')->with('staff:id,first_name_en,last_name_en,first_name_ar,last_name_ar')])
            ->when($request->filled('school_id'), fn ($q) => $q->where('school_id', $request->string('school_id')))
            ->when(! $request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->orderBy('name_en')->get();

        $present = $this->presentBySection($rooms->pluck('class_section_id')->filter()->unique()->values()->all());

        return response()->json(['data' => $rooms->map(fn (Room $r) => $this->roomRow($r, $present))->values()]);
    }

    public function storeRoom(Request $request): JsonResponse
    {
        $room = Room::query()->create($this->roomData($request));

        return (new ModelResource($room))->response()->setStatusCode(201);
    }

    public function updateRoom(Request $request, Room $room): ModelResource
    {
        $this->ensureSchool($room->school_id);
        $room->fill($this->roomData($request, $room))->save();

        return new ModelResource($room);
    }

    public function destroyRoom(Room $room): JsonResponse
    {
        $this->ensureSchool($room->school_id);
        $room->delete();

        return response()->json(null, 204);
    }

    /** POST /facility/rooms/{room}/staff: a staff member starts or ends time in a room. */
    public function roomStaff(Request $request, Room $room): JsonResponse
    {
        $this->ensureSchool($room->school_id);
        $data = $request->validate([
            'staff_id' => ['required', 'uuid'],
            'action' => ['required', Rule::in(['IN', 'OUT'])],
        ]);
        $staff = Staff::query()->forAllowedSchools()->find($data['staff_id']);
        if (! $staff) {
            throw ValidationException::withMessages(['staff_id' => [__('validation.exists', ['attribute' => 'staff'])]]);
        }

        // A person is in one room at a time: going in closes any other open session.
        RoomStaffSession::query()->where('staff_id', $staff->id)->whereNull('ended_at')
            ->when($data['action'] === 'IN', fn ($q) => $q, fn ($q) => $q->where('room_id', $room->id))
            ->get()->each(fn ($s) => $s->forceFill(['ended_at' => now()])->save());

        if ($data['action'] === 'IN') {
            RoomStaffSession::query()->create(['room_id' => $room->id, 'staff_id' => $staff->id, 'started_at' => now()]);
        }

        $room->load(['classSection:id,name', 'staffSessions' => fn ($q) => $q->whereNull('ended_at')->with('staff:id,first_name_en,last_name_en,first_name_ar,last_name_ar')]);

        return response()->json(['data' => $this->roomRow($room, $this->presentBySection(array_filter([$room->class_section_id])))]);
    }

    /** GET /facility/rooms/{room}/children: the room's children today, with their latest care entries. */
    public function roomChildren(Request $request, Room $room): JsonResponse
    {
        $this->ensureSchool($room->school_id);
        if (! $room->class_section_id) {
            return response()->json(['data' => []]);
        }
        $date = $request->date('date')?->toDateString() ?? now()->toDateString();
        $ids = Enrollment::query()->where('class_section_id', $room->class_section_id)->where('status', 'ACTIVE')->pluck('student_id');
        $students = $this->access->apply(Student::query())->whereIn('id', $ids)->orderBy('first_name_en')
            ->get(['id', 'school_id', 'student_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar', 'date_of_birth']);

        $attendance = StudentAttendance::query()->whereIn('student_id', $students->pluck('id'))->whereDate('date', $date)->get()->keyBy('student_id');
        $entries = CareEntry::query()->whereIn('student_id', $students->pluck('id'))->whereDate('occurred_at', $date)
            ->orderByDesc('occurred_at')->get()->groupBy('student_id');
        $allergies = $request->user()->hasPermission('students.medical.read', $room->school_id)
            ? Student::query()->whereIn('id', $students->pluck('id'))->with('allergies:id,student_id,allergen,severity')->get()->mapWithKeys(fn ($s) => [$s->id => $s->allergies])
            : collect();

        return response()->json(['data' => $students->map(function (Student $s) use ($attendance, $entries, $allergies) {
            $a = $attendance->get($s->id);
            $mine = $entries->get($s->id, collect());
            $asleep = optional($mine->first(fn ($e) => in_array($e->kind, ['SLEEP_START', 'SLEEP_END'], true)))->kind === 'SLEEP_START';

            return [
                'student' => $s,
                'in_room' => $a && in_array($a->status, ['PRESENT', 'LATE', 'HALF_DAY'], true) && $a->check_in_at && ! $a->check_out_at,
                'attendance_status' => $a?->status,
                'asleep' => $asleep,
                'allergies' => $allergies->get($s->id, []),
                'entries' => $mine->take(6)->values(),
            ];
        })->values()]);
    }

    // ---- Care entries ----------------------------------------------------

    public function careEntries(Request $request): AnonymousResourceCollection
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $query = CareEntry::query()->whereHas('student', fn ($s) => $this->access->apply($s))
            ->with(['student:id,first_name_en,last_name_en,first_name_ar,last_name_ar', 'recordedBy:id,first_name,last_name'])
            ->when($request->filled('date'), fn ($q) => $q->whereDate('occurred_at', $request->date('date')));

        return ModelResource::collection($this->listQuery($request, $query,
            filters: ['student_id', 'room_id', 'kind'], sorts: ['occurred_at'], searchable: ['note'], defaultSort: '-occurred_at'));
    }

    public function storeCareEntry(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'room_id' => ['nullable', 'uuid'],
            'kind' => ['required', Rule::in(CareEntry::ENUMS['kind'])],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->ensureStudent($data['student_id']);
        if (! empty($data['room_id']) && ! Room::query()->forAllowedSchools()->whereKey($data['room_id'])->exists()) {
            throw ValidationException::withMessages(['room_id' => [__('validation.exists', ['attribute' => 'room'])]]);
        }
        $entry = CareEntry::query()->create($data + ['occurred_at' => now(), 'recorded_by_id' => $request->user()->id]);

        return (new ModelResource($entry))->response()->setStatusCode(201);
    }

    public function destroyCareEntry(Request $request, CareEntry $entry): JsonResponse
    {
        $this->ensureStudent($entry->student_id);
        abort_unless($entry->created_at->isToday(), 422, __('messages.forbidden'));
        $entry->delete();

        return response()->json(null, 204);
    }

    // ---- Incidents -------------------------------------------------------

    public function incidents(Request $request): AnonymousResourceCollection
    {
        $query = Incident::query()->forAllowedSchools()->whereHas('student', fn ($s) => $this->access->apply($s))
            ->with(['student:id,first_name_en,last_name_en,first_name_ar,last_name_ar', 'room:id,name_en,name_ar', 'reportedBy:id,first_name,last_name', 'reviewedBy:id,first_name,last_name'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('occurred_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('occurred_at', '<=', $request->date('to')));

        return ModelResource::collection($this->listQuery($request, $query,
            filters: ['school_id', 'student_id', 'room_id', 'kind', 'status'], sorts: ['occurred_at'],
            searchable: ['description', 'location', 'injury'], defaultSort: '-occurred_at'));
    }

    public function showIncident(Incident $incident): ModelResource
    {
        $this->ensureIncident($incident);

        return new ModelResource($incident->load(['student:id,first_name_en,last_name_en,first_name_ar,last_name_ar', 'room:id,name_en,name_ar', 'reportedBy:id,first_name,last_name', 'reviewedBy:id,first_name,last_name']));
    }

    public function storeIncident(Request $request): JsonResponse
    {
        $data = $this->incidentData($request);
        $student = $this->ensureStudent($data['student_id']);
        $incident = Incident::query()->create($data + ['school_id' => $student->school_id, 'reported_by_id' => $request->user()->id, 'status' => 'OPEN']);

        return $this->showIncident($incident)->response()->setStatusCode(201);
    }

    public function updateIncident(Request $request, Incident $incident): ModelResource
    {
        $this->ensureIncident($incident);
        abort_if($incident->status === 'REVIEWED', 422, __('messages.forbidden'));
        $incident->fill($this->incidentData($request, $incident))->save();

        return $this->showIncident($incident);
    }

    /** POST /incidents/{incident}/review: the principal reads and signs off the report. */
    public function reviewIncident(Request $request, Incident $incident): ModelResource
    {
        $this->ensureIncident($incident);
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:5000']]);
        $incident->forceFill(['status' => 'REVIEWED', 'reviewed_by_id' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $data['review_note'] ?? null])->save();

        return $this->showIncident($incident);
    }

    // ---- Safety checks, drills, cleaning ---------------------------------

    public function safetyChecks(Request $request): AnonymousResourceCollection
    {
        $query = SafetyCheck::query()->forAllowedSchools()->with(['room:id,name_en,name_ar', 'doneBy:id,first_name,last_name'])
            ->when($request->filled('date'), fn ($q) => $q->whereDate('check_date', $request->date('date')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('check_date', '>=', $request->date('from')));

        return ModelResource::collection($this->listQuery($request, $query,
            filters: ['school_id', 'kind', 'drill_type', 'room_id'], sorts: ['check_date', 'created_at'], searchable: ['title', 'notes'], defaultSort: '-check_date'));
    }

    public function storeSafetyCheck(Request $request): JsonResponse
    {
        $data = $this->safetyData($request);
        $check = SafetyCheck::query()->create($data + ['done_by_id' => $request->user()->id]);

        return (new ModelResource($check->load(['room:id,name_en,name_ar', 'doneBy:id,first_name,last_name'])))->response()->setStatusCode(201);
    }

    public function updateSafetyCheck(Request $request, SafetyCheck $check): ModelResource
    {
        $this->ensureSchool($check->school_id);
        $check->fill($this->safetyData($request, $check) + ['done_by_id' => $request->user()->id])->save();

        return new ModelResource($check->load(['room:id,name_en,name_ar', 'doneBy:id,first_name,last_name']));
    }

    // ---- Repairs ---------------------------------------------------------

    public function maintenance(Request $request): AnonymousResourceCollection
    {
        $query = MaintenanceRequest::query()->forAllowedSchools()->with(['room:id,name_en,name_ar', 'reportedBy:id,first_name,last_name'])
            ->when($request->boolean('open'), fn ($q) => $q->where('status', '!=', 'FIXED'));

        return ModelResource::collection($this->listQuery($request, $query,
            filters: ['school_id', 'room_id', 'priority', 'status'], sorts: ['created_at', 'priority'], searchable: ['title', 'details'], defaultSort: '-created_at'));
    }

    public function storeMaintenance(Request $request): JsonResponse
    {
        $data = $this->maintenanceData($request);
        $item = MaintenanceRequest::query()->create($data + ['reported_by_id' => $request->user()->id, 'status' => 'REPORTED']);

        return (new ModelResource($item->load(['room:id,name_en,name_ar', 'reportedBy:id,first_name,last_name'])))->response()->setStatusCode(201);
    }

    public function updateMaintenance(Request $request, MaintenanceRequest $item): ModelResource
    {
        $this->ensureSchool($item->school_id);
        $data = $this->maintenanceData($request, $item);
        if (($data['status'] ?? null) === 'FIXED' && $item->status !== 'FIXED') {
            $data['fixed_at'] = now();
        } elseif (isset($data['status']) && $data['status'] !== 'FIXED') {
            $data['fixed_at'] = null;
        }
        $item->fill($data)->save();

        return new ModelResource($item->load(['room:id,name_en,name_ar', 'reportedBy:id,first_name,last_name']));
    }

    // ---- Equipment -------------------------------------------------------

    public function equipment(Request $request): AnonymousResourceCollection
    {
        $query = Equipment::query()->forAllowedSchools()->with('room:id,name_en,name_ar')
            ->when($request->boolean('due'), fn ($q) => $q->whereNotNull('next_service_on')->whereDate('next_service_on', '<=', now()->addDays(30)));

        return ModelResource::collection($this->listQuery($request, $query,
            filters: ['school_id', 'room_id', 'status'], sorts: ['name', 'next_service_on'], searchable: ['name', 'notes'], defaultSort: 'next_service_on'));
    }

    public function storeEquipment(Request $request): JsonResponse
    {
        $item = Equipment::query()->create($this->equipmentData($request));

        return (new ModelResource($item->load('room:id,name_en,name_ar')))->response()->setStatusCode(201);
    }

    public function updateEquipment(Request $request, Equipment $item): ModelResource
    {
        $this->ensureSchool($item->school_id);
        $item->fill($this->equipmentData($request, $item))->save();

        return new ModelResource($item->load('room:id,name_en,name_ar'));
    }

    public function destroyEquipment(Equipment $item): JsonResponse
    {
        $this->ensureSchool($item->school_id);
        $item->delete();

        return response()->json(null, 204);
    }

    /** GET /facility/summary: the counts at the top of the facility page. */
    public function summary(Request $request): JsonResponse
    {
        $rooms = json_decode($this->rooms($request)->getContent(), true)['data'];
        $today = now()->toDateString();

        return response()->json(['data' => [
            'rooms' => count($rooms),
            'rooms_short' => collect($rooms)->where('short', true)->count(),
            'children_in' => collect($rooms)->sum('children'),
            'staff_in' => collect($rooms)->sum('staff'),
            'incidents_open' => Incident::query()->forAllowedSchools()->whereHas('student', fn ($s) => $this->access->apply($s))->where('status', 'OPEN')->count(),
            'incidents_today' => Incident::query()->forAllowedSchools()->whereHas('student', fn ($s) => $this->access->apply($s))->whereDate('occurred_at', $today)->count(),
            'opening_done' => SafetyCheck::query()->forAllowedSchools()->where('kind', 'OPENING')->whereDate('check_date', $today)->whereNotNull('completed_at')->exists(),
            'last_fire_drill' => SafetyCheck::query()->forAllowedSchools()->where('kind', 'DRILL')->where('drill_type', 'FIRE')->max('check_date'),
            'repairs_open' => MaintenanceRequest::query()->forAllowedSchools()->where('status', '!=', 'FIXED')->count(),
            'equipment_due' => Equipment::query()->forAllowedSchools()->whereNotNull('next_service_on')->whereDate('next_service_on', '<=', now()->addDays(30))->count(),
        ]]);
    }

    // ---- Helpers ---------------------------------------------------------

    /** @param list<string> $sectionIds  @return Collection<string,int> children checked in now, by class section */
    private function presentBySection(array $sectionIds): Collection
    {
        if (! $sectionIds) {
            return collect();
        }

        return StudentAttendance::query()->whereIn('class_section_id', $sectionIds)->whereDate('date', now()->toDateString())
            ->whereIn('status', ['PRESENT', 'LATE', 'HALF_DAY'])->whereNotNull('check_in_at')->whereNull('check_out_at')
            ->selectRaw('class_section_id, count(*) as n')->groupBy('class_section_id')->pluck('n', 'class_section_id')->map(fn ($n) => (int) $n);
    }

    private function roomRow(Room $r, Collection $present): array
    {
        $children = $r->class_section_id ? $present->get($r->class_section_id, 0) : 0;
        $staff = $r->staffSessions->count();
        $needed = $children > 0 ? (int) ceil($children / max(1, $r->children_per_staff)) : 0;

        return $r->only(['id', 'school_id', 'class_section_id', 'name_en', 'name_ar', 'age_group', 'children_per_staff', 'capacity', 'is_active']) + [
            'class_section' => $r->classSection?->only(['id', 'name']),
            'children' => $children,
            'staff' => $staff,
            'staff_needed' => $needed,
            'short' => $staff < $needed,
            'staff_in' => $r->staffSessions->map(fn ($s) => ['session_id' => $s->id, 'started_at' => $s->started_at] + ($s->staff?->only(['id', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar']) ?? []))->values(),
        ];
    }

    private function roomData(Request $request, ?Room $room = null): array
    {
        $tenant = TenantContext::current()->id();
        $required = $room ? 'sometimes' : 'required';
        $data = $request->validate([
            'school_id' => [$required, 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'class_section_id' => ['nullable', 'uuid', Rule::exists('class_sections', 'id')->where('tenant_id', $tenant)],
            'name_en' => [$required, 'string', 'max:100'],
            'name_ar' => ['nullable', 'string', 'max:100'],
            'age_group' => ['nullable', 'string', 'max:60'],
            'children_per_staff' => [$required, 'integer', 'min:1', 'max:30'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['school_id'])) {
            $this->ensureSchool($data['school_id'], 'school_id');
        }

        return $data;
    }

    private function incidentData(Request $request, ?Incident $incident = null): array
    {
        $required = $incident ? 'sometimes' : 'required';
        $data = $request->validate([
            'student_id' => [$incident ? 'prohibited' : 'required', 'uuid'],
            'room_id' => ['nullable', 'uuid'],
            'kind' => [$required, Rule::in(Incident::ENUMS['kind'])],
            'occurred_at' => [$required, 'date', 'before_or_equal:now'],
            'location' => ['nullable', 'string', 'max:150'],
            'description' => [$required, 'string', 'max:5000'],
            'injury' => ['nullable', 'string', 'max:255'],
            'first_aid' => ['nullable', 'string', 'max:5000'],
            'witness' => ['nullable', 'string', 'max:150'],
            'parent_notified_at' => ['nullable', 'date', 'before_or_equal:now'],
            'parent_notified_how' => ['nullable', Rule::in(['PHONE', 'IN_PERSON', 'MESSAGE', 'AT_PICKUP'])],
        ]);
        if (! empty($data['room_id']) && ! Room::query()->forAllowedSchools()->whereKey($data['room_id'])->exists()) {
            throw ValidationException::withMessages(['room_id' => [__('validation.exists', ['attribute' => 'room'])]]);
        }

        return $data;
    }

    private function safetyData(Request $request, ?SafetyCheck $check = null): array
    {
        $tenant = TenantContext::current()->id();
        $required = $check ? 'sometimes' : 'required';
        $data = $request->validate([
            'school_id' => [$check ? 'prohibited' : 'required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'room_id' => ['nullable', 'uuid', Rule::exists('rooms', 'id')->where('tenant_id', $tenant)],
            'kind' => [$check ? 'prohibited' : 'required', Rule::in(SafetyCheck::ENUMS['kind'])],
            'title' => [$required, 'string', 'max:150'],
            'check_date' => [$required, 'date', 'before_or_equal:today'],
            'items' => ['nullable', 'array', 'max:60'],
            'items.*.label' => ['required', 'string', 'max:150'],
            'items.*.done' => ['required', 'boolean'],
            'drill_type' => ['nullable', Rule::in(SafetyCheck::ENUMS['drill_type'])],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'people_count' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'completed' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['school_id'])) {
            $this->ensureSchool($data['school_id'], 'school_id');
        }
        if (array_key_exists('completed', $data)) {
            $data['completed_at'] = $data['completed'] ? ($check?->completed_at ?? now()) : null;
            unset($data['completed']);
        }

        return $data;
    }

    private function maintenanceData(Request $request, ?MaintenanceRequest $item = null): array
    {
        $tenant = TenantContext::current()->id();
        $required = $item ? 'sometimes' : 'required';
        $data = $request->validate([
            'school_id' => [$item ? 'prohibited' : 'required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'room_id' => ['nullable', 'uuid', Rule::exists('rooms', 'id')->where('tenant_id', $tenant)],
            'title' => [$required, 'string', 'max:150'],
            'details' => ['nullable', 'string', 'max:5000'],
            'priority' => ['sometimes', Rule::in(MaintenanceRequest::ENUMS['priority'])],
            'status' => [$item ? 'sometimes' : 'prohibited', Rule::in(MaintenanceRequest::ENUMS['status'])],
            'resolution' => ['nullable', 'string', 'max:500'],
        ]);
        if (isset($data['school_id'])) {
            $this->ensureSchool($data['school_id'], 'school_id');
        }

        return $data;
    }

    private function equipmentData(Request $request, ?Equipment $item = null): array
    {
        $tenant = TenantContext::current()->id();
        $required = $item ? 'sometimes' : 'required';
        $data = $request->validate([
            'school_id' => [$required, 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'room_id' => ['nullable', 'uuid', Rule::exists('rooms', 'id')->where('tenant_id', $tenant)],
            'name' => [$required, 'string', 'max:150'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'last_service_on' => ['nullable', 'date'],
            'next_service_on' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(Equipment::ENUMS['status'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        if (isset($data['school_id'])) {
            $this->ensureSchool($data['school_id'], 'school_id');
        }

        return $data;
    }

    private function ensureSchool(string $schoolId, ?string $field = null): void
    {
        if (TenantContext::current()->canAccessSchool($schoolId)) {
            return;
        }
        if ($field) {
            throw ValidationException::withMessages([$field => [__('messages.school_not_allowed')]]);
        }
        abort(404);
    }

    private function ensureStudent(string $studentId): Student
    {
        $student = $this->access->apply(Student::query())->find($studentId);
        if (! $student) {
            throw ValidationException::withMessages(['student_id' => [__('validation.exists', ['attribute' => 'student'])]]);
        }

        return $student;
    }

    private function ensureIncident(Incident $incident): void
    {
        $this->ensureSchool($incident->school_id);
        abort_unless($this->access->apply(Student::query())->whereKey($incident->student_id)->exists(), 404);
    }
}
