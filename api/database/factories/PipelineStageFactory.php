<?php

namespace Database\Factories;

use App\Modules\Crm\Models\PipelineStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PipelineStage> */
class PipelineStageFactory extends Factory
{
    protected $model = PipelineStage::class;

    public function definition(): array
    {
        return ['key' => fake()->unique()->slug(2), 'name_en' => fake()->words(2, true), 'sequence' => fake()->numberBetween(1, 50)];
    }
}
