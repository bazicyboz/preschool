<?php

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Academics\Models\Program;
use App\Modules\Admissions\Models\RegistrationForm;
use App\Modules\Admissions\Services\AdmissionService;
use App\Modules\Tenancy\Http\Controllers\OrganisationController;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Phone\PhoneNumber;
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
            [$first, $last] = $this->split($data['child']['full_name_en']);
            [$firstAr, $lastAr] = $this->split($data['child']['full_name_ar'] ?? '');
            $eid = preg_replace('/\D+/', '', $data['child']['emirates_id']);
            $passport = strtoupper(preg_replace('/\s+/', '', $data['child']['passport_no']));
            $photo = $request->file('photo')?->store('registration-photos', 'local');
            $parent = fn (string $who) => empty($data[$who]['name']) ? null : array_filter([
                'name' => $data[$who]['name'],
                'nationality' => $this->country($data[$who]['nationality'] ?? null),
                'occupation' => $data[$who]['occupation'] ?? null,
                'phone' => PhoneNumber::normalize($data[$who]['phone'] ?? null) ?? ($data[$who]['phone'] ?? null),
                'email' => $data[$who]['email'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            $application = $this->admissions->create([
                'school_id' => $form->school_id,
                'academic_year_id' => $form->academic_year_id,
                'program_id' => $data['program_id'],
                'child_first_name_en' => $first,
                'child_last_name_en' => $last,
                'child_first_name_ar' => $firstAr,
                'child_last_name_ar' => $lastAr,
                'date_of_birth' => $data['child']['date_of_birth'],
                'gender' => $data['child']['gender'],
                'nationality' => $this->country($data['child']['nationality']),
                'preferred_start_date' => $data['preferred_start_date'],
                'status' => 'SUBMITTED',
                'source' => 'ONLINE_FORM',
                'channel' => $data['channel'] ?? null,
                'registration_form_id' => $form->id,
                'emirates_id_encrypted' => $eid,
                'emirates_id_last_4' => substr($eid, -4),
                'passport_encrypted' => $passport,
                'form_data' => [
                    'child' => array_filter([
                        'full_name_en' => $data['child']['full_name_en'],
                        'full_name_ar' => $data['child']['full_name_ar'] ?? null,
                        'nationality_other' => ($data['child']['nationality'] === 'OT') ? true : null,
                        'religion' => $data['child']['religion'],
                        'mother_tongue' => $data['child']['mother_tongue'],
                        'other_languages' => $data['child']['other_languages'] ?? null,
                        'position_in_family' => $data['child']['position'],
                        'position_other' => $data['child']['position_other'] ?? null,
                        'passport_last_4' => substr($passport, -4),
                        'photo_path' => $photo,
                    ], fn ($v) => $v !== null && $v !== ''),
                    'father' => $parent('father'),
                    'mother' => $parent('mother'),
                    'home_address' => $data['home_address'] ?? null,
                    'emergency_contacts' => collect($data['emergency'])->filter(fn ($c) => ! empty($c['name']))->map(fn ($c) => [
                        'name' => $c['name'], 'relation' => $c['relation'], 'phone' => PhoneNumber::normalize($c['phone']) ?? $c['phone'],
                    ])->values()->all(),
                    'health' => array_filter(['allergies' => $data['allergies'] ?? null, 'declaration' => $data['health'], 'details' => $data['health_details'] ?? null]),
                    'confirmation' => ['name' => $data['signed_name'], 'at' => now()->toIso8601String(), 'version' => self::CONSENT_VERSION, 'ip' => $request->ip(), 'locale' => $data['locale'] ?? 'en'],
                ],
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
        $person = fn (string $who, string $other) => [
            "$who" => ['nullable', 'array'],
            "$who.name" => ['nullable', "required_without:$other.name", 'string', 'max:150'],
            "$who.nationality" => ['nullable', 'string', 'size:2'],
            "$who.occupation" => ['nullable', 'string', 'max:100'],
            "$who.phone" => ['nullable', "required_with:$who.name", 'string', 'max:30'],
            "$who.email" => ['nullable', 'email', 'max:255'],
        ];

        return [
            'child' => ['required', 'array'],
            'child.full_name_en' => ['required', 'string', 'max:200'],
            'child.full_name_ar' => ['nullable', 'string', 'max:200'],
            'child.date_of_birth' => ['required', 'date', 'before:today', 'after:'.now()->subYears(8)->toDateString()],
            'child.gender' => ['required', Rule::in(['MALE', 'FEMALE'])],
            'child.nationality' => ['required', 'string', 'size:2'],
            'child.religion' => ['required', 'string', 'max:40'],
            'child.mother_tongue' => ['required', 'string', 'max:60'],
            'child.other_languages' => ['nullable', 'string', 'max:150'],
            'child.emirates_id' => ['required', 'regex:/^784-?\d{4}-?\d{7}-?\d$/'],
            'child.passport_no' => ['required', 'string', 'min:5', 'max:30', 'regex:/^[A-Za-z0-9 ]+$/'],
            'child.position' => ['required', Rule::in(['ONLY', 'OLDEST', 'MIDDLE', 'YOUNGEST', 'OTHER'])],
            'child.position_other' => ['nullable', 'string', 'max:100'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'program_id' => ['required', 'uuid', Rule::exists('programs', 'id')->where('tenant_id', $tenant)->where('is_active', true)],
            'preferred_start_date' => ['required', 'date', 'after_or_equal:today'],
            ...$person('father', 'mother'),
            ...$person('mother', 'father'),
            'home_address' => ['nullable', 'string', 'max:300'],
            'emergency' => ['required', 'array', 'min:1', 'max:2'],
            'emergency.0.name' => ['required', 'string', 'max:150'],
            'emergency.0.phone' => ['required', 'string', 'max:30'],
            'emergency.0.relation' => ['required', 'string', 'max:60'],
            'emergency.1.name' => ['nullable', 'string', 'max:150'],
            'emergency.1.phone' => ['nullable', 'required_with:emergency.1.name', 'string', 'max:30'],
            'emergency.1.relation' => ['nullable', 'required_with:emergency.1.name', 'string', 'max:60'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'health' => ['required', Rule::in(['FIT', 'CONDITION'])],
            'health_details' => ['nullable', 'required_if:health,CONDITION', 'string', 'max:2000'],
            'confirm' => ['accepted'],
            'signed_name' => ['required', 'string', 'max:150'],
            'consent_version' => ['required', Rule::in([self::CONSENT_VERSION])],
            'locale' => ['nullable', Rule::in(['en', 'ar'])],
            'channel' => ['nullable', Rule::in(self::CHANNELS)],
            'website' => ['prohibited'], // honeypot: real people never see this field
        ];
    }

    /** @return array{0: string, 1: ?string} first name and the rest */
    private function split(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2);

        return [$parts[0] ?? '', isset($parts[1]) && $parts[1] !== '' ? $parts[1] : null];
    }

    private function country(?string $code): ?string
    {
        return $code && $code !== 'OT' ? strtoupper($code) : null;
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
