<?php

namespace Database\Factories;

use App\Modules\Crm\Models\LeadSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LeadSource> */
class LeadSourceFactory extends Factory
{
    protected $model = LeadSource::class;

    public function definition(): array
    {
        return ['key' => fake()->unique()->slug(1), 'name_en' => fake()->word()];
    }
}
