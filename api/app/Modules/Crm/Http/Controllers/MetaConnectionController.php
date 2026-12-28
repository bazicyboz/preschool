<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Models\MetaLeadConnection;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Staff side of Instagram and Facebook lead ads: the page, its keys, and whether leads are arriving. */
class MetaConnectionController
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => MetaLeadConnection::query()->with('school:id,name_en,name_ar')->orderBy('created_at')->get()
            ->map(fn (MetaLeadConnection $c) => $this->present($c))->values(), 'webhook_url' => url('/api/v1/webhooks/meta-leads')]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $connection = MetaLeadConnection::query()->create($data + ['verify_token' => Str::random(32), 'is_active' => true]);

        return response()->json(['data' => $this->present($connection->load('school:id,name_en,name_ar'))], 201);
    }

    public function update(Request $request, MetaLeadConnection $connection): JsonResponse
    {
        $connection->fill($this->validated($request, $connection))->save();

        return response()->json(['data' => $this->present($connection->load('school:id,name_en,name_ar'))]);
    }

    public function destroy(MetaLeadConnection $connection): JsonResponse
    {
        $connection->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?MetaLeadConnection $c): array
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'page_id' => [$c ? 'sometimes' : 'required', 'regex:/^\d{5,30}$/', Rule::unique('meta_lead_connections', 'page_id')->ignore($c?->id)],
            'page_name' => ['nullable', 'string', 'max:150'],
            'school_id' => ['nullable', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'app_secret' => [$c ? 'sometimes' : 'required', 'string', 'min:16', 'max:100'],
            'page_access_token' => [$c ? 'sometimes' : 'required', 'string', 'min:20', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        foreach (['app_secret', 'page_access_token'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key.'_encrypted'] = $data[$key];
                unset($data[$key]);
            }
        }

        return $data;
    }

    /** Keys are never sent back; only whether they are set. */
    private function present(MetaLeadConnection $c): array
    {
        return $c->only(['id', 'page_id', 'page_name', 'school_id', 'verify_token', 'is_active', 'last_lead_at', 'last_error', 'leads_received', 'created_at'])
            + ['school' => $c->school?->only(['id', 'name_en', 'name_ar']), 'has_app_secret' => (bool) $c->app_secret_encrypted, 'has_page_token' => (bool) $c->page_access_token_encrypted];
    }
}
