<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The nursery group's own profile: names, licence and VAT numbers, contacts and logo. */
class OrganisationController
{
    private const FIELDS = ['id', 'name', 'name_ar', 'slug', 'legal_name', 'trn', 'trade_licence_no', 'phone', 'email', 'website', 'address', 'default_locale', 'default_currency', 'timezone', 'country', 'logo_path'];

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->present($this->tenant())]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'trn' => ['nullable', 'regex:/^\d{15}$/'],
            'trade_licence_no' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:300'],
            'default_locale' => ['sometimes', Rule::in(['en', 'ar'])],
            'default_currency' => ['sometimes', 'string', 'size:3'],
            'timezone' => ['sometimes', 'timezone'],
        ]);
        $tenant = $this->tenant();
        $tenant->fill($data)->save();

        return response()->json(['data' => $this->present($tenant)]);
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate(['logo' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:1024']]);
        $tenant = $this->tenant();
        $old = $tenant->logo_path;
        $tenant->forceFill(['logo_path' => $request->file('logo')->store('logos', 'local')])->save();
        if ($old && $old !== $tenant->logo_path) {
            Storage::disk('local')->delete($old);
        }

        return response()->json(['data' => $this->present($tenant)]);
    }

    public function logo(): StreamedResponse
    {
        return $this->stream($this->tenant()->logo_path);
    }

    /** Used by public pages (the registration form) to show the nursery's logo. */
    public static function stream(?string $path): StreamedResponse
    {
        abort_unless($path && str_starts_with($path, 'logos/') && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'public, max-age=3600']);
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->findOrFail(TenantContext::current()->id());
    }

    private function present(Tenant $tenant): array
    {
        return $tenant->only(self::FIELDS) + ['has_logo' => (bool) $tenant->logo_path];
    }
}
