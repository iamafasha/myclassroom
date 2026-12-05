<?php

namespace App\Payments\Gateways;

use App\Models\Payment;
use App\Payments\PaymentGateway;
use App\Payments\PaymentVerification;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Flutterwave Standard (v3): a hosted payment page that takes cards, mobile money and
 * bank transfers. https://developer.flutterwave.com/docs/flutterwave-standard-1
 */
class FlutterwaveGateway implements PaymentGateway
{
    public function __construct(private array $config) {}

    public function createCheckout(Payment $payment, string $returnUrl): string
    {
        $payment->loadMissing('user', 'classroom');

        $response = $this->http()->post('/payments', [
            'tx_ref' => $payment->reference,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'redirect_url' => $returnUrl,
            'customer' => [
                'email' => $payment->user->email,
                'name' => $payment->user->displayName(),
            ],
            'customizations' => [
                'title' => $payment->classroom?->title ?? config('app.name'),
            ],
        ]);

        $link = $response->json('data.link');

        if (! $response->successful() || ! $link) {
            throw new RuntimeException('Flutterwave did not start the checkout: ' . ($response->json('message') ?? $response->status()));
        }

        return $link;
    }

    public function verify(Payment $payment): PaymentVerification
    {
        $response = $this->http()->get('/transactions/verify_by_reference', [
            'tx_ref' => $payment->reference,
        ]);

        // Not found yet, or Flutterwave is unreachable: ask again later.
        if (! $response->successful() || $response->json('status') !== 'success') {
            return PaymentVerification::pending();
        }

        $data = $response->json('data');

        // Never trust a transaction that isn't ours.
        if (($data['tx_ref'] ?? null) !== $payment->reference) {
            return PaymentVerification::pending();
        }

        $status = match ($data['status'] ?? null) {
            'successful' => PaymentVerification::SUCCESSFUL,
            'failed', 'cancelled' => PaymentVerification::FAILED,
            default => PaymentVerification::PENDING,
        };

        return new PaymentVerification(
            status: $status,
            amount: isset($data['amount']) ? (string) $data['amount'] : null,
            currency: $data['currency'] ?? null,
            transactionId: isset($data['id']) ? (string) $data['id'] : null,
        );
    }

    public function referenceFromWebhook(Request $request): ?string
    {
        $expected = $this->config['webhook_hash'] ?? null;
        $given = (string) $request->header('verif-hash');

        if (! $expected || ! hash_equals($expected, $given)) {
            return null;
        }

        return $request->input('data.tx_ref') ?: $request->input('txRef') ?: null;
    }

    private function http(): PendingRequest
    {
        if (empty($this->config['secret_key'])) {
            throw new RuntimeException('FLUTTERWAVE_SECRET_KEY is not set.');
        }

        return Http::baseUrl(rtrim($this->config['base_url'], '/'))
            ->withToken($this->config['secret_key'])
            ->acceptJson()
            ->timeout(20);
    }
}
