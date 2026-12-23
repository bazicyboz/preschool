<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Transport: vehicles, transport_routes, route_stops, student_transport, trips, trip_events */
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->string('plate_no');
            $table->string('model')->nullable();
            $table->integer('capacity');
            $table->date('registration_expiry')->nullable();
            $table->date('insurance_expiry')->nullable();
            $table->string('gps_device_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique(['tenant_id', 'plate_no'], 'vehicles_tenant_id_plate_no_unique');
        });

        Schema::create('transport_routes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->string('code');
            $table->string('name');
            $table->uuid('vehicle_id')->nullable();
            $table->uuid('driver_id')->nullable()->comment('staff with designation Driver');
            $table->uuid('supervisor_id')->nullable()->comment('bus nanny / supervisor');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique(['school_id', 'code'], 'transport_routes_school_id_code_unique');
            $table->index(['tenant_id', 'driver_id'], 'transport_routes_tenant_id_driver_id_index');
        });

        Schema::create('route_stops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('route_id');
            $table->integer('sequence');
            $table->string('name');
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('pickup_time')->nullable()->comment('HH:MM');
            $table->string('drop_time')->nullable()->comment('HH:MM');
            $table->datetimes(3);
            $table->unique(['route_id', 'sequence'], 'route_stops_route_id_sequence_unique');
        });

        Schema::create('student_transport', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('route_id');
            $table->uuid('stop_id');
            $table->enum('direction', ['PICKUP', 'DROP', 'BOTH'])->default('BOTH');
            $table->uuid('academic_year_id');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'route_id'], 'student_transport_tenant_id_route_id_index');
            $table->index(['tenant_id', 'student_id'], 'student_transport_tenant_id_student_id_index');
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('route_id');
            $table->date('trip_date');
            $table->enum('direction', ['PICKUP', 'DROP', 'BOTH']);
            $table->enum('status', ['SCHEDULED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'])->default('SCHEDULED');
            $table->dateTime('started_at', 3)->nullable();
            $table->dateTime('ended_at', 3)->nullable();
            $table->uuid('driver_id')->nullable();
            $table->datetimes(3);
            $table->unique(['route_id', 'trip_date', 'direction'], 'trips_route_id_trip_date_direction_unique');
            $table->index(['tenant_id', 'trip_date'], 'trips_tenant_id_trip_date_index');
        });

        Schema::create('trip_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('trip_id');
            $table->uuid('student_id')->nullable();
            $table->uuid('stop_id')->nullable();
            $table->enum('type', ['BOARDED', 'DROPPED', 'ABSENT', 'INCIDENT']);
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->text('note')->nullable();
            $table->dateTime('occurred_at', 3)->useCurrent();
            $table->dateTime('created_at', 3)->useCurrent();
            $table->index(['tenant_id', 'trip_id', 'occurred_at'], 'trip_events_tenant_id_trip_id_occurred_at_index');
            $table->index(['tenant_id', 'student_id', 'occurred_at'], 'trip_events_tenant_id_student_id_occurred_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_events');
        Schema::dropIfExists('trips');
        Schema::dropIfExists('student_transport');
        Schema::dropIfExists('route_stops');
        Schema::dropIfExists('transport_routes');
        Schema::dropIfExists('vehicles');
    }
};
