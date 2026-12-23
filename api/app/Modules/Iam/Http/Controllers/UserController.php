<?php

namespace App\Modules\Iam\Http\Controllers;

use App\Modules\Auth\Notifications\AuthLinkNotification;
use App\Modules\Auth\Services\AuthLinkService;
use App\Modules\Iam\Http\Resources\UserResource;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\School;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\RefreshTokenService;
use App\Support\Http\ApiController;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

class UserController extends ApiController
{
    public function __construct(private TenantContext $context, private AuthLinkService $links) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()->with('roleAssignments.role');

        if ($roleKey = $request->query('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('key', $roleKey));
        }

        return UserResource::collection($this->listQuery(
            $request, $query,
            filters: ['status', 'preferred_locale'],
            sorts: ['created_at', 'first_name', 'last_name', 'email', 'last_login_at'],
            searchable: ['first_name', 'last_name', 'email', 'phone'],
            defaultSort: 'first_name',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules() + [
            'email' => ['required', 'email', 'max:255', $this->uniqueRule('email')],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*.role_id' => ['required', 'uuid'],
            'roles.*.school_id' => ['nullable', 'uuid'],
            'send_invite' => ['sometimes', 'boolean'],
        ]);
        $data['phone'] = PhoneNumber::normalize($data['phone'] ?? null);
        $assignments = $this->validatedAssignments($data['roles']);

        $user = DB::transaction(function () use ($data, $assignments) {
            $user = User::query()->create([
                'email' => $data['email'],
                'phone' => $data['phone'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'] ?? null,
                'preferred_locale' => $data['preferred_locale'] ?? 'en',
                'status' => 'INVITED',
            ]);
            foreach ($assignments as $assignment) {
                $user->roleAssignments()->create($assignment);
            }

            return $user;
        });

        if ($data['send_invite'] ?? true) {
            $this->sendInvite($user);
        }

        return (new UserResource($user->load('roleAssignments.role')))->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user->load('roleAssignments.role'));
    }

    public function update(Request $request, User $user): UserResource
    {
        $data = $request->validate([
            'email' => ['sometimes', 'email', 'max:255', $this->uniqueRule('email', $user)],
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'preferred_locale' => ['sometimes', Rule::in(User::ENUMS['preferred_locale'])],
            'status' => ['sometimes', Rule::in(['ACTIVE', 'SUSPENDED', 'DISABLED'])],
        ]);

        if (array_key_exists('phone', $data)) {
            $data['phone'] = PhoneNumber::normalize($data['phone']);
        }

        if (isset($data['status']) && $user->is($request->user())) {
            throw ValidationException::withMessages(['status' => [__('messages.forbidden')]]);
        }

        if (($data['status'] ?? null) === 'ACTIVE' && $user->status === 'INVITED') {
            unset($data['status']); // an invited user becomes active by accepting the invite
        }

        $user->fill($data)->save();

        if (in_array($user->status, ['SUSPENDED', 'DISABLED'], true)) {
            app(RefreshTokenService::class)->revokeAllFor($user);
        }

        return new UserResource($user->load('roleAssignments.role'));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->is($request->user())) {
            return response()->json(['message' => __('messages.cannot_delete_self')], 422);
        }

        app(RefreshTokenService::class)->revokeAllFor($user);
        $user->delete();

        return response()->json(null, 204);
    }

    /** PUT /users/{user}/roles: replace the user's role assignments. */
    public function syncRoles(Request $request, User $user): UserResource
    {
        $data = $request->validate([
            'roles' => ['present', 'array'],
            'roles.*.role_id' => ['required', 'uuid'],
            'roles.*.school_id' => ['nullable', 'uuid'],
        ]);
        $assignments = $this->validatedAssignments($data['roles']);
        $before = $user->roleAssignments()->get(['role_id', 'school_id'])->toArray();

        DB::transaction(function () use ($user, $assignments) {
            $user->roleAssignments()->delete();
            foreach ($assignments as $assignment) {
                $user->roleAssignments()->create($assignment);
            }
        });

        AuditLogger::write('PERMISSION_CHANGE', 'User', $user->id, $user->tenant_id, ['roles' => $before], ['roles' => $assignments]);
        $user->flushPermissionCache();

        return new UserResource($user->load('roleAssignments.role'));
    }

    /** POST /users/{user}/invite: send a fresh invite link. */
    public function resendInvite(User $user): JsonResponse
    {
        if ($user->status !== 'INVITED') {
            return response()->json(['message' => __('messages.link_invalid')], 422);
        }

        $this->sendInvite($user);

        return response()->json(['message' => 'Invite sent.'], 202);
    }

    private function sendInvite(User $user): void
    {
        $token = $this->links->create($user, 'INVITE');
        $user->notify(new AuthLinkNotification('invite', $this->links->url('accept-invite', $token)));
    }

    private function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'preferred_locale' => ['nullable', Rule::in(User::ENUMS['preferred_locale'])],
        ];
    }

    private function uniqueRule(string $column, ?User $ignore = null): Unique
    {
        return Rule::unique('users', $column)
            ->where('tenant_id', $this->context->id())
            ->whereNull('deleted_at')
            ->ignore($ignore?->id);
    }

    /**
     * Checks each assignment: the role must be a system template (not
     * super_admin) or one of this tenant's roles, the school must belong to
     * the tenant and be one the acting user can reach.
     *
     * @return list<array{role_id: string, school_id: string|null}>
     */
    private function validatedAssignments(array $rows): array
    {
        $out = [];
        foreach ($rows as $i => $row) {
            $role = Role::query()->find($row['role_id']);
            if (! $role || $role->key === 'super_admin') {
                throw ValidationException::withMessages(["roles.$i.role_id" => ['The selected role is invalid.']]);
            }

            $schoolId = $row['school_id'] ?? null;
            if ($schoolId !== null && ! School::query()->whereKey($schoolId)->exists()) {
                throw ValidationException::withMessages(["roles.$i.school_id" => ['The selected school is invalid.']]);
            }
            if (! $this->context->canAccessSchool($schoolId) || ($schoolId === null && $this->context->schoolIds() !== null)) {
                throw ValidationException::withMessages(["roles.$i.school_id" => [__('messages.school_not_allowed')]]);
            }

            $out[$role->id.'|'.$schoolId] = ['role_id' => $role->id, 'school_id' => $schoolId];
        }

        return array_values($out);
    }
}
