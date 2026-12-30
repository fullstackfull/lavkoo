<?php

namespace App\Services\Payments;

use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Carbon;

/**
 * A payment that was started before baskets were kept says how much was paid and not what for. Its customer, back from the gateway a moment after paying,
 * still has the basket that was paid for. Later, or with nobody there, the basket of today may hold anything, and nothing is ordered from it without a
 * person ({@see TodaysBasketForAPayment}).
 */
#[Singleton]
final class PaymentThatKeptNoBasket
{
    /** Longer than a gateway keeps its page open, and shorter than a customer needs to come back for something else. */
    private const MINUTES_A_CUSTOMER_IS_ON_THE_WAY_BACK = 60;

    private bool $isNobodyThere = false;

    /** While a run of the server, or a person of the administration, settles a payment whose customer is not there. */
    public function withNobodyThere(Closure $work): mixed
    {
        $before = $this->isNobodyThere;
        $this->isNobodyThere = true;

        try {
            return $work();
        } finally {
            $this->isNobodyThere = $before;
        }
    }

    public static function isOne(mixed $payment): bool
    {
        return HookOfASettledPayment::writesTheOrdersOf(payment: $payment)
            && BasketAPaymentStartedWith::ofThePayment(additionalData: json_decode((string) ($payment['additional_data'] ?? ''), true) ?: []) === null;
    }

    /** Whether a paid payment waits for a person instead of being ordered from the basket of today. */
    public function isLeftToAPerson(mixed $payment): bool
    {
        return (int) ($payment['is_paid'] ?? 0) === 1
            && self::isOne(payment: $payment)
            && ($this->isNobodyThere || $this->isLongAgo(startedAt: $payment['created_at'] ?? null))
            && !PaymentSettlementScope::hasOrderFor(transactionId: $payment['transaction_id'] ?? null);
    }

    private function isLongAgo(mixed $startedAt): bool
    {
        return !empty($startedAt) && Carbon::parse($startedAt)->lessThan(now()->subMinutes(self::MINUTES_A_CUSTOMER_IS_ON_THE_WAY_BACK));
    }
}
