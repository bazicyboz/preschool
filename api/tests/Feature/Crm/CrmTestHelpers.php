<?php

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\Program;
use App\Modules\Crm\Models\EnquiryForm;
use App\Modules\Crm\Models\LeadSource;
use App\Modules\Crm\Models\PipelineStage;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;

/** Pipeline, sources, a program, a class and a website form for a tenant. */
function crmSetup(Tenant $tenant, School $school): array
{
    $t = ['tenant_id' => $tenant->id];
    $stages = collect([
        ['new', 1, false, false], ['contacted', 2, false, false], ['applied', 5, false, false],
        ['enrolled', 6, true, false], ['lost', 7, false, true],
    ])->mapWithKeys(fn ($s) => [$s[0] => PipelineStage::factory()->create($t + ['key' => $s[0], 'name_en' => ucfirst($s[0]), 'sequence' => $s[1], 'is_won' => $s[2], 'is_lost' => $s[3]])]);
    $source = LeadSource::factory()->create($t + ['key' => 'website', 'name_en' => 'Website']);
    $year = AcademicYear::factory()->create($t);
    $program = Program::factory()->create($t + ['code' => 'FS1']);
    $section = ClassSection::factory()->create($t + ['school_id' => $school->id, 'academic_year_id' => $year->id, 'program_id' => $program->id, 'capacity' => 2]);
    $form = EnquiryForm::query()->forceCreate($t + [
        'school_id' => $school->id, 'name' => 'Website form', 'public_key' => 'form-'.$tenant->slug,
        'allowed_origins' => ['https://www.littlestars.ae'], 'default_source_id' => $source->id,
        'fields' => ['parent_first_name', 'phone'], 'consent_text' => 'You may contact me.', 'consent_version' => 'v1', 'is_active' => true,
    ]);

    return compact('stages', 'source', 'year', 'program', 'section', 'form');
}
