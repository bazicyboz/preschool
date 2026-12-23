<?php

namespace App\Modules\Auth\Services;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Development sender: writes the code to the log. Refuses to run in production. */
class LogOtpSender implements OtpSender
{
    public function send(string $destination, string $channel, string $code, string $locale): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('OTP_DRIVER=log cannot be used in production.');
        }

        Log::info("OTP via $channel to $destination: $code");
    }
}
