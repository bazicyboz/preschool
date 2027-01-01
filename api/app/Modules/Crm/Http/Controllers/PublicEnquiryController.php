<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Academics\Models\Program;
use App\Modules\Crm\Models\EnquiryForm;
use App\Modules\Crm\Models\LeadSource;
use App\Modules\Crm\Services\LeadService;
use App\Modules\Iam\Models\Consent;
use App\Modules\Tenancy\Http\Controllers\OrganisationController;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * POST /public/enquiries/{formKey}: the website enquiry form. No sign-in;
 * protected by the form's allowed origins, a honeypot field and rate limits.
 * Consent is recorded with the exact wording version the parent saw.
 */
class PublicEnquiryController
{
    public function __construct(private LeadService $leads) {}

    /** Where a link's enquiries say they came from, and the lead source they are filed under. */
    public const SOURCES = ['instagram' => ['Instagram', 'إنستغرام'], 'facebook' => ['Facebook', 'فيسبوك'], 'whatsapp' => ['WhatsApp', 'واتساب'], 'tiktok' => ['TikTok', 'تيك توك'], 'qr' => ['QR code', 'رمز QR'], 'website' => ['Website', 'الموقع الإلكتروني']];

    public function show(string $formKey): JsonResponse
    {
        $form = $this->form($formKey);
        $tenant = Tenant::query()->find($form->tenant_id);
        $school = TenantContext::current()->withoutTenancy(fn () => School::query()->where('tenant_id', $form->tenant_id)->when($form->school_id, fn ($q) => $q->whereKey($form->school_id))->orderBy('created_at')->first(['id', 'name_en', 'name_ar']));

        return response()->json(['data' => [
            'name' => $form->name,
            'organisation' => $tenant ? ['name' => $tenant->name, 'name_ar' => $tenant->name_ar ?? null] : null,
            'school' => $school?->only(['name_en', 'name_ar']),
            'has_logo' => (bool) $tenant?->logo_path,
            'fields' => $form->fields,
            'consent_text' => $form->consent_text,
            'consent_version' => $form->consent_version,
            'programs' => TenantContext::current()->run($form->tenant_id, fn () => Program::query()
                ->where('is_active', true)->orderBy('sequence')->get(['id', 'code', 'name_en', 'name_ar', 'min_age_months', 'max_age_months'])),
        ]]);
    }

    public function store(Request $request, string $formKey): JsonResponse
    {
        $form = $this->form($formKey);

        $origin = $request->headers->get('Origin');
        $host = $origin !== null ? parse_url($origin, PHP_URL_HOST) : null;
        $own = in_array($host, array_filter([$request->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST), parse_url((string) config('app.frontend_url'), PHP_URL_HOST)]), true);
        if ($origin !== null && ! $own && ! in_array(rtrim($origin, '/'), array_map(fn ($o) => rtrim($o, '/'), $form->allowed_origins ?? []), true)) {
            return response()->json(['message' => __('messages.origin_not_allowed')], 403);
        }

