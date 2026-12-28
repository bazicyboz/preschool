<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Iam\Http\Resources\UserResource;
use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\RefreshTokenService;
use App\Support\Auth\TokenResponder;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController
{
    public function __construct(
        private TokenResponder $tokens,
        private RefreshTokenService $refreshTokens,
    ) {}

    /** POST /auth/login: staff email + password. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'tenant' => ['nullable', 'string', 'max:100'],
        ]);

        $candidates = TenantContext::current()->withoutTenancy(function () use ($data) {
            $query = User::query()->where('email', $data['email']);

            if (! empty($data['tenant'])) {
                $tenantId = Tenant::query()->where('slug', $data['tenant'])->value('id');
                $query->where('tenant_id', $tenantId ?? '-');
            }

            return $query->get();
        });

        if ($candidates->count() > 1) {
            return response()->json(['message' => __('messages.tenant_required'), 'code' => 'tenant_required'], 422);
        }

        /** @var User|null $user */
        $user = $candidates->first();

        if (! $user || $user->password_hash === null) {
            // Spend the same time as a real check so response timing does not reveal which emails exist.
            Hash::check($data['password'], Hash::make('timing-equalizer'));
            AuditLogger::write('LOGIN_FAILED', 'User', after: ['email' => $data['email']]);

            return $this->invalid();
        }

        if ($user->isLocked()) {
            return response()->json([
                'message' => __('messages.account_locked', ['minutes' => (int) ceil(now()->diffInMinutes($user->locked_until))]),
                'code' => 'account_locked',
            ], 423);
        }

        if (! Hash::check($data['password'], $user->password_hash)) {
            $failed = $user->failed_login_count + 1;
            $lock = $failed >= (int) config('preschool.auth.max_failed_logins');
            $user->forceFill([
                'failed_login_count' => $lock ? 0 : $failed,
                'locked_until' => $lock ? now()->addMinutes((int) config('preschool.auth.lockout_minutes')) : $user->locked_until,
            ])->saveQuietly();
            AuditLogger::write('LOGIN_FAILED', 'User', $user->id, $user->tenant_id, after: ['locked' => $lock], actorId: $user->id);

            return $this->invalid();
        }

        if (! $user->isActive()) {
            return response()->json(['message' => __('messages.account_inactive'), 'code' => 'account_inactive'], 403);
        }

        $updates = ['failed_login_count' => 0, 'locked_until' => null, 'last_login_at' => now()];
        if (Hash::needsRehash($user->password_hash)) {
            $updates['password_hash'] = Hash::make($data['password']);
        }
        $user->forceFill($updates)->saveQuietly();
        AuditLogger::write('LOGIN', 'User', $user->id, $user->tenant_id, actorId: $user->id);

        return $this->tokens->respond($user, $request);
    }

    /** POST /auth/refresh: rotate the refresh token (cookie or body). */
    public function refresh(Request $request): JsonResponse
    {
        $plain = (string) ($request->cookie(config('preschool.jwt.refresh_cookie')) ?: $request->input('refresh_token', ''));
        $result = $plain !== '' ? $this->refreshTokens->rotate($plain, $request) : null;

        if (! $result) {
            return response()
                ->json(['message' => __('messages.refresh_invalid'), 'code' => 'refresh_invalid'], 401)
                ->withCookie($this->tokens->forget());
        }

        [$user, $next] = $result;

        return $this->tokens->respond($user, $request, $next);
    }

    /** POST /auth/logout: revoke the refresh token family. */
    public function logout(Request $request): JsonResponse
    {
        $plain = (string) ($request->cookie(config('preschool.jwt.refresh_cookie')) ?: $request->input('refresh_token', ''));

        if ($plain !== '') {
            $this->refreshTokens->revoke($plain);
        }

        if ($user = $request->user()) {
            AuditLogger::write('LOGOUT', 'User', $user->id, $user->tenant_id);
        }

        return response()->json(['message' => __('messages.logged_out')])->withCookie($this->tokens->forget());
    }

    /** GET /me */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load('roleAssignments.role');
        $tenant = $user->tenant_id ? Tenant::query()->find($user->tenant_id) : null;
        $schoolIds = TenantContext::current()->schoolIds();

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'tenant' => $tenant?->only(['id', 'name', 'name_ar', 'slug', 'default_locale', 'default_currency', 'timezone']),
                'schools' => School::query()
                    ->when($schoolIds !== null, fn ($q) => $q->whereIn('id', $schoolIds))
                    ->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_ar']),
                'permissions' => $user->permissionKeys()->sort()->values(),
            ],
        ]);
    }

    /** PATCH /me: own name, phone and language. */
    public function updateMe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'preferred_locale' => ['sometimes', Rule::in(User::ENUMS['preferred_locale'])],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);
        if (array_key_exists('phone', $data)) {
            $data['phone'] = PhoneNumber::normalize($data['phone']) ?? $data['phone'];
        }

        $user = $request->user();
        $user->fill($data)->save();

        return response()->json(['data' => new UserResource($user->load('roleAssignments.role'))]);
    }

    private function invalid(): JsonResponse
    {
        return response()->json([
            'message' => __('messages.invalid_credentials'),
            'errors' => ['email' => [__('messages.invalid_credentials')]],
        ], 422);
    }
}
