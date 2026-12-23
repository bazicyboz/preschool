<?php

namespace App\Modules\Auth\Services;

/**
 * Delivers one-time codes. Production binds an SMS or WhatsApp provider
 * adapter (Unifonic, Twilio, Meta Cloud API) behind this interface.
 */
interface OtpSender
{
    public function send(string $destination, string $channel, string $code, string $locale): void;
}
