<?php

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Academics\Models\Program;
use App\Modules\Admissions\Models\RegistrationForm;
use App\Modules\Admissions\Services\AdmissionService;
use App\Modules\Admissions\Services\RegistrationAnswers;
use App\Modules\Tenancy\Http\Controllers\OrganisationController;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public registration form (no sign-in). Each submission becomes a
 * SUBMITTED admission application with source ONLINE_FORM; the answers that
 * have no column of their own are kept in form_data.
 */
class PublicRegistrationController
{
    public const CONSENT_VERSION = 'registration-v1';

    /** Where the parent found the link, from ?source= on the link. */
    public const CHANNELS = ['instagram', 'facebook', 'whatsapp', 'website', 'google', 'other'];

    public function __construct(private AdmissionService $admissions) {}

    public function show(string $formKey): JsonResponse
    {
        $form = $this->form($formKey);

        return TenantContext::current()->run($form->tenant_id, fn () => response()->json(['data' => [
            'school' => $form->school()->first(['id', 'name_en', 'name_ar']),
            'year' => $form->academicYear()->first(['id', 'name']),
            'intro_en' => $form->intro_en,
            'intro_ar' => $form->intro_ar,
            'has_logo' => (bool) Tenant::query()->whereKey($form->tenant_id)->value('logo_path'),
            'organisation' => Tenant::query()->whereKey($form->tenant_id)->first(['name', 'name_ar']),
            'consent_version' => self::CONSENT_VERSION,
            'programs' => Program::query()->where('is_active', true)->orderBy('sequence')
                ->get(['id', 'code', 'name_en', 'name_ar', 'min_age_months', 'max_age_months']),
        ]]));
    }

    public function store(Request $request, string $formKey): JsonResponse
    {
        $form = $this->form($formKey);

        return TenantContext::current()->run($form->tenant_id, function () use ($request, $form) {
            $data = $request->validate($this->rules($form->tenant_id));
            $photo = $request->file('photo')?->store('registration-photos', 'local');
            $answers = RegistrationAnswers::attributes($data, $photo);
            $answers['form_data']['confirmation'] = ['name' => $data['signed_name'] ?? null, 'at' => now()->toIso8601String(), 'version' => self::CONSENT_VERSION, 'ip' => $request->ip(), 'locale' => $data['locale'] ?? 'en'];

            $application = $this->admissions->create($answers + [
                'school_id' => $form->school_id,
                'academic_year_id' => $form->academic_year_id,
                'status' => 'SUBMITTED',
                'source' => 'ONLINE_FORM',
                'channel' => $data['channel'] ?? null,
                'registration_form_id' => $form->id,
            ]);

            return response()->json(['message' => __('messages.enquiry_received'), 'reference' => $application->application_no], 201);
        });
    }

    public function logo(string $formKey): StreamedResponse
    {
        $form = $this->form($formKey);

        return OrganisationController::stream(Tenant::query()->whereKey($form->tenant_id)->value('logo_path'));
    }

    private function rules(string $tenant): array
    {
        return RegistrationAnswers::rules($tenant, true) + [
            'confirm' => ['accepted'],
            'signed_name' => ['nullable', 'string', 'max:150'],
            'consent_version' => ['required', Rule::in([self::CONSENT_VERSION])],
            'locale' => ['nullable', Rule::in(['en', 'ar'])],
            'channel' => ['nullable', Rule::in(self::CHANNELS)],
            'website' => ['prohibited'], // honeypot: real people never see this field
        ];
    }

    private function form(string $formKey): RegistrationForm
    {
        return TenantContext::current()->withoutTenancy(
            fn () => RegistrationForm::query()->where('public_key', $formKey)->where('is_active', true)->firstOrFail()
        );
    }

    /** A new unguessable key for a form's public link. */
    public static function newKey(): string
    {
        return Str::lower(Str::random(20));
    }
}
