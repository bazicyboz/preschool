<?php

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Admissions\Models\RegistrationForm;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Staff side of the public registration form: one per branch and year, with a link to share. */
class RegistrationFormController
{
    public function index(): JsonResponse
    {
        $forms = RegistrationForm::query()->forAllowedSchools()->with(['school:id,name_en,name_ar', 'academicYear:id,name'])->orderByDesc('created_at')->get();
        $counts = AdmissionApplication::query()->whereIn('registration_form_id', $forms->pluck('id'))
            ->selectRaw('registration_form_id, count(*) as n')->groupBy('registration_form_id')->pluck('n', 'registration_form_id');

        return response()->json(['data' => $forms->map(fn (RegistrationForm $f) => $f->toArray() + ['submissions' => (int) ($counts[$f->id] ?? 0)])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $form = RegistrationForm::query()->create($data + ['public_key' => PublicRegistrationController::newKey(), 'is_active' => true]);

        return (new ModelResource($form->load(['school:id,name_en,name_ar', 'academicYear:id,name'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, RegistrationForm $form): ModelResource
    {
        abort_unless(TenantContext::current()->canAccessSchool($form->school_id), 404);
        $form->fill($this->validated($request, $form))->save();

        return new ModelResource($form->load(['school:id,name_en,name_ar', 'academicYear:id,name']));
    }

    private function validated(Request $request, ?RegistrationForm $form): array
    {
        $tenant = TenantContext::current()->id();
        $required = $form ? 'sometimes' : 'required';
        $data = $request->validate([
            'school_id' => [$form ? 'prohibited' : 'required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'academic_year_id' => [$required, 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'intro_en' => ['nullable', 'string', 'max:1000'],
            'intro_ar' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['school_id']) && ! TenantContext::current()->canAccessSchool($data['school_id'])) {
            throw ValidationException::withMessages(['school_id' => [__('messages.school_not_allowed')]]);
        }

        return $data;
    }
}
