<?php

namespace App\Modules\Admissions\Services;

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Support\Phone\PhoneNumber;
use Illuminate\Validation\Rule;

/**
 * The fields of the school's registration form, shared by the public form
 * and the staff Admissions form so both keep the same answers in the same
 * place: the child in columns, the rest in form_data.
 */
class RegistrationAnswers
{
    /**
     * Rules for the answers. Only the child's name, birth date, gender and
     * class are needed, on the public form and the staff form alike: the
     * application cannot be created, placed or checked for duplicates without
     * them. Everything else is optional, but must be valid when given.
     * $strict and $existing are kept for callers and no longer change anything.
     */
    public static function rules(string $tenant, bool $public, bool $strict = true, ?AdmissionApplication $existing = null): array
    {
        $person = fn (string $who) => [
            "$who" => ['nullable', 'array'],
            "$who.name" => ['nullable', 'string', 'max:150'],
            "$who.nationality" => ['nullable', 'string', 'size:2'],
            "$who.occupation" => ['nullable', 'string', 'max:100'],
            "$who.phone" => ['nullable', 'string', 'max:30'],
            "$who.email" => ['nullable', 'email', 'max:255'],
        ];

        return [
            'child' => ['required', 'array'],
            'child.full_name_en' => ['required', 'string', 'max:200'],
            'child.full_name_ar' => ['nullable', 'string', 'max:200'],
            'child.date_of_birth' => ['required', 'date', 'before:today', 'after:'.now()->subYears(8)->toDateString()],
            'child.gender' => ['required', Rule::in(['MALE', 'FEMALE'])],
            'child.nationality' => ['nullable', 'string', 'size:2'],
            'child.religion' => ['nullable', 'string', 'max:40'],
            'child.mother_tongue' => ['nullable', 'string', 'max:60'],
            'child.other_languages' => ['nullable', 'string', 'max:150'],
            'child.emirates_id' => ['nullable', 'regex:/^784-?\d{4}-?\d{7}-?\d$/'],
            'child.passport_no' => ['nullable', 'string', 'min:5', 'max:30', 'regex:/^[A-Za-z0-9 ]+$/'],
            'child.position' => ['nullable', Rule::in(['ONLY', 'OLDEST', 'MIDDLE', 'YOUNGEST', 'OTHER'])],
            'child.position_other' => ['nullable', 'string', 'max:100'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'program_id' => ['required', 'uuid', Rule::exists('programs', 'id')->where('tenant_id', $tenant)->where('is_active', true)],
            'preferred_start_date' => ['nullable', 'date', ...($public ? ['after_or_equal:today'] : [])],
            ...$person('father'),
            ...$person('mother'),
            'home_address' => ['nullable', 'string', 'max:300'],
            'home_phone' => ['nullable', 'string', 'max:30'],
            'emergency' => ['nullable', 'array', 'max:2'],
            'emergency.*.name' => ['nullable', 'string', 'max:150'],
            'emergency.*.phone' => ['nullable', 'string', 'max:30'],
            'emergency.*.relation' => ['nullable', 'string', 'max:60'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'health' => ['nullable', Rule::in(['FIT', 'CONDITION'])],
            'health_details' => ['nullable', 'string', 'max:2000'],
            'days_needed' => ['nullable', 'array', 'max:7'],
            'days_needed.*' => ['integer', 'between:1,7', 'distinct'],
            ...($public ? [] : ['acknowledgement_name' => ['nullable', 'string', 'max:150']]),
        ];
    }

    /**
     * Columns and form_data for the answers. With an existing application,
     * an empty Emirates ID, passport or photo keeps what is already saved.
     */
    public static function attributes(array $data, ?string $photo, ?AdmissionApplication $existing = null): array
    {
        [$first, $last] = self::split($data['child']['full_name_en']);
        [$firstAr, $lastAr] = self::split($data['child']['full_name_ar'] ?? '');
        $eid = preg_replace('/\D+/', '', (string) ($data['child']['emirates_id'] ?? ''));
        $passport = strtoupper(preg_replace('/\s+/', '', (string) ($data['child']['passport_no'] ?? '')));
        $old = $existing?->form_data ?? [];
        $parent = fn (string $who) => empty($data[$who]['name']) ? null : array_filter([
            'name' => $data[$who]['name'],
            'nationality' => self::country($data[$who]['nationality'] ?? null),
            'occupation' => $data[$who]['occupation'] ?? null,
            'phone' => PhoneNumber::normalize($data[$who]['phone'] ?? null) ?? ($data[$who]['phone'] ?? null),
            'email' => $data[$who]['email'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
        $days = array_values(array_unique(array_map('intval', $data['days_needed'] ?? [])));
        sort($days);

        $attributes = [
            'program_id' => $data['program_id'],
            'child_first_name_en' => $first,
            'child_last_name_en' => $last,
            'child_first_name_ar' => $firstAr ?: null,
            'child_last_name_ar' => $lastAr,
            'date_of_birth' => $data['child']['date_of_birth'],
            'gender' => $data['child']['gender'],
            'nationality' => self::country($data['child']['nationality'] ?? null),
            'preferred_start_date' => $data['preferred_start_date'] ?? null,
            'form_data' => array_filter([
                'child' => array_filter([
                    'full_name_en' => $data['child']['full_name_en'],
                    'full_name_ar' => $data['child']['full_name_ar'] ?? null,
                    'nationality_other' => (($data['child']['nationality'] ?? null) === 'OT') ? true : null,
                    'religion' => $data['child']['religion'] ?? null,
                    'mother_tongue' => $data['child']['mother_tongue'] ?? null,
                    'other_languages' => $data['child']['other_languages'] ?? null,
                    'position_in_family' => $data['child']['position'] ?? null,
                    'position_other' => $data['child']['position_other'] ?? null,
                    'passport_last_4' => $passport !== '' ? substr($passport, -4) : ($old['child']['passport_last_4'] ?? null),
                    'photo_path' => $photo ?? ($old['child']['photo_path'] ?? null),
                ], fn ($v) => $v !== null && $v !== ''),
                'father' => $parent('father'),
                'mother' => $parent('mother'),
                'home_address' => $data['home_address'] ?? null,
                'home_phone' => isset($data['home_phone']) && $data['home_phone'] !== '' ? (PhoneNumber::normalize($data['home_phone']) ?? $data['home_phone']) : null,
                'emergency_contacts' => collect($data['emergency'] ?? [])->filter(fn ($c) => ! empty($c['name']) || ! empty($c['phone']))->map(fn ($c) => [
                    'name' => $c['name'] ?? null, 'relation' => $c['relation'] ?? null, 'phone' => PhoneNumber::normalize($c['phone'] ?? null) ?? ($c['phone'] ?? null),
                ])->values()->all(),
                'health' => array_filter(['allergies' => $data['allergies'] ?? null, 'declaration' => $data['health'] ?? null, 'details' => $data['health_details'] ?? null]) ?: null,
                'days_needed' => $days ?: null,
                'acknowledgement' => ! empty($data['acknowledgement_name']) ? ['name' => $data['acknowledgement_name']] : ($old['acknowledgement'] ?? null),
                'confirmation' => $old['confirmation'] ?? null,
            ], fn ($v) => $v !== null && $v !== []),
        ];
        if ($eid !== '') {
            $attributes['emirates_id_encrypted'] = $eid;
            $attributes['emirates_id_last_4'] = substr($eid, -4);
        }
        if ($passport !== '') {
            $attributes['passport_encrypted'] = $passport;
        }

        return $attributes;
    }

    /** @return array{0: string, 1: ?string} first name and the rest */
    public static function split(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2);

        return [$parts[0] ?? '', isset($parts[1]) && $parts[1] !== '' ? $parts[1] : null];
    }

    public static function country(?string $code): ?string
    {
        return $code && $code !== 'OT' ? strtoupper($code) : null;
    }
}