        $data = $request->validate([
            'parent_first_name' => ['required', 'string', 'max:100'],
            'parent_last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:30'],
            'preferred_locale' => ['nullable', Rule::in(['en', 'ar'])],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'area' => ['nullable', 'string', 'max:100'],
            'expected_start_date' => ['nullable', 'date'],
            'message' => ['nullable', 'string', 'max:2000'],
            'children' => ['array', 'max:5'],
            'children.*.first_name' => ['required', 'string', 'max:100'],
            'children.*.last_name' => ['nullable', 'string', 'max:100'],
            'children.*.date_of_birth' => ['nullable', 'date', 'before:today'],
            'children.*.gender' => ['nullable', Rule::in(['MALE', 'FEMALE'])],
            'children.*.program_code' => ['nullable', 'string', 'max:20'],
            'consent' => ['accepted'],
            'consent_version' => ['required', Rule::in([$form->consent_version])],
            'marketing_opt_in' => ['sometimes', 'boolean'],
            'source' => ['nullable', Rule::in(array_keys(self::SOURCES))],
            'interests' => ['nullable', 'array', 'max:6'],
            'interests.*' => ['string', 'max:40'],
            'start' => ['nullable', Rule::in(['ASAP', 'NEXT_TERM', 'NEXT_YEAR'])],
            'utm' => ['nullable', 'array'],
            'utm.*' => ['nullable', 'string', 'max:200'],
            'website' => ['prohibited'], // honeypot: real people never see this field
        ]);

        $lead = TenantContext::current()->run($form->tenant_id, fn () => DB::transaction(function () use ($form, $data, $request) {
            $programs = Program::query()->pluck('id', 'code');
            $children = collect($data['children'] ?? [])->map(fn ($c) => [
                'first_name' => $c['first_name'],
                'last_name' => $c['last_name'] ?? null,
                'date_of_birth' => $c['date_of_birth'] ?? null,
                'gender' => $c['gender'] ?? null,
                'program_id' => isset($c['program_code']) ? ($programs[$c['program_code']] ?? null) : null,
            ])->all();

            $duplicate = $this->leads->duplicatesOf($data['phone'] ?? null, $data['email'] ?? null)->first();
            $sourceId = $form->default_source_id;
            $utm = $data['utm'] ?? null;
            if ($key = $data['source'] ?? null) {
                [$en, $ar] = self::SOURCES[$key];
                $sourceId = LeadSource::query()->firstOrCreate(['key' => $key], ['name_en' => $en, 'name_ar' => $ar, 'is_active' => true])->id;
                $utm = ($utm ?? []) + ['utm_source' => $key, 'utm_medium' => 'link'];
            }
            $extra = array_filter([
                ! empty($data['interests']) ? 'Interested in: '.implode(', ', $data['interests']) : null,
                isset($data['start']) ? 'Start: '.['ASAP' => 'as soon as possible', 'NEXT_TERM' => 'next term', 'NEXT_YEAR' => 'next school year'][$data['start']] : null,
                $data['message'] ?? null,
            ]);
            $notes = $extra ? implode("\n", $extra) : null;

            $lead = $this->leads->create([
                'school_id' => $form->school_id,
                'enquiry_form_id' => $form->id,
                'source_id' => $sourceId,
                'parent_first_name' => $data['parent_first_name'],
                'parent_last_name' => $data['parent_last_name'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'preferred_locale' => $data['preferred_locale'] ?? app()->getLocale(),
                'whatsapp_opt_in' => (bool) ($data['whatsapp_opt_in'] ?? false),
                'area' => $data['area'] ?? null,
                'expected_start_date' => $data['expected_start_date'] ?? null,
                'utm' => $utm,
                'campaign' => $utm['utm_campaign'] ?? null,
                'duplicate_of_id' => $duplicate?->id,
                'notes' => $notes,
            ], $children);

            $consent = ['lead_id' => $lead->id, 'text_version' => $form->consent_version, 'source' => 'web_form', 'ip_address' => $request->ip(), 'granted_at' => now()];
            Consent::query()->create($consent + ['type' => 'DATA_PROCESSING', 'granted' => true]);
            Consent::query()->create($consent + ['type' => 'MARKETING', 'granted' => (bool) ($data['marketing_opt_in'] ?? false)]);

            $this->leads->log($lead, 'NOTE', [
                'subject' => 'Enquiry received from '.$form->name.(isset($data['source']) ? ' ('.self::SOURCES[$data['source']][0].' link)' : ''),
                'body' => $notes,
                'direction' => 'INBOUND',
                'metadata' => array_filter(['possible_duplicate_of' => $duplicate?->lead_no]),
            ]);

            return $lead;
        }));

        return response()->json(['message' => __('messages.enquiry_received'), 'reference' => $lead->lead_no], 201);
    }

    /** GET /public/enquiries/{formKey}/logo */
    public function logo(string $formKey): StreamedResponse
    {
        $form = $this->form($formKey);

        return OrganisationController::stream(Tenant::query()->whereKey($form->tenant_id)->value('logo_path'));
    }

    private function form(string $formKey): EnquiryForm
    {
        return TenantContext::current()->withoutTenancy(
            fn () => EnquiryForm::query()->where('public_key', $formKey)->where('is_active', true)->firstOrFail()
        );
    }
}
