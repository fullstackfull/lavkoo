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
 * whichever way the news of it came, so the customer is told once and an attempt is counted once. A second transaction for the same payment has a row
 * of its own beside it, and only a person closes that one.
 *
 * Until its migration has run nothing is written, and a settlement behaves as it did before there was a register.
 */
#[Singleton]
final class PaymentFollowUps
{
    /** Nothing was kept with the payment, and the basket holds nothing any more. */
    public const NOTHING_TO_ORDER = 'nothing_was_left_to_order';

    /** Nothing was kept with the payment, and what the customer has in the basket by now is not known to be what was paid for. */
    public const BASKET_NOT_KEPT = 'the_basket_that_was_paid_for_was_not_kept';

    /** Writing the order broke off. What broke is in the log, under the payment's id. */
    public const COULD_NOT_BE_WRITTEN = 'the_order_could_not_be_written';

    /** The gateway says it took money and not, or not rightly, what for: another amount, another currency, a transaction that settled another payment. */
    public const TAKEN_AND_NOT_CONFIRMED = 'the_gateway_took_money_that_does_not_match_the_payment';

    /** What was paid for is no order -- money for a wallet, what an edited order still owes -- and carrying it out broke off. */
    public const NOT_CARRIED_OUT = 'what_was_paid_for_was_not_carried_out';

    /** Another payment for the same basket or order had already been taken. */
    public const PAID_FOR_ALREADY = 'the_same_thing_had_already_been_paid_for';

    /** The money came after the order was cancelled. */
    public const ORDER_WAS_CANCELLED = 'the_order_had_been_cancelled_before_the_money_came';

    /** The money came after the goods were let go of. Nothing is sent before a person looked. */
    public const NO_LONGER_HELD = 'the_goods_were_no_longer_held_when_the_money_came';

    /** The gateway's answer could not be compared with the payment. Whether money was taken is not known. */
    public const ANSWER_TO_BE_READ = 'the_gateway_gave_an_answer_a_person_has_to_read';

    /** The money came after a person had ended the attempt. The customer may have paid another way since. */
    public const ENDED_BY_A_PERSON = 'the_money_came_after_this_payment_was_ended_by_hand';

    /** No money came. The order was cancelled, and what the customer was given to pay with could not be ended. */
    public const STILL_OPEN_AT_THE_GATEWAY = 'the_order_was_cancelled_and_its_payment_is_still_open_at_the_gateway';

    /** Two people said that the money is not the money of this payment. It is the reason of a closed case only. */
    public const NOT_ITS_MONEY = 'two_people_said_it_is_not_the_money_of_this_payment';

