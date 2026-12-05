<?php

namespace App\Models;

use App\Payments\PaymentGatewayManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One attempt to buy full access to a paid class. */
class Payment extends Model
{
    public const PENDING = 'pending';

    public const SUCCESSFUL = 'successful';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function classroom()
    {
        return $this->belongsTo(Classroom::class);
    }

    /** Starts a pending payment for the class's current price on the default gateway. */
    public static function startFor(Classroom $classroom, User $user): self
    {
        return self::create([
            'user_id' => $user->id,
            'classroom_id' => $classroom->id,
            'gateway' => app(PaymentGatewayManager::class)->defaultName(),
            'reference' => 'cls-' . $classroom->id . '-' . Str::lower(Str::ulid()),
            'amount' => $classroom->price,
            'currency' => $classroom->currency,
            'status' => self::PENDING,
        ]);
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::SUCCESSFUL;
    }

    public function isFailed(): bool
    {
        return $this->status === self::FAILED;
    }

    /**
     * Asks the gateway the payment was made on what happened, and unlocks the class if
     * it was paid in full. Safe to call any number of times, from the redirect and the
     * webhook alike: a payment is only ever settled once.
     */
    public function confirm(): self
    {
        if ($this->status !== self::PENDING) {
            return $this;
        }

        $verification = app(PaymentGatewayManager::class)->gateway($this->gateway)->verify($this);

        DB::transaction(function () use ($verification) {
            $fresh = self::whereKey($this->id)->lockForUpdate()->first();

            if ($fresh->status !== self::PENDING) {
                $this->setRawAttributes($fresh->getAttributes(), true);

                return;
            }

            $paidInFull = $verification->isSuccessful()
                && strtoupper((string) $verification->currency) === strtoupper($fresh->currency)
                && self::toCents($verification->amount) >= self::toCents($fresh->amount);

            if ($paidInFull) {
                $fresh->forceFill([
                    'status' => self::SUCCESSFUL,
                    'gateway_transaction_id' => $verification->transactionId,
                    'paid_at' => now(),
                ])->save();

                $fresh->classroom?->unlockFor($fresh->user_id);
            } elseif ($verification->isFailed() || $verification->isSuccessful()) {
                // A charge for less than the price, or in another currency, buys nothing.
                $fresh->forceFill([
                    'status' => self::FAILED,
                    'gateway_transaction_id' => $verification->transactionId,
                ])->save();
            }

            $this->setRawAttributes($fresh->getAttributes(), true);
        });

        return $this;
    }

    private static function toCents($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
