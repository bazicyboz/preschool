<?php

require_once __DIR__.'/../SchoolSetup.php';
require_once __DIR__.'/PortalTestHelpers.php';

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->parent = giveMotherPortalAccess($this, $this->s, $this->admin);
});

it('lets a parent message the class teacher and the teacher reply', function () {
    $conversation = $this->actingAsUser($this->parent)->postJson('/api/v1/conversations', [
        'student_id' => $this->s->childA->id, 'subject' => 'Pickup on Thursday', 'body' => 'Her uncle will collect her.',
    ])->assertCreated()->json('data');

    expect(collect($conversation['participants'])->pluck('user_id')->all())->toContain($this->s->teacherUser->id);

    $list = $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/conversations')->assertOk()->json('data');
    expect($list[0]['unread'])->toBe(1);
    $this->actingAsUser($this->s->teacherUser)->postJson("/api/v1/conversations/{$conversation['id']}/messages", ['body' => 'Thanks, noted.'])->assertCreated();

    $messages = $this->actingAsUser($this->parent)->getJson("/api/v1/conversations/{$conversation['id']}/messages")->assertOk()->json('data');
    expect(collect($messages)->pluck('body')->all())->toBe(['Her uncle will collect her.', 'Thanks, noted.']);
    $this->assertDatabaseHas('notifications', ['user_id' => $this->parent->id, 'event' => 'message.received']);
});

it('keeps conversations to their participants', function () {
    $conversation = $this->actingAsUser($this->parent)->postJson('/api/v1/conversations', [
        'student_id' => $this->s->childA->id, 'subject' => 'Hello', 'body' => 'Hi',
    ])->assertCreated()->json('data');

    $other = otherFamily($this, $this->s);
    $this->actingAsUser($other->teacherUser)->getJson("/api/v1/conversations/{$conversation['id']}/messages")->assertNotFound();
    // A parent cannot open a conversation about a child who is not theirs.
    $this->actingAsUser($this->parent)->postJson('/api/v1/conversations', ['student_id' => $other->childA->id, 'subject' => 'x', 'body' => 'y'])->assertNotFound();
});

it('sends an announcement to parents and marks notifications read', function () {
    $sent = $this->actingAsUser($this->admin)->postJson('/api/v1/announcements', [
        'school_id' => $this->school->id, 'title_en' => 'Sports day', 'title_ar' => 'اليوم الرياضي', 'body_en' => 'Friday at 9', 'channels' => ['IN_APP'],
        'audiences' => [['audience_type' => 'PARENTS']],
    ])->assertCreated()->json('recipients');
    expect($sent)->toBe(1);

    $inbox = $this->actingAsUser($this->parent)->getJson('/api/v1/notifications')->assertOk()->json('data');
    expect($inbox)->toHaveCount(1)->and($inbox[0]['subject'])->toBe('اليوم الرياضي');

    $this->actingAsUser($this->parent)->postJson("/api/v1/notifications/{$inbox[0]['id']}/read")->assertOk();
    expect(DB::table('notifications')->where('id', $inbox[0]['id'])->value('read_at'))->not->toBeNull();
});

it('holds a scheduled announcement until the publish command runs', function () {
    $this->actingAsUser($this->admin)->postJson('/api/v1/announcements', [
        'school_id' => $this->school->id, 'title_en' => 'Later', 'body_en' => 'Soon', 'channels' => ['IN_APP'],
        'publish_at' => now()->addHour()->toIso8601String(), 'audiences' => [['audience_type' => 'PARENTS']],
    ])->assertCreated()->assertJsonPath('recipients', null);
    expect(DB::table('notifications')->count())->toBe(0);

    $this->travel(2)->hours();
    $this->artisan('communication:publish-announcements')->assertSuccessful();
    expect(DB::table('notifications')->where('user_id', $this->parent->id)->count())->toBe(1);
});
