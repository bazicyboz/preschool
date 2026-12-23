<?php

namespace App\Modules\Transport\Http\Controllers;

use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use App\Modules\Transport\Models\RouteStop;
use App\Modules\Transport\Models\StudentTransport;
use App\Modules\Transport\Models\TransportRoute;
use App\Modules\Transport\Models\Vehicle;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Vehicles, routes with ordered stops, and which child rides which route. */
class TransportController
{
    public function vehicles(): JsonResponse
    {
        return response()->json(['data' => Vehicle::query()->forAllowedSchools()->orderBy('plate_no')->get()]);
    }

    public function storeVehicle(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'plate_no' => ['required', 'string', 'max:30', Rule::unique('vehicles', 'plate_no')->where('tenant_id', $tenant)],
            'model' => ['nullable', 'string', 'max:100'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'registration_expiry' => ['nullable', 'date'],
            'insurance_expiry' => ['nullable', 'date'],
            'gps_device_id' => ['nullable', 'string', 'max:100'],
        ]);
        $this->ensureSchool($data['school_id']);

        return response()->json(['data' => Vehicle::query()->create($data)], 201);
    }

    public function routes(): JsonResponse
    {
        return response()->json(['data' => TransportRoute::query()->forAllowedSchools()
            ->with(['stops', 'vehicle:id,plate_no,capacity', 'driver:id,first_name_en,last_name_en', 'supervisor:id,first_name_en,last_name_en'])
            ->orderBy('code')->get()]);
    }

    /** POST /routes with its stops in order. */
    public function storeRoute(Request $request): JsonResponse
    {
        $data = $request->validate($this->routeRules() + $this->stopRules());
        $this->ensureSchool($data['school_id']);
        $this->ensureStaffAndVehicle($data);

        $route = DB::transaction(function () use ($data) {
            $route = TransportRoute::query()->create(collect($data)->except('stops')->all() + ['is_active' => true]);
            $this->writeStops($route, $data['stops']);

            return $route;
        });

        return response()->json(['data' => $route->load('stops')], 201);
    }

    public function updateRoute(Request $request, TransportRoute $route): JsonResponse
    {
        $this->ensureSchool($route->school_id);
        $rules = array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->routeRules($route));
        $data = $request->validate($rules + array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->stopRules()));
        $this->ensureStaffAndVehicle($data + ['school_id' => $route->school_id]);

        DB::transaction(function () use ($route, $data) {
            $route->fill(collect($data)->except(['stops', 'school_id'])->all())->save();
            if (isset($data['stops'])) {
                if (StudentTransport::query()->where('route_id', $route->id)->exists()) {
                    throw ValidationException::withMessages(['stops' => ['Move the children off this route before changing its stops.']]);
                }
                $route->stops()->delete();
                $this->writeStops($route, $data['stops']);
            }
        });

        return response()->json(['data' => $route->load('stops')]);
    }

    /** PUT /students/{student}/transport */
    public function assignStudent(Request $request, Student $student): JsonResponse
    {
        $this->ensureSchool($student->school_id);
        $data = $request->validate([
            'route_id' => ['required', 'uuid'],
            'stop_id' => ['required', 'uuid'],
            'direction' => ['required', Rule::in(['PICKUP', 'DROP', 'BOTH'])],
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', TenantContext::current()->id())],
            'start_date' => ['required', 'date'],
        ]);
        $route = TransportRoute::query()->findOrFail($data['route_id']);
        abort_unless($route->school_id === $student->school_id, 422, 'The route belongs to another branch.');
        abort_unless(RouteStop::query()->where('route_id', $route->id)->whereKey($data['stop_id'])->exists(), 422, 'The stop is not on this route.');

        $riders = StudentTransport::query()->where('route_id', $route->id)->whereNull('end_date')->where('student_id', '!=', $student->id)->count();
        $capacity = $route->vehicle_id ? Vehicle::query()->whereKey($route->vehicle_id)->value('capacity') : null;
        if ($capacity !== null && $riders >= $capacity) {
            throw ValidationException::withMessages(['route_id' => ['The vehicle on this route is full.']]);
        }

        $assignment = DB::transaction(function () use ($student, $data) {
            StudentTransport::query()->where('student_id', $student->id)->whereNull('end_date')->get()
                ->each(fn ($a) => $a->forceFill(['end_date' => $data['start_date']])->save());

            return StudentTransport::query()->create($data + ['student_id' => $student->id]);
        });

        return response()->json(['data' => $assignment], 201);
    }

    /** GET /routes/{route}/students: the route manifest with stop and parent phone. */
    public function manifest(TransportRoute $route): JsonResponse
    {
        $this->ensureSchool($route->school_id);

        return response()->json(['data' => self::riders($route)]);
    }

    public static function riders(TransportRoute $route, ?string $direction = null): array
    {
        $assignments = StudentTransport::query()->where('route_id', $route->id)->whereNull('end_date')
            ->when($direction, fn ($q) => $q->whereIn('direction', [$direction, 'BOTH']))
            ->get();
        $students = Student::query()->whereIn('id', $assignments->pluck('student_id'))->get(['id', 'student_no', 'first_name_en', 'last_name_en', 'first_name_ar'])->keyBy('id');
        $stops = RouteStop::query()->where('route_id', $route->id)->get()->keyBy('id');
        $phones = StudentGuardian::query()->whereIn('student_id', $assignments->pluck('student_id'))->where('is_primary', true)
            ->join('guardians', 'guardians.id', '=', 'student_guardians.guardian_id')
            ->pluck('guardians.phone', 'student_guardians.student_id');

        return $assignments->map(fn ($a) => [
            'student' => $students[$a->student_id] ?? null,
            'stop' => $stops[$a->stop_id]?->only(['id', 'sequence', 'name', 'pickup_time', 'drop_time']),
            'direction' => $a->direction,
            'guardian_phone' => $phones[$a->student_id] ?? null,
        ])->sortBy('stop.sequence')->values()->all();
    }

    private function writeStops(TransportRoute $route, array $stops): void
    {
        foreach (array_values($stops) as $i => $stop) {
            $route->stops()->create($stop + ['sequence' => $i + 1]);
        }
    }

    private function ensureStaffAndVehicle(array $data): void
    {
        foreach (['driver_id', 'supervisor_id'] as $field) {
            if (! empty($data[$field]) && ! Staff::query()->whereKey($data[$field])->where('school_id', $data['school_id'])->exists()) {
                throw ValidationException::withMessages([$field => ['Choose a staff member from this branch.']]);
            }
        }
        if (! empty($data['vehicle_id']) && ! Vehicle::query()->whereKey($data['vehicle_id'])->where('school_id', $data['school_id'])->exists()) {
            throw ValidationException::withMessages(['vehicle_id' => ['Choose a vehicle from this branch.']]);
        }
    }

    private function ensureSchool(string $schoolId): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($schoolId), 404);
    }

    private function routeRules(?TransportRoute $route = null): array
    {
        $tenant = TenantContext::current()->id();

        return [
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'code' => ['required', 'string', 'max:20', Rule::unique('transport_routes', 'code')->where('school_id', $route?->school_id ?? request('school_id'))->ignore($route?->id)],
            'name' => ['required', 'string', 'max:150'],
            'vehicle_id' => ['nullable', 'uuid'],
            'driver_id' => ['nullable', 'uuid'],
            'supervisor_id' => ['nullable', 'uuid'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function stopRules(): array
    {
        return [
            'stops' => ['required', 'array', 'min:1', 'max:60'],
            'stops.*.name' => ['required', 'string', 'max:150'],
            'stops.*.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'stops.*.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'stops.*.pickup_time' => ['nullable', 'date_format:H:i'],
            'stops.*.drop_time' => ['nullable', 'date_format:H:i'],
        ];
    }
}
