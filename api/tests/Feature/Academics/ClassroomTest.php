<?php

require_once __DIR__.'/../SchoolSetup.php';

use App\Modules\Students\Models\DevelopmentDomain;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);
});

it('runs a lesson plan from draft to approval', function () {
    $teacher = $this->actingAsUser($this->s->teacherUser);
    $plan = $teacher->postJson('/api/v1/lesson-plans', [
        'class_section_id' => $this->s->classA->id, 'week_start' => '2026-09-07', 'title' => 'Under the sea', 'objectives' => 'Name five sea animals',
    ])->assertCreated()->json('data');

    $this->actingAsUser($this->principal)->postJson("/api/v1/lesson-plans/{$plan['id']}/approve")->assertStatus(422);
    $this->actingAsUser($this->s->teacherUser)->patchJson("/api/v1/lesson-plans/{$plan['id']}", ['status' => 'SUBMITTED'])->assertOk();
    $this->actingAsUser($this->s->teacherUser)->postJson("/api/v1/lesson-plans/{$plan['id']}/approve")->assertForbidden();
    $this->actingAsUser($this->principal)->postJson("/api/v1/lesson-plans/{$plan['id']}/approve")->assertOk()->assertJsonPath('data.status', 'APPROVED');
    $this->actingAsUser($this->s->teacherUser)->patchJson("/api/v1/lesson-plans/{$plan['id']}", ['title' => 'Changed'])->assertStatus(422);
});

it('keeps teachers to their own classes', function () {
    $teacher = $this->actingAsUser($this->s->teacherUser);

    $teacher->postJson('/api/v1/lesson-plans', ['class_section_id' => $this->s->classB->id, 'week_start' => '2026-09-07', 'title' => 'Not mine'])->assertNotFound();
    $teacher->getJson("/api/v1/daily-logs?class_section_id={$this->s->classB->id}&date=2026-09-07")->assertNotFound();
    $teacher->putJson('/api/v1/daily-logs', ['student_id' => $this->s->childB->id, 'log_date' => '2026-09-07'])->assertNotFound();
});

it('writes daily logs and publishes them for parents', function () {
    $teacher = $this->actingAsUser($this->s->teacherUser);
    $payload = [
        'student_id' => $this->s->childA->id, 'log_date' => '2026-09-07', 'mood' => 'HAPPY',
        'meals' => [['meal' => 'LUNCH', 'amount' => 'MOST']], 'teacher_note' => 'Painted a fish',
    ];

    $teacher->putJson('/api/v1/daily-logs', $payload)->assertCreated()->assertJsonPath('data.mood', 'HAPPY');
    $teacher->putJson('/api/v1/daily-logs', ['mood' => 'TIRED'] + $payload)->assertOk(); // same child and day: updated, not duplicated

    $rows = $teacher->getJson("/api/v1/daily-logs?class_section_id={$this->s->classA->id}&date=2026-09-07")->assertOk()->json('data');
    expect($rows)->toHaveCount(1)->and($rows[0]['log']['mood'])->toBe('TIRED');

    $teacher->postJson('/api/v1/daily-logs/publish', ['class_section_id' => $this->s->classA->id, 'date' => '2026-09-07'])
        ->assertOk()->assertJsonPath('data.published', 1);
});

it('records development observations', function () {
    $domain = DevelopmentDomain::query()->forceCreate(['tenant_id' => $this->tenant->id, 'key' => 'communication', 'name_en' => 'Communication and language', 'sequence' => 1]);
    $teacher = $this->actingAsUser($this->s->teacherUser);

    $obs = $teacher->postJson('/api/v1/observations', [
        'student_id' => $this->s->childA->id, 'domain_id' => $domain->id, 'observed_on' => '2026-09-08', 'rating' => 'DEVELOPING',
        'note' => 'Uses three-word sentences', 'shared_with_parent' => true,
    ])->assertCreated()->json('data');

    $teacher->patchJson("/api/v1/observations/{$obs['id']}", ['rating' => 'SECURE'])->assertOk();
    $teacher->getJson('/api/v1/observations?filter[student_id]='.$this->s->childA->id)->assertJsonCount(1, 'data');
    $teacher->postJson('/api/v1/observations', ['student_id' => $this->s->childB->id, 'domain_id' => $domain->id, 'observed_on' => '2026-09-08', 'note' => 'x'])
        ->assertNotFound();
});

it('lists school events and class activities', function () {
    $this->actingAsUser($this->principal)->postJson('/api/v1/activities', [
        'school_id' => $this->school->id, 'title' => 'National Day celebration', 'starts_at' => '2026-12-01T08:00:00Z', 'category' => 'event',
    ])->assertCreated();
    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/activities', [
        'school_id' => $this->school->id, 'class_section_id' => $this->s->classA->id, 'title' => 'Farm visit', 'starts_at' => '2026-10-10T07:30:00Z', 'requires_consent' => true,
    ])->assertCreated();

    $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/activities')->assertJsonCount(2, 'data');
});
