<?php

namespace App\Modules\Auth\Services;

use App\Modules\Iam\Models\OtpCode;
use App\Modules\Iam\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Six-digit one-time codes: valid 5 minutes, at most 5 attempts, stored as an
 * HMAC so a database leak does not reveal live codes.
 */
class OtpService
{
    public function __construct(private OtpSender $sender) {}

    public function issue(User $user, string $destination, string $channel, string $purpose, ?string $ip): void
    {
        $code = str_pad((string) random_int(0, 999999), (int) config('preschool.otp.length'), '0', STR_PAD_LEFT);

        OtpCode::query()
            ->where('destination', $destination)->where('purpose', $purpose)->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        OtpCode::query()->create([
            'user_id' => $user->getKey(),
            'destination' => $destination,
            'channel' => $channel,
            'purpose' => $purpose,
            'code_hash' => $this->hash($code),
            'max_attempts' => (int) config('preschool.otp.max_attempts'),
            'expires_at' => now()->addMinutes((int) config('preschool.otp.ttl_minutes')),
            'ip_address' => $ip,
        ]);

        $this->sender->send($destination, $channel, $code, $user->preferred_locale ?? 'en');
    }

    /**
     * Checks a code and consumes it. Returns the user id the code was issued
     * for, or null when the code is wrong, expired or out of attempts.
     */
    public function verify(string $destination, string $purpose, string $code, array $userIds): ?string
    {
        return DB::transaction(function () use ($destination, $purpose, $code, $userIds) {
            $otp = OtpCode::query()
                ->where('destination', $destination)->where('purpose', $purpose)
                ->whereNull('consumed_at')->where('expires_at', '>', now())
                ->whereIn('user_id', $userIds)
                ->latest('created_at')->lockForUpdate()->first();

            if (! $otp || $otp->attempts >= $otp->max_attempts) {
                return null;
            }

            if (! hash_equals($otp->code_hash, $this->hash($code))) {
                $otp->forceFill(['attempts' => $otp->attempts + 1])->save();

                return null;
            }

            $otp->forceFill(['consumed_at' => now(), 'attempts' => $otp->attempts + 1])->save();

            return $otp->user_id;
        });
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
