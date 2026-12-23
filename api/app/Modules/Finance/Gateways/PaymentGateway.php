<?php

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Models\Payment;
use Illuminate\Http\Request;

/**
 * A card payment provider (N-Genius, Telr, Checkout.com, Stripe UAE).
 * Parents pay on the provider's hosted page, so card data never reaches us.
 */
interface PaymentGateway
{
    /** Starts a hosted checkout for a pending payment and returns the page to send the parent to. */
    public function createCheckout(Payment $payment, string $returnUrl): string;

    /** Verifies the webhook signature and reads the event, or returns null if the signature is wrong. */
    public function parseWebhook(Request $request): ?GatewayEvent;
}
