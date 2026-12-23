<?php

namespace App\Modules\Iam\Http\Controllers;

use App\Modules\Iam\Models\Permission;
use App\Modules\Iam\Models\Role;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiController;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleController extends ApiController
{
    public function __construct(private TenantContext $context) {}

    public function index(): JsonResponse
    {
        $roles = Role::query()
            ->where('key', '!=', 'super_admin')
            ->with('permissions:id,key')
            ->withCount('assignments')
            ->orderByDesc('is_system')->orderBy('name_en')
            ->get();

        return response()->json(['data' => $roles->map(fn (Role $r) => $this->present($r))]);
    }

    public function show(Role $role): JsonResponse
    {
        return response()->json(['data' => $this->present($role->load('permissions:id,key')->loadCount('assignments'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $systemKeys = array_keys(config('permissions.roles'));
        $data = $request->validate([
            'key' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/', Rule::notIn($systemKeys),
                Rule::unique('roles', 'key')->where('tenant_id', $this->context->id())],
            'name_en' => ['required', 'string', 'max:100'],
            'name_ar' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'clone_from' => ['nullable', 'uuid'],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);

        $permissionIds = $this->permissionIds($data['permissions'] ?? []);
        if (! empty($data['clone_from'])) {
            $source = Role::query()->findOrFail($data['clone_from']);
            $permissionIds = array_values(array_unique([...$permissionIds, ...$source->permissions()->pluck('permissions.id')->all()]));
        }

        $role = DB::transaction(function () use ($data, $permissionIds) {
            $role = Role::query()->create([
                'key' => $data['key'],
                'name_en' => $data['name_en'],
                'name_ar' => $data['name_ar'] ?? null,
                'description' => $data['description'] ?? null,
                'is_system' => false,
            ]);
            $role->permissions()->sync($permissionIds);

            return $role;
        });

        return response()->json(['data' => $this->present($role->load('permissions:id,key')->loadCount('assignments'))], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $this->ensureEditable($role);
        $data = $request->validate([
            'name_en' => ['sometimes', 'string', 'max:100'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $role->fill($data)->save();

        return $this->show($role);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->ensureEditable($role);
        if ($role->assignments()->exists()) {
            return response()->json(['message' => __('messages.role_in_use')], 422);
        }

        DB::transaction(function () use ($role) {
            $role->permissions()->detach();
            $role->delete();
        });

        return response()->json(null, 204);
    }

    /** PUT /roles/{role}/permissions: replace the role's permissions. */
    public function syncPermissions(Request $request, Role $role): JsonResponse
    {
        $this->ensureEditable($role);
        $data = $request->validate(['permissions' => ['present', 'array'], 'permissions.*' => ['string']]);
        $before = $role->permissions()->pluck('key')->all();
        $role->permissions()->sync($this->permissionIds($data['permissions']));
        AuditLogger::write('PERMISSION_CHANGE', 'Role', $role->id, $role->tenant_id, ['permissions' => $before], ['permissions' => $data['permissions']]);

        return $this->show($role);
    }

    private function ensureEditable(Role $role): void
    {
        if ($role->is_system || $role->tenant_id === null) {
            abort(response()->json(['message' => __('messages.system_role_locked')], 422));
        }
    }

    /** @return list<string> */
    private function permissionIds(array $keys): array
    {
        $ids = Permission::query()->whereIn('key', $keys)->pluck('id', 'key');
        $unknown = array_diff($keys, $ids->keys()->all());
        if ($unknown !== []) {
            throw ValidationException::withMessages(['permissions' => ['Unknown permissions: '.implode(', ', $unknown)]]);
        }

        return $ids->values()->all();
    }

    private function present(Role $role): array
    {
        return [
            'id' => $role->id,
            'key' => $role->key,
            'name_en' => $role->name_en,
            'name_ar' => $role->name_ar,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'users_count' => $role->assignments_count ?? null,
            'permissions' => $role->permissions->pluck('key')->sort()->values(),
        ];
    }
}
