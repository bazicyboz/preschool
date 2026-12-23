<?php

namespace Database\Factories;

use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AcademicYear> */
class AcademicYearFactory extends Factory
{
    protected $model = AcademicYear::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'name' => '2026-2027', 'start_date' => '2026-08-31', 'end_date' => '2027-07-02', 'is_current' => true];
    }
}
