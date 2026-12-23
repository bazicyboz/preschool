<?php

namespace Database\Factories;

use App\Modules\Academics\Models\Program;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Program> */
class ProgramFactory extends Factory
{
    protected $model = Program::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'code' => strtoupper(fake()->unique()->bothify('FS#?')), 'name_en' => 'Foundation Stage', 'min_age_months' => 36, 'max_age_months' => 60, 'sequence' => 1];
    }
}
