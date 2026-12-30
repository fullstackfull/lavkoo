<?php

namespace App\Services\Payments;

use App\Exceptions\PaidBasketCannotBeOrderedException;
use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The register of payments that are not finished: those whose gateway is still asked, and those the administration has to look at.
 *
 * Money that was taken stands here until an order stands against it or a person closed the case; it never goes back by itself. A payment has one row,
 * whichever way the news of it came, so the customer is told once and an attempt is counted once.
 *
 * Until its migration has run nothing is written, and a settlement behaves as it did before there was a register.
 */
#[Singleton]
final class PaymentFollowUps
{
    /** Nothing was kept with the payment, and the basket holds nothing any more. */
    public const NOTHING_TO_ORDER = 'nothing_was_left_to_order';

    /** Writing the order broke off. What broke is in the log, under the payment's id. */
    public const COULD_NOT_BE_WRITTEN = 'the_order_could_not_be_written';

    /** The gateway says it took money and not, or not rightly, what for: another amount, another currency, a transaction that settled another payment. */
    public const TAKEN_AND_NOT_CONFIRMED = 'the_gateway_took_money_that_does_not_match_the_payment';

    /** What was paid for is no order -- money for a wallet, what an edited order still owes -- and carrying it out broke off. */
    public const NOT_CARRIED_OUT = 'what_was_paid_for_was_not_carried_out';

    /** Reasons that another attempt does not change, or must not be left to a machine. A person decides. */
    private const FINAL = [
        PaidBasketCannotBeOrderedException::PRODUCT_GONE,
        PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY,
        self::NOTHING_TO_ORDER,
        self::TAKEN_AND_NOT_CONFIRMED,
        self::NOT_CARRIED_OUT,
    ];

    /** Nobody is written to about a payment the shop has long settled with them by hand. */
    private const DAYS_THE_CUSTOMER_IS_TOLD_WITHIN = 2;

    private const MOST_ATTEMPTS = 6;

    /** A fault of a moment has passed by the third attempt, about half an hour after the first; the customer is not written to over one. */
    private const ATTEMPTS_BEFORE_THE_CUSTOMER_IS_TOLD = 3;

    private const FIRST_WAIT_IN_MINUTES = 10;

    private const LONGEST_WAIT_IN_MINUTES = 360;

    private bool $isThere = false;

    public function __construct(private readonly TellsAPayerTheirOrderIsLookedAt $customer)
    {
    }

    public function isReady(): bool
    {
        return $this->isThere = $this->isThere || Schema::hasTable('payment_follow_ups');
    }

    /** Never throws: whoever settles a payment has more to do than to keep this list. */
    public function orderWasNotBuilt(mixed $payment, Throwable|string $why): void
    {
        $this->quietly(function () use ($payment, $why): void {
            // What broke may have come after the orders were written: then they are what stands against the payment.
            if ($this->ordersStandAgainst(payment: $payment)) {
                return;
            }

            $case = $this->rowOf(paymentId: (string) $payment['id']);
            if ($case->state === PaymentFollowUp::CLOSED) {
                return;
            }

            $reason = match (true) {
                is_string($why) => $why,
                $why instanceof PaidBasketCannotBeOrderedException => $why->reason,
                default => self::COULD_NOT_BE_WRITTEN,
            };
            $attempts = $case->build_attempts + 1;
            $isFinal = in_array($reason, self::FINAL, true);
            $case->update([
                'state' => PaymentFollowUp::UNBUILT,
                'reason' => $reason,
                'build_attempts' => $attempts,
                'next_ask_at' => null,
                'next_build_at' => $isFinal || $attempts >= self::MOST_ATTEMPTS ? null : now()->addMinutes($this->waitAfter(attempts: $attempts)),
                'paid_amount' => $payment['payment_amount'] ?? null,
                'currency_code' => $payment['currency_code'] ?? null,
            ]);
            Log::critical('payments.paid_and_no_order', ['payment' => $case->payment_id, 'reason' => $reason, 'attempts' => $attempts]);

            $isTheirOrder = (int) $payment['is_paid'] === 1 && $payment['success_hook'] === HookOfASettledPayment::WRITES_THE_ORDERS;
            $isRecent = now()->subDays(self::DAYS_THE_CUSTOMER_IS_TOLD_WITHIN)->lessThan($payment['created_at']);
            if ($isTheirOrder && $isRecent && ($isFinal || $attempts >= self::ATTEMPTS_BEFORE_THE_CUSTOMER_IS_TOLD)) {
                $this->tellTheCustomer(case: $case, payment: $payment);
            }
        });
    }

