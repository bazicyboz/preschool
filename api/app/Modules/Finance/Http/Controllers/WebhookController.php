<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Gateways\PaymentGateway;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\PaymentGatewayEvent;
use App\Modules\Finance\Services\PaymentService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /webhooks/payments/{gateway}: provider callbacks. Every event is
 * stored once (unique on gateway + event id), so retries are harmless.
 */
class WebhookController
{
    public function __invoke(Request $request, string $gateway, PaymentService $payments): JsonResponse
    {
        $adapter = $this->adapter($gateway) ?? abort(404);
        $event = $adapter->parseWebhook($request);
        $context = TenantContext::current();

        if (! $event || $event->eventId === '') {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        return $context->withoutTenancy(function () use ($gateway, $event, $payments, $context) {
            $payment = $event->orderRef ? Payment::query()->where('gateway', $gateway)->where('gateway_order_ref', $event->orderRef)->first() : null;

            try {
                $stored = PaymentGatewayEvent::query()->forceCreate([
                    'tenant_id' => $payment?->tenant_id,
                    'gateway' => $gateway,
                    'event_id' => $event->eventId,
                    'event_type' => $event->type,
                    'payment_id' => $payment?->id,
                    'payload' => $event->payload,
                    'signature_ok' => true,
                ]);
            } catch (UniqueConstraintViolationException) {
                return response()->json(['message' => 'Already processed.']);
            }

            if ($payment && $event->isSuccessfulPayment()) {
                $context->run($payment->tenant_id, fn () => $payments->markSucceeded($payment, (string) $event->gatewayPaymentId));
            }
            $stored->forceFill(['processed_at' => now(), 'error' => $payment ? null : 'No matching payment'])->save();

            return response()->json(['message' => 'Received.']);
        });
    }

    private function adapter(string $gateway): ?PaymentGateway
    {
        $class = config("preschool.payments.gateways.$gateway");

        return $class ? app($class) : null;
    }
}
