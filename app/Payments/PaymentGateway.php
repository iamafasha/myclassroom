<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * What the app needs from a payment provider. Everything provider-specific (API calls,
 * signatures, field names) stays behind this, so providers can be swapped or added
 * without touching checkout, access or the screens.
 */
interface PaymentGateway
{
    /**
     * Starts a hosted checkout for the payment and returns the URL to send the payer to.
     * The provider sends them back to $returnUrl when they finish or cancel.
     */
    public function createCheckout(Payment $payment, string $returnUrl): string;

    /**
     * Asks the provider, server to server, what happened to the payment. The only answer
     * access is ever granted on: redirects and webhooks just say when to ask.
     */
    public function verify(Payment $payment): PaymentVerification;

    /**
     * Our payment reference from a webhook call, or null if the call isn't a genuine
     * one from this provider (bad signature) or isn't about a payment.
     */
    public function referenceFromWebhook(Request $request): ?string;
}
