<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\School;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class SchoolController extends ApiController
{
    public function __construct(private TenantContext $context) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $schoolIds = $this->context->schoolIds();
        $query = School::query()->when($schoolIds !== null, fn ($q) => $q->whereIn('id', $schoolIds));

        return ModelResource::collection($this->listQuery(
            $request, $query,
            filters: ['emirate', 'regulator', 'is_active'],
            sorts: ['name_en', 'code', 'created_at'],
            searchable: ['name_en', 'name_ar', 'code'],
            defaultSort: 'name_en',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        abort_if($this->context->schoolIds() !== null, 403, __('messages.forbidden'));
        $school = School::query()->create($request->validate($this->rules()));

        return (new ModelResource($school))->response()->setStatusCode(201);
    }

    public function show(School $school): ModelResource
    {
        $this->authorizeSchool($school);

        return new ModelResource($school);
    }

    public function update(Request $request, School $school): ModelResource
    {
        $this->authorizeSchool($school);
        $school->fill($request->validate($this->rules($school)))->save();

        return new ModelResource($school);
    }

    public function destroy(School $school): JsonResponse
    {
        $this->authorizeSchool($school);
        $school->delete();

        return response()->json(null, 204);
    }

    private function authorizeSchool(School $school): void
    {
        abort_unless($this->context->canAccessSchool($school->id), 404);
    }

    private function rules(?School $school = null): array
    {
        $required = $school ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:20', Rule::unique('schools', 'code')->where('tenant_id', $this->context->id())->whereNull('deleted_at')->ignore($school?->id)],
            'name_en' => [$required, 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'emirate' => ['nullable', Rule::in(['DXB', 'AUH', 'SHJ', 'AJM', 'UAQ', 'RAK', 'FUJ'])],
            'regulator' => ['nullable', Rule::in(['KHDA', 'ADEK', 'MOE', 'SPEA'])],
            'license_no' => ['nullable', 'string', 'max:60'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