    /**
     * What stands against a payment once its orders are written: nothing to do, or orders that cost more than was paid and wait for the administration.
     *
     * @param list<int|string> $orderIds
     */
    public function ordersWereBuilt(mixed $payment, array $orderIds, ?BasketAPaymentStartedWith $basket): void
    {
        $this->quietly(function () use ($payment, $orderIds, $basket): void {
            $orders = DB::table('orders')->whereIn('id', $orderIds)->get(['order_group_id', 'order_amount', 'payment_status']);
            $ordered = $basket?->inTheMoneyCharged(stored: (float) $orders->sum('order_amount'))
                ?? app(WhatWasPaidMatchesTheOrder::class)->chargedFor(orderIds: $orderIds, currencyCode: $payment['currency_code'] ?? null);
            if ($orders->every(static fn (object $order): bool => $order->payment_status === 'paid') || $ordered <= (float) $payment['payment_amount']) {
                $this->close(case: PaymentFollowUp::query()->where('payment_id', $payment['id'])->whereNull('closed_at')->first());

                return;
            }

            $this->rowOf(paymentId: (string) $payment['id'])->update([
                'state' => PaymentFollowUp::SHORT,
                'reason' => null,
                'next_ask_at' => null,
                'next_build_at' => null,
                'order_group_id' => $orders->first()->order_group_id,
                'paid_amount' => $payment['payment_amount'] ?? null,
                'ordered_amount' => $ordered,
                'currency_code' => $payment['currency_code'] ?? null,
            ]);
        });
    }

    /** Looks at the orders as they are now: a case whose orders came, or were paid in full since, is finished. */
    public function ordersStandAgainst(mixed $payment): bool
    {
        $reference = trim((string) ($payment['transaction_id'] ?? ''));
        $orderIds = $reference === '' ? [] : DB::table('orders')->where('transaction_ref', $reference)->pluck('id')->all();
        if ($orderIds === []) {
            return false;
        }

        $this->ordersWereBuilt(
            payment: $payment,
            orderIds: $orderIds,
            basket: BasketAPaymentStartedWith::ofThePayment(additionalData: json_decode((string) $payment['additional_data'], true) ?: []),
        );

        return true;
    }

    /** The gateway was asked and did not say that the money was taken: it is asked again, each time after a longer wait. */
    public function wasAsked(PaymentRequest $payment, ?\DateTimeInterface $nextAskAt): void
    {
        $this->quietly(fn () => $this->rowOf(paymentId: (string) $payment->id)->increment('times_asked', 1, ['next_ask_at' => $nextAskAt]));
    }

    /** @param int|null $by the operator, or null where the case has settled itself */
    public function close(?PaymentFollowUp $case, ?int $by = null, ?string $note = null): void
    {
        $case?->update(['state' => PaymentFollowUp::CLOSED, 'next_ask_at' => null, 'next_build_at' => null, 'closed_at' => now(), 'closed_by' => $by, 'note' => $note]);
    }

    /** Claimed before it is sent, so two runs do not both write. Given back where nothing could be sent, and the list then says the customer was not told. */
    private function tellTheCustomer(PaymentFollowUp $case, mixed $payment): void
    {
        if (PaymentFollowUp::query()->whereKey($case->id)->whereNull('customer_told_at')->update(['customer_told_at' => now()]) !== 1) {
            return;
        }

        if (!$this->customer->tell(payment: $payment)) {
            PaymentFollowUp::query()->whereKey($case->id)->update(['customer_told_at' => null]);
        }
    }

    private function rowOf(string $paymentId): PaymentFollowUp
    {
        try {
            return PaymentFollowUp::query()->where('payment_id', $paymentId)->first()
                ?? PaymentFollowUp::query()->create(['payment_id' => $paymentId, 'state' => PaymentFollowUp::ASKING])->refresh();
        } catch (UniqueConstraintViolationException) {
            // Two answers of one gateway at the same moment.
            return PaymentFollowUp::query()->where('payment_id', $paymentId)->firstOrFail();
        }
    }

    private function waitAfter(int $attempts): int
    {
        return min(self::FIRST_WAIT_IN_MINUTES * 2 ** ($attempts - 1), self::LONGEST_WAIT_IN_MINUTES);
    }

    private function quietly(callable $write): void
    {
        try {
            if ($this->isReady()) {
                $write();
            }
        } catch (Throwable $failure) {
            report($failure);
        }
    }
}
