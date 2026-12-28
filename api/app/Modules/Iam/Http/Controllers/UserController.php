<?php

namespace App\Modules\Iam\Http\Controllers;

use App\Modules\Auth\Http\Controllers\PasswordController;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

class UserController extends ApiController
{
    public function __construct(private AuthLinkService $links) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()->with('roleAssignments.role');

        if ($roleKey = $request->query('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('key', $roleKey));
        }

        $page = $this->listQuery(
            $request, $query,
            filters: ['status', 'preferred_locale'],
            sorts: ['created_at', 'first_name', 'last_name', 'email', 'last_login_at'],
            searchable: ['first_name', 'last_name', 'email', 'phone'],
            defaultSort: 'first_name',
        );
        $this->attachChildren($page->getCollection());

        return UserResource::collection($page);
    }

    /** PUT /users/{user}/password: an admin sets a new password; the person is signed out everywhere. */
    public function setPassword(Request $request, User $user): UserResource
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'max:255', 'confirmed', PasswordController::rule()],
            'must_change_password' => ['sometimes', 'boolean'],
        ]);
        if (in_array($user->status, ['SUSPENDED', 'DISABLED'], true)) {
            throw ValidationException::withMessages(['password' => [__('messages.account_not_active')]]);
        }
        $user->forceFill([
            'password_hash' => Hash::make($data['password']),
            'must_change_password' => (bool) ($data['must_change_password'] ?? true),
            'status' => 'ACTIVE',
            'failed_login_count' => 0,
            'locked_until' => null,
        ])->saveQuietly();
        app(RefreshTokenService::class)->revokeAllFor($user);
        AuditLogger::write('UPDATE', 'User', $user->id, $user->tenant_id, after: ['password' => 'set by admin', 'must_change_password' => $user->must_change_password]);

        return new UserResource($user->load('roleAssignments.role'));
    }

    /** POST /users/{user}/password-link: email a one-time link to set a new password (forgotten password). */
    public function sendPasswordLink(Request $request, User $user): JsonResponse
    {
        if ($user->status !== 'ACTIVE') {
            return response()->json(['message' => $user->status === 'INVITED' ? __('messages.use_invite') : __('messages.account_not_active')], 422);
        }
        if (! $user->email) {
            return response()->json(['message' => __('messages.no_email')], 422);
        }

        $token = $this->links->create($user, 'PASSWORD_RESET');
        $user->notify(new AuthLinkNotification('reset', $this->links->url('reset-password', $token)));
        AuditLogger::write('UPDATE', 'User', $user->id, $user->tenant_id, null, ['password_link_sent_by' => $request->user()->id]);

        return response()->json(['message' => __('messages.password_link_sent')], 202);
    }

    /**
     * Parent logins carry the children they are linked to through their
     * guardian record, so the users list can show them.
     *
     * @param  Collection<int, User>  $users
     */
    private function attachChildren($users): void
    {
        $ids = $users->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $rows = DB::table('guardians')->join('student_guardians', 'student_guardians.guardian_id', '=', 'guardians.id')
            ->join('students', 'students.id', '=', 'student_guardians.student_id')
            ->where('guardians.tenant_id', TenantContext::current()->id())->whereIn('guardians.user_id', $ids)
            ->whereNull('guardians.deleted_at')->whereNull('students.deleted_at')
            ->get(['guardians.user_id', 'students.id', 'students.first_name_en', 'students.last_name_en', 'students.first_name_ar'])
            ->groupBy('user_id');
        foreach ($users as $user) {
            // Kept as a relation so it is never written back to the users table.
            $user->setRelation('linkedChildren', ($rows[$user->id] ?? collect())->unique('id')
                ->map(fn ($r) => ['id' => $r->id, 'name_en' => trim($r->first_name_en.' '.$r->last_name_en), 'name_ar' => $r->first_name_ar])->values());
        }
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules() + [
            'email' => ['required', 'email', 'max:255', $this->uniqueRule('email')],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*.role_id' => ['required', 'uuid'],
            'roles.*.school_id' => ['nullable', 'uuid'],
            'send_invite' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'max:255', 'confirmed', PasswordController::rule()],
            'must_change_password' => ['sometimes', 'boolean'],
        ]);
        $data['phone'] = PhoneNumber::normalize($data['phone'] ?? null);
        $withPassword = ! empty($data['password']);
        $assignments = $this->validatedAssignments($data['roles']);

        $user = DB::transaction(function () use ($data, $assignments, $withPassword) {
            $user = User::query()->create([
                'email' => $data['email'],
                'phone' => $data['phone'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'] ?? null,
                'preferred_locale' => $data['preferred_locale'] ?? 'en',
                'status' => $withPassword ? 'ACTIVE' : 'INVITED',
            ]);
            if ($withPassword) {
                // Set outside fill() so the hash never reaches the audit entry for the new user.
                $user->forceFill(['password_hash' => Hash::make($data['password']), 'must_change_password' => (bool) ($data['must_change_password'] ?? true)])->saveQuietly();
                AuditLogger::write('UPDATE', 'User', $user->id, $user->tenant_id, after: ['password' => 'set by admin', 'must_change_password' => $user->must_change_password]);
            }
            foreach ($assignments as $assignment) {
                $user->roleAssignments()->create($assignment);
            }

            return $user;
        });

        if (! $withPassword && ($data['send_invite'] ?? true)) {
            $this->sendInvite($user);
        }

        return (new UserResource($user->load('roleAssignments.role')))->response()->setStatusCode(201);
    }

    public function show(User $user): UserResource
    {
        $this->attachChildren(collect([$user]));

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
            ->where('tenant_id', TenantContext::current()->id())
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
            if (! TenantContext::current()->canAccessSchool($schoolId) || ($schoolId === null && TenantContext::current()->schoolIds() !== null)) {
                throw ValidationException::withMessages(["roles.$i.school_id" => [__('messages.school_not_allowed')]]);
            }

            $out[$role->id.'|'.$schoolId] = ['role_id' => $role->id, 'school_id' => $schoolId];
        }

        return array_values($out);
    }
}
