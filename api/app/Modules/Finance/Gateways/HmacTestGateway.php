<?php

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Models\Payment;
use Illuminate\Http\Request;

/**
 * Development and test gateway: events are JSON signed with HMAC-SHA256 in
 * the X-Signature header using PAYMENT_WEBHOOK_SECRET. The real provider
 * adapter (N-Genius by default) replaces it at go-live (phase 8).
 */
class HmacTestGateway implements PaymentGateway
{
    public function __construct(private string $secret) {}

    public function createCheckout(Payment $payment, string $returnUrl): string
    {
        return 'https://checkout.test.invalid/pay/'.$payment->gateway_order_ref.'?return='.urlencode($returnUrl);
    }

    public function parseWebhook(Request $request): ?GatewayEvent
    {
        $signature = (string) $request->headers->get('X-Signature', '');
        $expected = hash_hmac('sha256', $request->getContent(), $this->secret);

        if ($this->secret === '' || ! hash_equals($expected, $signature)) {
            return null;
        }

        $body = $request->json()->all();

        return new GatewayEvent(
            eventId: (string) ($body['id'] ?? ''),
            type: (string) ($body['type'] ?? ''),
            orderRef: $body['order_ref'] ?? null,
            gatewayPaymentId: $body['payment_id'] ?? null,
            payload: $body,
        );
    }
}
