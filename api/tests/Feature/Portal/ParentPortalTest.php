<?php

require_once __DIR__.'/../SchoolSetup.php';
require_once __DIR__.'/PortalTestHelpers.php';

use App\Modules\Auth\Notifications\AuthLinkNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
});

it('gives a guardian a portal login once and emails an invite', function () {
    Notification::fake();
    $this->actingAsUser($this->admin)->postJson("/api/v1/guardians/{$this->s->mother->id}/portal-access")
        ->assertCreated()->assertJsonPath('data.invited', true);
    $this->assertDatabaseHas('guardians', ['id' => $this->s->mother->id, 'user_id' => DB::table('users')->where('email', 'amna@example.com')->value('id')]);
    Notification::assertCount(1);
    Notification::assertSentTimes(AuthLinkNotification::class, 1);

    $this->actingAsUser($this->admin)->postJson("/api/v1/guardians/{$this->s->mother->id}/portal-access")->assertStatus(422);
});

it('shows parents their own children only', function () {
    $parent = giveMotherPortalAccess($this, $this->s, $this->admin);
    $as = fn () => $this->actingAsUser($parent);

    expect(collect($as()->getJson('/api/v1/parent/children')->assertOk()->json('data'))->pluck('first_name_en')->all())
        ->toEqualCanonicalizing(['Maitha', 'Hessa']);
    $as()->getJson("/api/v1/parent/children/{$this->s->childA->id}")->assertOk()->assertJsonPath('data.first_name_en', 'Maitha');
    $as()->getJson("/api/v1/parent/children/{$this->s->childA->id}/attendance")->assertOk();

    $other = otherFamily($this, $this->s);
    $as()->getJson("/api/v1/parent/children/{$other->childA->id}")->assertNotFound();
    $as()->getJson('/api/v1/students')->assertForbidden();
});

it('shows only published daily logs and shared observations', function () {
    $parent = giveMotherPortalAccess($this, $this->s, $this->admin);
    $t = ['tenant_id' => $this->tenant->id, 'student_id' => $this->s->childA->id, 'photo_document_ids' => '[]', 'author_id' => $this->s->teacherUser->id];
    DB::table('daily_logs')->insert([['id' => (string) str()->uuid(), 'log_date' => now('Asia/Dubai')->toDateString(), 'teacher_note' => 'Painted a sun', 'published_at' => now()] + $t,
        ['id' => (string) str()->uuid(), 'log_date' => now('Asia/Dubai')->subDay()->toDateString(), 'teacher_note' => 'Draft', 'published_at' => null] + $t]);

    $logs = $this->actingAsUser($parent)->getJson("/api/v1/parent/children/{$this->s->childA->id}/daily-logs")->assertOk()->json('data');
    expect($logs)->toHaveCount(1)->and($logs[0]['teacher_note'])->toBe('Painted a sun');
});

it('starts an online checkout for open family invoices and completes it from the webhook', function () {
    $parent = giveMotherPortalAccess($this, $this->s, $this->admin);
    $open = issuedInvoice($this, $this->s, '1500.00');
    issuedInvoice($this, $this->s, '900.00', 'DRAFT');
    $as = fn () => $this->actingAsUser($parent);

    expect($as()->getJson('/api/v1/parent/invoices')->assertOk()->json('data'))->toHaveCount(1);

    $checkout = $as()->postJson('/api/v1/parent/checkout', ['invoice_ids' => [$open]])->assertCreated()->json('data');
    expect($checkout['amount'])->toBe('1500.00')->and($checkout['checkout_url'])->toStartWith('https://checkout.test.invalid/pay/');

    $ref = DB::table('payments')->where('id', $checkout['payment_id'])->value('gateway_order_ref');
    $body = json_encode(['id' => 'evt_portal', 'type' => 'payment.succeeded', 'order_ref' => $ref, 'payment_id' => 'gw_9']);
    $this->call('POST', '/api/v1/webhooks/payments/test', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, 'test-webhook-secret'), 'HTTP_ACCEPT' => 'application/json'], $body)->assertOk();

    $this->assertDatabaseHas('invoices', ['id' => $open, 'status' => 'PAID', 'balance_due' => '0.00']);

    // Another family's invoice cannot be paid from this login.
    $other = otherFamily($this, $this->s);
    $theirs = issuedInvoice($this, $other);
    $as()->postJson('/api/v1/parent/checkout', ['invoice_ids' => [$theirs]])->assertStatus(422);
});

it('refuses checkout when no payment gateway is set up', function () {
    config(['preschool.payments.default' => 'n-genius']);
    $parent = giveMotherPortalAccess($this, $this->s, $this->admin);
    $open = issuedInvoice($this, $this->s);

    $this->actingAsUser($parent)->postJson('/api/v1/parent/checkout', ['invoice_ids' => [$open]])->assertStatus(503);
});
