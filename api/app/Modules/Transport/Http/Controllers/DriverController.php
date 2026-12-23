<?php

namespace App\Modules\Transport\Http\Controllers;

use App\Modules\Communication\Services\Audience;
use App\Modules\Communication\Services\Notifier;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Student;
use App\Modules\Transport\Models\StudentTransport;
use App\Modules\Transport\Models\TransportRoute;
use App\Modules\Transport\Models\Trip;
use App\Modules\Transport\Models\TripEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The driver's screen: today's trips on their routes, the children to
 * collect or drop at each stop, and boarded / dropped taps. Parents get an
 * in-app message when their child boards or is dropped.
 */
class DriverController
{
    public function __construct(private Audience $audience, private Notifier $notifier) {}

    /** GET /driver/trips/today: creates today's pickup and drop trips for the driver's routes. */
    public function today(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $today = now('Asia/Dubai')->toDateString();
        $routes = TransportRoute::query()->where('driver_id', $staff->id)->where('is_active', true)->with('stops')->get();

        $trips = $routes->flatMap(fn (TransportRoute $route) => collect(['PICKUP', 'DROP'])->map(function ($direction) use ($route, $today, $staff) {
            $trip = Trip::query()->where('route_id', $route->id)->whereDate('trip_date', $today)->where('direction', $direction)->first()
                ?? Trip::query()->create(['route_id' => $route->id, 'trip_date' => $today, 'direction' => $direction, 'status' => 'SCHEDULED', 'driver_id' => $staff->id]);

            return $trip->toArray() + [
                'route' => $route->only(['id', 'code', 'name']),
                'stops' => $route->stops,
                'riders' => TransportController::riders($route, $direction),
                'events' => $trip->events()->get(['student_id', 'type', 'occurred_at']),
            ];
        }));

        return response()->json(['data' => $trips->values()]);
    }

    public function start(Request $request, Trip $trip): JsonResponse
    {
        $this->ensureMyTrip($request, $trip);
        abort_unless($trip->status === 'SCHEDULED', 422, 'This trip has already started.');
        $trip->forceFill(['status' => 'IN_PROGRESS', 'started_at' => now()])->save();

        return response()->json(['data' => $trip]);
    }

    public function end(Request $request, Trip $trip): JsonResponse
    {
        $this->ensureMyTrip($request, $trip);
        abort_unless($trip->status === 'IN_PROGRESS', 422, 'This trip is not in progress.');
        $trip->forceFill(['status' => 'COMPLETED', 'ended_at' => now()])->save();

        return response()->json(['data' => $trip]);
    }

    /** POST /trips/{trip}/events {type, student_id?, stop_id?, latitude?, longitude?, note?} */
    public function event(Request $request, Trip $trip): JsonResponse
    {
        $this->ensureMyTrip($request, $trip);
        abort_unless($trip->status === 'IN_PROGRESS', 422, 'Start the trip first.');
        $data = $request->validate([
            'type' => ['required', Rule::in(TripEvent::ENUMS['type'])],
            'student_id' => ['nullable', 'required_unless:type,INCIDENT', 'uuid'],
            'stop_id' => ['nullable', 'uuid'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'note' => ['nullable', 'required_if:type,INCIDENT', 'string', 'max:2000'],
        ]);

        if (! empty($data['student_id'])) {
            abort_unless(StudentTransport::query()->where('route_id', $trip->route_id)->where('student_id', $data['student_id'])->whereNull('end_date')->exists(), 422, 'This child is not on this route.');
            abort_if(TripEvent::query()->where('trip_id', $trip->id)->where('student_id', $data['student_id'])->where('type', $data['type'])->exists(), 422, 'Already recorded.');
        }

        $event = $trip->events()->create($data + ['occurred_at' => now()]);

        if (in_array($data['type'], ['BOARDED', 'DROPPED'], true)) {
            $child = Student::query()->find($data['student_id']);
            $time = now('Asia/Dubai')->format('H:i');
            [$en, $ar] = $data['type'] === 'BOARDED'
                ? ["{$child->first_name_en} boarded the bus at $time", ($child->first_name_ar ?: $child->first_name_en)." صعد إلى الحافلة الساعة $time"]
                : ["{$child->first_name_en} was dropped off at $time", 'تم إنزال '.($child->first_name_ar ?: $child->first_name_en)." الساعة $time"];
            $this->notifier->send($this->audience->parentsOf($child->id), 'transport.'.strtolower($data['type']), ['en' => [$en, $en], 'ar' => [$ar, $ar]], data: ['trip_id' => $trip->id]);
        }

        return response()->json(['data' => $event], 201);
    }

    private function staff(Request $request): Staff
    {
        return Staff::query()->where('user_id', $request->user()->id)->first() ?? abort(403, 'Your login is not linked to a staff record.');
    }

    private function ensureMyTrip(Request $request, Trip $trip): void
    {
        $staff = Staff::query()->where('user_id', $request->user()->id)->first();
        $routeDriver = TransportRoute::query()->whereKey($trip->route_id)->value('driver_id');
        abort_unless($staff && in_array($staff->id, [$trip->driver_id, $routeDriver], true), 404);
    }
}
