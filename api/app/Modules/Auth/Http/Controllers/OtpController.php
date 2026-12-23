<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Auth\Services\OtpService;
use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditLogger;
use App\Support\Auth\TokenResponder;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Parent sign-in by a one-time code sent to their mobile number. */
class OtpController
{
    public function __construct(private TenantContext $context, private OtpService $otp, private TokenResponder $tokens) {}

    /** POST /auth/otp/request */
    public function request(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'channel' => ['nullable', 'in:SMS,WHATSAPP'],
        ]);

        $phone = PhoneNumber::normalize($data['phone']);
        $user = $phone ? $this->users($data['tenant'], $phone)->first() : null;

        // Same answer whether or not the number is registered, so the endpoint cannot be used to find parents.
        if ($user && $user->isActive()) {
            $this->otp->issue($user, $phone, $data['channel'] ?? 'SMS', 'LOGIN', $request->ip());
        }

        return response()->json(['message' => __('messages.otp_sent')], 202);
    }

    /** POST /auth/otp/verify */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'code' => ['required', 'digits:'.config('preschool.otp.length')],
        ]);

        $phone = PhoneNumber::normalize($data['phone']);
        $users = $phone ? $this->users($data['tenant'], $phone) : collect();
        $userId = $users->isEmpty() ? null : $this->otp->verify($phone, 'LOGIN', $data['code'], $users->pluck('id')->all());
        $user = $userId ? $users->firstWhere('id', $userId) : null;

        if (! $user || ! $user->isActive()) {
            AuditLogger::write('LOGIN_FAILED', 'User', $user?->id, $user?->tenant_id, after: ['method' => 'otp']);

            return response()->json(['message' => __('messages.otp_invalid'), 'errors' => ['code' => [__('messages.otp_invalid')]]], 422);
        }

        $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now(), 'last_login_at' => now()])->saveQuietly();
        AuditLogger::write('LOGIN', 'User', $user->id, $user->tenant_id, after: ['method' => 'otp'], actorId: $user->id);

        return $this->tokens->respond($user, $request);
    }

    /** @return Collection<int, User> */
    private function users(string $tenantSlug, string $phone): Collection
    {
        return $this->context->withoutTenancy(function () use ($tenantSlug, $phone) {
            $tenantId = Tenant::query()->where('slug', $tenantSlug)->where('status', '!=', 'CANCELLED')->value('id');

            return $tenantId ? User::query()->where('tenant_id', $tenantId)->where('phone', $phone)->get() : collect();
        });
    }
}
