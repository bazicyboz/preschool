<?php

require_once __DIR__.'/../SchoolSetup.php';

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
});

it('stores a student document privately and audits sensitive downloads', function () {
    $file = UploadedFile::fake()->create('passport.pdf', 120, 'application/pdf');

    $doc = $this->actingAsUser($this->admin)->post('/api/v1/documents', [
        'owner_type' => 'STUDENT', 'owner_id' => $this->s->childA->id, 'category' => 'passport', 'file' => $file,
    ], ['Accept' => 'application/json'])->assertCreated()->json('data');

    expect($doc['is_sensitive'])->toBeTrue()->and($doc)->not->toHaveKey('storage_key')->and($doc['checksum_sha_256'])->toHaveLength(64);
    Storage::disk('local')->assertExists(DB::table('documents')->where('id', $doc['id'])->value('storage_key'));

    $this->actingAsUser($this->admin)->get("/api/v1/documents/{$doc['id']}/download")->assertOk();
    $this->assertDatabaseHas('audit_logs', ['action' => 'VIEW_SENSITIVE', 'entity_type' => 'Document', 'entity_id' => $doc['id']]);
    $this->actingAsUser($this->admin)->getJson("/api/v1/documents?owner_type=STUDENT&owner_id={$this->s->childA->id}")->assertJsonCount(1, 'data');
});

it('rejects files that are not documents or images', function () {
    $this->actingAsUser($this->admin)->post('/api/v1/documents', [
        'owner_type' => 'STUDENT', 'owner_id' => $this->s->childA->id, 'category' => 'other',
        'file' => UploadedFile::fake()->create('script.sh', 1, 'application/x-sh'),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('file');
});

it('hides other classes\' documents from a teacher', function () {
    $doc = $this->actingAsUser($this->admin)->post('/api/v1/documents', [
        'owner_type' => 'STUDENT', 'owner_id' => $this->s->childB->id, 'category' => 'photo',
        'file' => UploadedFile::fake()->image('photo.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data');

    $this->actingAsUser($this->s->teacherUser)->get("/api/v1/documents/{$doc['id']}/download", ['Accept' => 'application/json'])->assertNotFound();
});