    /** Reasons that another attempt does not change, or must not be left to a machine. A person decides. */
    private const FINAL = [
        PaidBasketCannotBeOrderedException::PRODUCT_GONE,
        PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY,
        self::NOTHING_TO_ORDER,
        self::BASKET_NOT_KEPT,
        self::TAKEN_AND_NOT_CONFIRMED,
        self::NOT_CARRIED_OUT,
        self::PAID_FOR_ALREADY,
        self::ORDER_WAS_CANCELLED,
        self::NO_LONGER_HELD,
        self::ANSWER_TO_BE_READ,
        self::ENDED_BY_A_PERSON,
        self::STILL_OPEN_AT_THE_GATEWAY,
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
            if (HookOfASettledPayment::writesTheOrdersOf(payment: $payment) && $this->ordersStandAgainst(payment: $payment)) {
                return;
            }

            $case = $this->rowOf(paymentId: (string) $payment['id']);
            $reason = match (true) {
                is_string($why) => $why,
                $why instanceof PaidBasketCannotBeOrderedException => $why->reason,
                default => self::COULD_NOT_BE_WRITTEN,
            };
            if ($case->state === PaymentFollowUp::CLOSED && !$case->wasClosedBeforeTheMoney()) {
                return;
            }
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

            $isTheirOrder = (int) $payment['is_paid'] === 1 && HookOfASettledPayment::writesTheOrdersOf(payment: $payment);
            if ($isTheirOrder && $this->isNews(payment: $payment) && ($isFinal || $attempts >= self::ATTEMPTS_BEFORE_THE_CUSTOMER_IS_TOLD)) {
                $this->tellTheCustomer(case: $case, payment: $payment);
            }
        });
    }

    /**
     * What stands against a payment once its orders are written: nothing to do, orders that cost more than was paid and wait for the administration, or
     * orders that cost less, which are paid and leave the rest with the shop.
     *
     * @param list<int|string> $orderIds
     * @param bool $areNew whether they were written by this settlement: an order that costs less by now was changed since, and that is no money too much
     */
    public function ordersWereBuilt(mixed $payment, array $orderIds, ?BasketAPaymentStartedWith $basket, bool $areNew = true): void
    {
        $this->quietly(function () use ($payment, $orderIds, $basket, $areNew): void {
            $known = $this->caseOf(paymentId: (string) $payment['id']);
            if (in_array($known?->state, [PaymentFollowUp::CLOSED, PaymentFollowUp::OVER], true) && !$known->wasClosedBeforeTheMoney()) {
                return;
            }

            $orders = DB::table('orders')->whereIn('id', $orderIds)->get(['order_group_id', 'order_amount', 'payment_status']);
            $ordered = $basket?->inTheMoneyCharged(stored: (float) $orders->sum('order_amount'))
                ?? app(WhatWasPaidMatchesTheOrder::class)->chargedFor(orderIds: $orderIds, currencyCode: $payment['currency_code'] ?? null);
            $isPaid = $orders->every(static fn (object $order): bool => $order->payment_status === 'paid') || $ordered <= (float) $payment['payment_amount'];
            $isTooMuch = $isPaid && $areNew && app(WhatWasPaidMatchesTheOrder::class)->isTooMuch(paid: (float) $payment['payment_amount'], ordered: $ordered);
            if ($isPaid && !$isTooMuch) {
                $this->close(case: $known);

                return;
            }

            $case = $this->rowOf(paymentId: (string) $payment['id']);
            $case->update([
                'state' => $isTooMuch ? PaymentFollowUp::OVER : PaymentFollowUp::SHORT,
                'reason' => null,
                'next_ask_at' => null,
                'next_build_at' => null,
                'order_group_id' => $orders->first()->order_group_id,
                'paid_amount' => $payment['payment_amount'] ?? null,
                'ordered_amount' => $ordered,
                'currency_code' => $payment['currency_code'] ?? null,
            ]);
            if (!$isTooMuch && $this->isNews(payment: $payment)) {
                $this->tellTheCustomer(case: $case, payment: $payment);
            }
        });
    }

    /** Written once for each further transaction, however often the gateway repeats the news. */
    public function wasPaidTwice(PaymentRequest $payment, string $reference, float|string|null $amount, ?string $currency): void
    {
        $this->quietly(static fn () => PaymentFollowUp::query()->createOrFirst(['payment_id' => (string) $payment->id, 'second_reference' => $reference], [
            'state' => PaymentFollowUp::TWICE,
            'order_group_id' => DB::table('orders')->where('transaction_ref', (string) $payment->transaction_id)->first()->order_group_id ?? null,
            'paid_amount' => $payment->payment_amount,
            'currency_code' => $payment->currency_code,
            'second_amount' => $amount,
            'second_currency' => $currency,
        ]));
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
            areNew: false,
        );

        return true;
    }

    /** Money for a wallet, or for what an edited order still owed, is where it belongs: nothing is left to do. */
    public function closeWhatIsCarriedOut(PaymentRequest $payment): void
    {
        $this->quietly(function () use ($payment): void {
            $case = $this->caseOf(paymentId: (string) $payment->id);
            $this->close(case: $case?->isOpen() ? $case : null);
        });
    }

    /** A person is about to settle it. Whoever closed its case before closed the question, so what comes of the money may open it again. */
    public function mayBeOpenedByItsMoney(PaymentRequest $payment): void
    {
        $this->quietly(fn () => PaymentFollowUp::query()->ofPayments()->where(['payment_id' => (string) $payment->id, 'state' => PaymentFollowUp::CLOSED])
            ->update(['reason' => self::ANSWER_TO_BE_READ]));
    }

    /** What comes after that is another matter, so the case can be opened again. */
    public function closeWhatIsNotItsMoney(PaymentRequest $payment): void
    {
        $this->quietly(function () use ($payment): void {
            $case = $this->caseOf(paymentId: (string) $payment->id);
            $case?->update(['reason' => self::NOT_ITS_MONEY]);
            $this->close(case: $case);
        });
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

    /** Whether the money came lately. A payment is touched when it is settled, so one that was found paid days after its start is news as well. */
    private function isNews(mixed $payment): bool
    {
        return now()->subDays(self::DAYS_THE_CUSTOMER_IS_TOLD_WITHIN)->lessThan($payment['updated_at'] ?? $payment['created_at']);
    }

    private function caseOf(string $paymentId): ?PaymentFollowUp
    {
        return PaymentFollowUp::query()->ofPayments()->where('payment_id', $paymentId)->first();
    }

    private function rowOf(string $paymentId): PaymentFollowUp
    {
        try {
            return $this->caseOf(paymentId: $paymentId) ?? PaymentFollowUp::query()->create(['payment_id' => $paymentId, 'state' => PaymentFollowUp::ASKING])->refresh();
        } catch (UniqueConstraintViolationException) {
            // Two answers of one gateway at the same moment.
            return PaymentFollowUp::query()->ofPayments()->where('payment_id', $paymentId)->firstOrFail();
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
