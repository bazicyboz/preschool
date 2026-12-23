<?php

namespace App\Modules\Finance\Gateways;

use Illuminate\Http\Request;

/**
 * A card payment provider (N-Genius, Telr, Checkout.com, Stripe UAE).
 * Parents pay on the provider's hosted page, so card data never reaches us.
 */
interface PaymentGateway
{
    /** Verifies the webhook signature and reads the event, or returns null if the signature is wrong. */
    public function parseWebhook(Request $request): ?GatewayEvent;
}
