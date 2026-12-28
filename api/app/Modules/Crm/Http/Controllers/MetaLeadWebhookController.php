<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadSource;
use App\Modules\Crm\Models\MetaLeadConnection;
use App\Modules\Crm\Services\LeadService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Meta lead ads webhook (Instagram and Facebook). Meta checks the URL with a
 * GET carrying our verify token, then POSTs a signed note for each new lead;
 * we fetch the lead's answers from the Graph API with the page's token and
 * add it to the CRM, tagged Instagram or Facebook.
 */
class MetaLeadWebhookController
{
    public const GRAPH = 'https://graph.facebook.com/v21.0';

    public function __construct(private LeadService $leads) {}

    public function verify(Request $request): Response
    {
        $token = (string) $request->query('hub_verify_token', '');
        $known = $token !== '' && TenantContext::current()->withoutTenancy(fn () => MetaLeadConnection::query()->where('verify_token', $token)->where('is_active', true)->exists());
        abort_unless($request->query('hub_mode') === 'subscribe' && $known, 403);

        return response((string) $request->query('hub_challenge', ''), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request): JsonResponse
    {
        $raw = $request->getContent();
        $payload = json_decode($raw, true);
        if (! is_array($payload) || ($payload['object'] ?? null) !== 'page') {
            return response()->json(['ok' => true]);
        }

        foreach ($payload['entry'] ?? [] as $entry) {
            $connection = TenantContext::current()->withoutTenancy(fn () => MetaLeadConnection::query()->where('page_id', (string) ($entry['id'] ?? ''))->where('is_active', true)->first());
            if (! $connection || ! $this->signed($raw, (string) $request->header('X-Hub-Signature-256'), (string) $connection->app_secret_encrypted)) {
                continue;
            }
            foreach ($entry['changes'] ?? [] as $change) {
                $leadgenId = (string) ($change['value']['leadgen_id'] ?? '');
                if (($change['field'] ?? null) === 'leadgen' && preg_match('/^\d{5,30}$/', $leadgenId)) {
                    $this->import($connection, $leadgenId);
                }
            }
        }

        return response()->json(['ok' => true]);
    }

    private function signed(string $raw, string $header, string $secret): bool
    {
        return $secret !== '' && str_starts_with($header, 'sha256=') && hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $header);
    }

    private function import(MetaLeadConnection $connection, string $leadgenId): void
    {
        TenantContext::current()->run($connection->tenant_id, function () use ($connection, $leadgenId) {
            if (Lead::query()->where('utm->leadgen_id', $leadgenId)->exists()) {
                return;
            }
            try {
                $response = Http::timeout(10)->get(self::GRAPH.'/'.$leadgenId, [
                    'fields' => 'created_time,field_data,platform,form_id,ad_name,campaign_name',
                    'access_token' => $connection->page_access_token_encrypted,
                ]);
                if (! $response->successful()) {
                    $connection->forceFill(['last_error' => 'Meta answered '.$response->status().': '.mb_substr((string) $response->json('error.message', ''), 0, 400)])->save();

                    return;
                }
                $this->create($connection, $leadgenId, $response->json());
            } catch (Throwable $e) {
                Log::warning('Meta lead import failed', ['leadgen_id' => $leadgenId, 'error' => $e->getMessage()]);
                $connection->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 400)])->save();
            }
        });
    }

    /** @param array<string, mixed> $lead the Graph API lead */
    public function create(MetaLeadConnection $connection, string $leadgenId, array $lead): Lead
    {
        $answers = collect($lead['field_data'] ?? [])->mapWithKeys(fn ($f) => [strtolower((string) ($f['name'] ?? '')) => implode(', ', (array) ($f['values'] ?? []))])->filter(fn ($v, $k) => $k !== '' && $v !== '');
        $full = $answers->get('full_name') ?? trim($answers->get('first_name', '').' '.$answers->get('last_name', ''));
        $parts = preg_split('/\s+/u', trim((string) $full), 2);
        $instagram = ($lead['platform'] ?? '') === 'ig';
        $source = LeadSource::query()->firstOrCreate(
            ['key' => $instagram ? 'instagram' : 'facebook'],
            ['name_en' => $instagram ? 'Instagram' : 'Facebook', 'name_ar' => $instagram ? 'إنستغرام' : 'فيسبوك', 'is_active' => true],
        );
        $known = ['full_name', 'first_name', 'last_name', 'email', 'phone_number', 'phone'];
        $notes = $answers->except($known)->map(fn ($v, $k) => ucfirst(str_replace('_', ' ', $k)).': '.$v)->implode("\n");
        $phone = $answers->get('phone_number') ?? $answers->get('phone');
        $email = $answers->get('email');

        $created = $this->leads->create([
            'school_id' => $connection->school_id,
            'source_id' => $source->id,
            'parent_first_name' => ($parts[0] ?? '') !== '' ? $parts[0] : 'Lead ad',
            'parent_last_name' => $parts[1] ?? null,
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            'phone' => $phone,
            'preferred_locale' => 'en',
            'campaign' => $lead['campaign_name'] ?? null,
            'utm' => array_filter(['utm_source' => $instagram ? 'instagram' : 'facebook', 'utm_medium' => 'lead_ad', 'leadgen_id' => $leadgenId, 'form_id' => $lead['form_id'] ?? null, 'ad_name' => $lead['ad_name'] ?? null]),
            'duplicate_of_id' => $this->leads->duplicatesOf($phone, $email)->first()?->id,
            'notes' => $notes !== '' ? $notes : null,
        ]);
        $connection->forceFill(['last_lead_at' => now(), 'last_error' => null, 'leads_received' => $connection->leads_received + 1])->save();

        return $created;
    }
}
