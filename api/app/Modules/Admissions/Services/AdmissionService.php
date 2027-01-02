<?php

namespace App\Modules\Admissions\Services;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadChild;
use App\Modules\Crm\Models\PipelineStage;
use App\Modules\Crm\Services\LeadService;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Family;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Support\Numbering\NumberSequence;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdmissionService
{
    /** Stages an application can be approved from, which adds the child to Students. */
    public const APPROVABLE = ['SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'WAITLISTED', 'OFFERED', 'ACCEPTED'];

    public function __construct(private NumberSequence $numbers, private LeadService $leads) {}

    public function create(array $data): AdmissionApplication
    {
        return DB::transaction(function () use ($data) {
            if (! empty($data['lead_child_id'])) {
                $child = LeadChild::query()->findOrFail($data['lead_child_id']);
                $data['lead_id'] = $child->lead_id;
                $data['child_first_name_en'] ??= $child->first_name;
                $data['child_last_name_en'] ??= $child->last_name;
                $data['date_of_birth'] ??= $child->date_of_birth?->toDateString();
                $data['gender'] ??= $child->gender;
                $data['program_id'] ??= $child->program_id;
            }

            foreach (['child_first_name_en', 'date_of_birth', 'gender', 'program_id'] as $field) {
                if (empty($data[$field])) {
                    throw ValidationException::withMessages([$field => ["The $field field is required."]]);
                }
            }

            $status = $data['status'] ?? 'DRAFT';
            $application = AdmissionApplication::query()->create($data + [
                'application_no' => $this->numbers->next('admission'),
                'status' => $status,
                'submitted_at' => $status === 'SUBMITTED' ? now() : null,
            ]);
            $this->history($application, null, $status, 'Application created');

            if ($application->lead_id && ($applied = PipelineStage::query()->where('key', 'applied')->first())) {
                $lead = Lead::query()->find($application->lead_id);
                if ($lead && $lead->status === 'OPEN') {
                    $this->leads->moveToStage($lead, $applied);
                }
            }

            return $application;
        });
    }

    public function transition(AdmissionApplication $application, string $to, array $extra = []): AdmissionApplication
    {
        if (! $application->canMoveTo($to)) {
            throw ValidationException::withMessages(['status' => [__('messages.invalid_transition', ['from' => $application->status, 'to' => $to])]]);
        }

        if ($to === 'REJECTED' && empty($extra['rejection_reason'])) {
            throw ValidationException::withMessages(['rejection_reason' => ['Give a reason for the rejection.']]);
        }

        return DB::transaction(function () use ($application, $to, $extra) {
            $from = $application->status;
            $updates = ['status' => $to];

            if ($to === 'SUBMITTED') {
                $updates['submitted_at'] = now();
            }
            if (in_array($to, AdmissionApplication::DECISIONS, true)) {
                $updates['decision_at'] = now();
                $updates['decision_by_id'] = TenantContext::current()->user()?->id;
            }
            if ($to === 'OFFERED') {
                $updates['offer_expires_at'] = $extra['offer_expires_at'] ?? now()->addDays(14);
            }
            if ($to === 'REJECTED') {
                $updates['rejection_reason'] = $extra['rejection_reason'];
            }

            $application->forceFill($updates)->save();
            $this->history($application, $from, $to, $extra['note'] ?? null);

            return $application;
        });
    }

    /**
     * Turns an accepted (or offered) application into a student: family,
     * guardian from the lead's parent, student record and an active
     * enrolment in the chosen class section. Marks the lead as converted.
     */
    public function enroll(AdmissionApplication $application, ClassSection $section, array $data): Student
    {
        if ($application->status === 'ENROLLED' || $application->student_id) {
            throw ValidationException::withMessages(['application' => [__('messages.already_enrolled')]]);
        }
        // Approving an application adds the child to Students straight away, from any open stage.
        if (! in_array($application->status, self::APPROVABLE, true)) {
            throw ValidationException::withMessages(['status' => [__('messages.invalid_transition', ['from' => $application->status, 'to' => 'ENROLLED'])]]);
        }
        if ($section->school_id !== $application->school_id || $section->academic_year_id !== $application->academic_year_id) {
            throw ValidationException::withMessages(['class_section_id' => ['Choose a class at the same school and year as the application.']]);
        }

        return DB::transaction(function () use ($application, $section, $data) {
            // Lock the section so two enrolments cannot take its last seat together.
            $section = ClassSection::query()->whereKey($section->id)->lockForUpdate()->firstOrFail();
            $taken = Enrollment::query()->where('class_section_id', $section->id)->where('status', 'ACTIVE')->count();
            if ($taken >= $section->capacity) {
                throw ValidationException::withMessages(['class_section_id' => [__('messages.class_full_named', ['class' => $section->name, 'n' => $section->capacity])]]);
            }

            $lead = $application->lead_id ? Lead::query()->find($application->lead_id) : null;
            $family = $application->family_id ? Family::query()->findOrFail($application->family_id) : $this->createFamily($application, $lead, $data);

            $student = Student::query()->create([
                'school_id' => $application->school_id,
                'family_id' => $family->id,
                'student_no' => $this->numbers->next('student'),
                'first_name_en' => $application->child_first_name_en,
                'last_name_en' => $application->child_last_name_en,
                'first_name_ar' => $application->child_first_name_ar,
                'last_name_ar' => $application->child_last_name_ar,
                'date_of_birth' => $application->date_of_birth,
                'gender' => $application->gender,
                'nationality' => $application->nationality,
                'religion' => $application->form_data['child']['religion'] ?? null,
                'home_language' => $application->form_data['child']['mother_tongue'] ?? null,
                'emirates_id_encrypted' => $application->emirates_id_encrypted,
                'emirates_id_last_4' => $application->emirates_id_last_4,
                'passport_encrypted' => $application->passport_encrypted,
                'admission_date' => $data['start_date'],
                'status' => 'ACTIVE',
            ]);

            $formRelations = $this->hasFormParents($application) && empty($data['guardian']) && ! $application->family_id ? array_keys($this->parentsFromForm($application)) : [];
            foreach (Guardian::query()->where('family_id', $family->id)->orderBy('created_at')->get() as $i => $guardian) {
                $student->guardians()->create([
                    'guardian_id' => $guardian->id,
                    'relation' => $formRelations[$i] ?? ($i === 0 ? ($data['guardian']['relation'] ?? 'GUARDIAN') : 'GUARDIAN'),
                    'is_primary' => $i === 0,
                    'is_billing_contact' => $i === 0,
                    'can_pickup' => true,
                    'has_custody' => true,
                    'receives_notices' => true,
                ]);
            }

            // Emergency contacts given on the online registration form.
            foreach (array_values($application->form_data['emergency_contacts'] ?? []) as $i => $c) {
                if (! empty($c['name']) && ! empty($c['phone'])) {
                    $student->emergencyContacts()->create(['name' => $c['name'], 'relation' => $c['relation'] ?? 'Other', 'phone' => $c['phone'], 'can_pickup' => false, 'priority' => $i + 1]);
                }
            }

            Enrollment::query()->create([
                'student_id' => $student->id,
                'academic_year_id' => $application->academic_year_id,
                'class_section_id' => $section->id,
                'start_date' => $data['start_date'],
                'status' => 'ACTIVE',
            ]);

            $from = $application->status;
            $application->forceFill(['status' => 'ENROLLED', 'student_id' => $student->id, 'family_id' => $family->id])->save();
            $this->history($application, $from, 'ENROLLED', 'Approved and added to Students in '.$section->name);

            if ($lead && $lead->status !== 'CONVERTED' && ($won = PipelineStage::query()->where('is_won', true)->orderBy('sequence')->first())) {
                $this->leads->moveToStage($lead, $won);
            }

            return $student;
        });
    }

    private function createFamily(AdmissionApplication $application, ?Lead $lead, array $data): Family
    {
        if (empty($data['guardian']) && $this->hasFormParents($application)) {
            return $this->familyFromForm($application);
        }
        $g = $data['guardian'] ?? [];
        $firstName = $g['first_name_en'] ?? $lead?->parent_first_name;
        $phone = PhoneNumber::normalize($g['phone'] ?? $lead?->phone);

        if (! $firstName || ! $phone) {
            throw ValidationException::withMessages(['guardian' => ['Give the parent\'s name and phone number to create the family.']]);
        }

        $lastName = $g['last_name_en'] ?? $lead?->parent_last_name ?? $application->child_last_name_en;
        $family = Family::query()->create([
            'family_no' => $this->numbers->next('family'),
            'name' => trim(($lastName ?: $firstName).' family'),
            'area' => $lead?->area,
        ]);

        Guardian::query()->create([
            'family_id' => $family->id,
            'first_name_en' => $firstName,
            'last_name_en' => $lastName,
            'email' => $g['email'] ?? $lead?->email,
            'phone' => $phone,
            'nationality' => $g['nationality'] ?? $lead?->nationality,
            'preferred_locale' => $lead?->preferred_locale ?? 'en',
        ]);

        return $family;
    }

    private function history(AdmissionApplication $application, ?string $from, string $to, ?string $note): void
    {
        $application->statusHistory()->create([
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'changed_by_id' => TenantContext::current()->user()?->id,
        ]);
    }

    /** @return array<string, array> parents with a name and phone, keyed FATHER or MOTHER */
    private function parentsFromForm(AdmissionApplication $application): array
    {
        $form = $application->form_data ?? [];

        return array_filter(['FATHER' => $form['father'] ?? null, 'MOTHER' => $form['mother'] ?? null], fn ($p) => ! empty($p['name']) && ! empty($p['phone']));
    }

    /** The family and both parents as given on the online registration form. */
    /** Online, staff-entered and uploaded applications carry the parents, if any, in the form answers. */
    private function hasFormParents(AdmissionApplication $application): bool
    {
        return ! empty($application->form_data['child']) || ! empty($application->form_data['father']) || ! empty($application->form_data['mother']);
    }

    private function familyFromForm(AdmissionApplication $application): Family
    {
        $form = $application->form_data ?? [];
        // Parents are optional on the form; without a name and phone the family starts empty and staff add them on the student.
        $parents = $this->parentsFromForm($application);
        $family = Family::query()->create([
            'family_no' => $this->numbers->next('family'),
            'name' => trim(($application->child_last_name_en ?: $application->child_first_name_en).' family'),
        ]);
        foreach ($parents as $p) {
            $parts = preg_split('/\s+/u', trim($p['name']), 2);
            Guardian::query()->create([
                'family_id' => $family->id,
                'first_name_en' => $parts[0],
                'last_name_en' => $parts[1] ?? null,
                'email' => $p['email'] ?? null,
                'phone' => PhoneNumber::normalize($p['phone']) ?? $p['phone'],
                'nationality' => $p['nationality'] ?? null,
                'occupation' => $p['occupation'] ?? null,
                'preferred_locale' => $form['confirmation']['locale'] ?? 'en',
            ]);
        }

        return $family;
    }
}
