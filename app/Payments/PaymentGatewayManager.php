<?php

namespace App\Payments;

use InvalidArgumentException;

/** Builds gateways by name from config/payments.php. */
class PaymentGatewayManager
{
    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    public function defaultName(): string
    {
        return config('payments.default');
    }

    public function gateway(?string $name = null): PaymentGateway
    {
        $name ??= $this->defaultName();

        return $this->resolved[$name] ??= $this->build($name);
    }

    /** Swap a gateway, e.g. for a fake in tests. */
    public function extend(string $name, PaymentGateway $gateway): void
    {
        $this->resolved[$name] = $gateway;
    }

    private function build(string $name): PaymentGateway
    {
        $config = config("payments.gateways.$name");

        if (! $config || empty($config['class'])) {
            throw new InvalidArgumentException("Payment gateway [$name] is not configured.");
        }

        return new $config['class']($config);
    }
}
