<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Models\Family;
use App\Modules\Students\Models\Guardian;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Numbering\NumberSequence;
use App\Support\Phone\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Families (siblings share one) and their guardians. */
class FamilyController extends ApiController
{
    public function __construct(private NumberSequence $numbers) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ModelResource::collection($this->listQuery(
            $request, Family::query()->withCount('students')->with('guardians:id,family_id,first_name_en,last_name_en,phone,email'),
            filters: ['emirate', 'city'], sorts: ['name', 'family_no', 'created_at'], searchable: ['name', 'family_no', 'area'], defaultSort: 'name',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->familyRules());
        $family = Family::query()->create($data + ['family_no' => $this->numbers->next('family')]);

        return (new ModelResource($family))->response()->setStatusCode(201);
    }

    public function show(Family $family): ModelResource
    {
        return new ModelResource($family->load(['guardians', 'students:id,family_id,student_no,first_name_en,last_name_en,status,school_id']));
    }

    public function update(Request $request, Family $family): ModelResource
    {
        $family->fill($request->validate(array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->familyRules())))->save();

        return $this->show($family);
    }

    public function storeGuardian(Request $request, Family $family): JsonResponse
    {
        $data = $request->validate($this->guardianRules());
        $guardian = $this->saveGuardian(new Guardian(['family_id' => $family->id]), $data, $request);

        return (new ModelResource($guardian))->response()->setStatusCode(201);
    }

    public function updateGuardian(Request $request, Guardian $guardian): ModelResource
    {
        $rules = array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r), $this->guardianRules());

        return new ModelResource($this->saveGuardian($guardian, $request->validate($rules), $request));
    }

    private function saveGuardian(Guardian $guardian, array $data, Request $request): Guardian
    {
        if (array_key_exists('phone', $data)) {
            $data['phone'] = PhoneNumber::normalize($data['phone']) ?? $data['phone'];
        }
        if (array_key_exists('alt_phone', $data)) {
            $data['alt_phone'] = PhoneNumber::normalize($data['alt_phone']) ?? $data['alt_phone'];
        }
        if (array_key_exists('emirates_id', $data)) {
            abort_unless($request->user()->hasPermission('students.identity.update'), 403, __('messages.forbidden'));
            $digits = preg_replace('/\D+/', '', (string) $data['emirates_id']);
            $data['emirates_id_encrypted'] = $digits ?: null;
            $data['emirates_id_last_4'] = $digits ? substr($digits, -4) : null;
            unset($data['emirates_id']);
        }

        $guardian->fill($data)->save();

        return $guardian;
    }

    private function familyRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'area' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'emirate' => ['nullable', Rule::in(['DXB', 'AUH', 'SHJ', 'AJM', 'UAQ', 'RAK', 'FUJ'])],
        ];
    }

    private function guardianRules(): array
    {
        return [
            'first_name_en' => ['required', 'string', 'max:100'],
            'last_name_en' => ['nullable', 'string', 'max:100'],
            'first_name_ar' => ['nullable', 'string', 'max:100'],
            'last_name_ar' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'alt_phone' => ['nullable', 'string', 'max:30'],
            'nationality' => ['nullable', 'string', 'size:2'],
            'emirates_id' => ['nullable', 'regex:/^784-?\d{4}-?\d{7}-?\d$/'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'employer' => ['nullable', 'string', 'max:150'],
            'preferred_locale' => ['nullable', Rule::in(['en', 'ar'])],
        ];
    }
}
