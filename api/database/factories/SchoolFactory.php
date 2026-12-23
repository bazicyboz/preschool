<?php

namespace Database\Factories;

use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<School> */
class SchoolFactory extends Factory
{
    protected $model = School::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'code' => strtoupper(fake()->unique()->bothify('??##')),
            'name_en' => fake()->city().' Branch',
            'emirate' => 'DXB',
            'regulator' => 'KHDA',
            'capacity' => 100,
        ];
    }
}
