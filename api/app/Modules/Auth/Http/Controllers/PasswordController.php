<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Auth\Notifications\AuthLinkNotification;
use App\Modules\Auth\Services\AuthLinkService;
use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Auth\RefreshTokenService;
use App\Support\Auth\TokenResponder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PasswordController
{
    public function __construct(
        private AuthLinkService $links,
        private RefreshTokenService $refreshTokens,
        private TokenResponder $tokens,
    ) {}

    public static function rule(): Password
    {
        $rule = Password::min((int) config('preschool.auth.password_min_length'))->letters()->numbers();

        return config('preschool.auth.check_breached', true) ? $rule->uncompromised() : $rule;
    }

    /** POST /auth/password/forgot */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'tenant' => ['nullable', 'string', 'max:100'],
        ]);

        $users = TenantContext::current()->withoutTenancy(function () use ($data) {
            $query = User::query()->where('email', $data['email'])->where('status', 'ACTIVE');
            if (! empty($data['tenant'])) {
                $query->where('tenant_id', Tenant::query()->where('slug', $data['tenant'])->value('id') ?? '-');
            }

            return $query->get();
        });

        foreach ($users as $user) {
            $token = $this->links->create($user, 'PASSWORD_RESET');
            $user->notify(new AuthLinkNotification('reset', $this->links->url('reset-password', $token)));
        }

        return response()->json(['message' => __('messages.reset_sent')], 202);
    }

    /** POST /auth/password/reset */
    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'password' => ['required', 'confirmed', self::rule()],
        ]);

        $user = $this->links->consume($data['token'], 'PASSWORD_RESET');
        if (! $user) {
            throw ValidationException::withMessages(['token' => [__('messages.link_invalid')]]);
        }

        $this->setPassword($user, $data['password']);

        return response()->json(['message' => __('messages.password_changed')]);
    }

    /** POST /auth/invite/accept: set a password from an invite link and sign in. */
    public function acceptInvite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'password' => ['required', 'confirmed', self::rule()],
        ]);

        $user = $this->links->consume($data['token'], 'INVITE');
        if (! $user || $user->status !== 'INVITED') {
            throw ValidationException::withMessages(['token' => [__('messages.link_invalid')]]);
        }

        $user->forceFill([
            'password_hash' => Hash::make($data['password']),
            'status' => 'ACTIVE',
            'email_verified_at' => now(),
            'last_login_at' => now(),
        ])->save();

        return $this->tokens->respond($user, $request);
    }

    /** POST /auth/password/change (signed in) */
    public function change(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', self::rule()],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], (string) $user->password_hash)) {
            throw ValidationException::withMessages(['current_password' => [__('messages.invalid_credentials')]]);
        }

        $this->setPassword($user, $data['password']);

        return response()->json(['message' => __('messages.password_changed')])->withCookie($this->tokens->forget());
    }

    private function setPassword(User $user, string $password): void
    {
        $user->forceFill(['password_hash' => Hash::make($password), 'must_change_password' => false, 'failed_login_count' => 0, 'locked_until' => null])->save();

        // Signing out every device is the point of a password change.
        $this->refreshTokens->revokeAllFor($user);
    }
}
