<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Staff;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Staff records (optionally linked to a login) and departments. */
class StaffController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Staff::query()->with(['department:id,name', 'user:id,email,status'])->forAllowedSchools()
            ->when($request->boolean('expiring'), fn ($q) => $q->where(fn ($w) => $w
                ->whereBetween('visa_expiry', [now()->toDateString(), now()->addDays(60)->toDateString()])
                ->orWhereBetween('license_expiry', [now()->toDateString(), now()->addDays(60)->toDateString()])));

        return ModelResource::collection($this->listQuery(
            $request, $query,
            filters: ['school_id', 'department_id', 'status', 'employment_type'],
            sorts: ['first_name_en', 'employee_no', 'join_date', 'visa_expiry', 'license_expiry'],
            searchable: ['employee_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar', 'email', 'designation'],
            defaultSort: 'first_name_en',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        return (new ModelResource(Staff::query()->create($data)))->response()->setStatusCode(201);
    }

    public function show(Staff $staff): ModelResource
    {
        $this->authorizeStaff($staff);

        return new ModelResource($staff->load(['department:id,name', 'user:id,email,status']));
    }

    public function update(Request $request, Staff $staff): ModelResource
    {
        $this->authorizeStaff($staff);
        $staff->fill($this->validated($request, $staff))->save();

        return $this->show($staff);
    }

    public function destroy(Staff $staff): JsonResponse
    {
        $this->authorizeStaff($staff);
        $staff->delete();

        return response()->json(null, 204);
    }

    public function departments(): JsonResponse
    {
        return response()->json(['data' => Department::query()->orderBy('name')->get()]);
    }

    public function storeDepartment(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => Department::query()->create($data)], 201);
    }

    private function validated(Request $request, ?Staff $staff = null): array
    {
        $tenant = TenantContext::current()->id();
        $required = $staff ? 'sometimes' : 'required';
        $data = $request->validate([
            'school_id' => [$required, 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'user_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('tenant_id', $tenant), Rule::unique('staff', 'user_id')->ignore($staff?->id)],
            'department_id' => ['nullable', 'uuid', Rule::exists('departments', 'id')->where('tenant_id', $tenant)],
            'employee_no' => [$required, 'string', 'max:30', Rule::unique('staff', 'employee_no')->where('tenant_id', $tenant)->ignore($staff?->id)],
            'first_name_en' => [$required, 'string', 'max:100'],
            'last_name_en' => ['nullable', 'string', 'max:100'],
            'first_name_ar' => ['nullable', 'string', 'max:100'],
            'last_name_ar' => ['nullable', 'string', 'max:100'],
            'designation' => [$required, 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(['MALE', 'FEMALE'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'nationality' => ['nullable', 'string', 'size:2'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'emirates_id' => ['nullable', 'regex:/^784-?\d{4}-?\d{7}-?\d$/'],
            'visa_expiry' => ['nullable', 'date'],
            'teaching_license_no' => ['nullable', 'string', 'max:60'],
            'license_expiry' => ['nullable', 'date'],
            'driving_license_expiry' => ['nullable', 'date'],
            'employment_type' => ['nullable', Rule::in(Staff::ENUMS['employment_type'])],
            'join_date' => [$required, 'date'],
            'leave_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(Staff::ENUMS['status'])],
        ]);

        if (isset($data['school_id']) && ! TenantContext::current()->canAccessSchool($data['school_id'])) {
            throw ValidationException::withMessages(['school_id' => [__('messages.school_not_allowed')]]);
        }
        if (array_key_exists('phone', $data)) {
            $data['phone'] = PhoneNumber::normalize($data['phone']) ?? $data['phone'];
        }
        if (array_key_exists('emirates_id', $data)) {
            $digits = preg_replace('/\D+/', '', (string) $data['emirates_id']);
            $data['emirates_id_encrypted'] = $digits ?: null;
            $data['emirates_id_last_4'] = $digits ? substr($digits, -4) : null;
            unset($data['emirates_id']);
        }

        return $data;
    }

    private function authorizeStaff(Staff $staff): void
    {
        abort_unless(TenantContext::current()->canAccessSchool($staff->school_id), 404);
    }
}
