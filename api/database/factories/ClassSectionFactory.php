<?php

namespace Database\Factories;

use App\Modules\Academics\Models\ClassSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ClassSection> */
class ClassSectionFactory extends Factory
{
    protected $model = ClassSection::class;

    public function definition(): array
    {
        return ['name' => fake()->unique()->bothify('Class ?#'), 'capacity' => 16];
    }
}
