<?php

namespace App\Payments;

/** The provider's account of a payment, as returned by PaymentGateway::verify(). */
final class PaymentVerification
{
    public const SUCCESSFUL = 'successful';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    public function __construct(
        public readonly string $status,
        public readonly ?string $amount = null,
        public readonly ?string $currency = null,
        public readonly ?string $transactionId = null,
    ) {}

    public static function pending(): self
    {
        return new self(self::PENDING);
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::SUCCESSFUL;
    }

    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }
}
