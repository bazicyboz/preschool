<?php

namespace Database\Factories;

use App\Modules\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Staff> */
class StaffFactory extends Factory
{
    protected $model = Staff::class;

    public function definition(): array
    {
        return [
            'employee_no' => fake()->unique()->bothify('EMP-####'),
            'first_name_en' => fake()->firstName(),
            'last_name_en' => fake()->lastName(),
            'designation' => 'Teacher',
            'join_date' => '2025-08-25',
            'status' => 'ACTIVE',
        ];
    }
}
