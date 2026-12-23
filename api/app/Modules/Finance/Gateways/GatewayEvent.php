<?php

namespace App\Modules\Finance\Gateways;

final class GatewayEvent
{
    public function __construct(
        public readonly string $eventId,
        public readonly string $type,
        public readonly ?string $orderRef,
        public readonly ?string $gatewayPaymentId,
        public readonly array $payload,
    ) {}

    public function isSuccessfulPayment(): bool
    {
        return in_array($this->type, ['payment.succeeded', 'PURCHASED', 'CAPTURED'], true);
    }
}
