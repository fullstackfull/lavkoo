<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\CancellationReturn;
use App\Models\MoneyNotHandedOver;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentRequest;
use App\Models\RefundRequest;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Panel\WordsOfPaying;
use App\Services\Refund\GivenBack;
use App\Services\Refund\MoneyGivenAnotherWay;
use App\Services\Refund\MoneyOwedAfterACancellation;
use App\Services\Refund\ThePaymentsCannotGiveThisBack;
use App\Services\Refund\WhatACancellationGaveBack;
use App\Services\Refund\WhatAnOrderGaveBack;
use App\Services\Refund\WhatAnOrderStillHolds;
use App\Services\Storefront\RefundPayout;
use Closure;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money the administration decided to give back of an order that was paid through the engine: it goes back through the account that took it.
 *
 * It is asked before the decision is written down and outside its transaction, and {@see WhatBecameOfARefund::isDone()} says whether it may be. One
 * decision has one name, so two presses and two people make one refund. Asked again it reads what became of that one; only after a refusal is there a
 * new one. What no gateway can do is left for a person ({@see \App\Services\Payments\Panel\RefundsForAPerson}), and once that person closed it the
 * decision can be written down.
 *
 * An order that was not paid through the engine is answered null, and the desk goes on as it always did.
 */
final class RefundsAtTheDesk
{
    /** What the gateway cannot do and a person can. Any other refusal is for whoever asked. */
    private const FOR_A_PERSON = [
        'this_gateway_gives_money_back_on_its_own_site_only',
        'money_paid_this_way_does_not_go_back_through_the_gateway',
        'giving_back_is_switched_off_for_this_way_to_pay',
        'a_payment_needs_keys_this_account_does_not_hold',
        'this_gateway_gives_back_the_whole_payment_only',
    ];

    /** Two amounts that were counted in two currencies may differ by this much and be the same. */
    private const ROUNDING = 0.01;

    public function __construct(
        private readonly GivesMoneyBack $money,
        private readonly RefundPayout $payout,
        private readonly EngineTables $tables,
        private readonly BnplMode $payLater,
        private readonly WhatACancellationGaveBack $onCancellation,
    ) {
    }

    /**
     * @param string|int|float $stored in the amounts the order is stored in
     * @return WhatBecameOfARefund|null null where none of the order's money came through the engine
     */
    public function giveBack(GivenBack $what, ?Order $order, string|int|float $stored, ?int $by): ?WhatBecameOfARefund
    {
        $attempts = $this->thatTookTheMoneyOf(order: $order);
        if ($attempts->isEmpty()) {
            return null;
        }

        $said = $this->of(what: $what, attempts: $attempts);
        $open = $this->notRefused(refunds: $said)->keyBy('attempt_id');
        try {
            $shares = $attempts->every(static fn (PaymentAttempt $attempt): bool => $open->has($attempt->id))
                ? []
                : $this->sharesOf(what: $what, order: $order, attempts: $attempts, stored: $stored);
        } catch (ThePaymentsCannotGiveThisBack $refusal) {
            return WhatBecameOfARefund::refused(inWords: $refusal->getMessage());
        }
        if ($shares === null) {
            return WhatBecameOfARefund::refused(inWords: translate('it_cannot_be_told_what_part_of_the_payment_this_refund_is_so_nothing_was_sent'));
        }

        $refunds = [];
        foreach ($attempts as $attempt) {
            $before = $open->get($attempt->id);
            $amount = $before?->amount ?? $shares[$attempt->id] ?? null;
            if ($amount === null) {
                continue;
            }
            try {
                $refunds[] = $before === null || $before->state === RefundState::ASKED
                    ? $this->ask(what: $what, attempt: $attempt, amount: (string) $amount, name: $before?->asked_as ?? $this->newNameOf(what: $what, before: $said->where('attempt_id', $attempt->id)), order: $order, by: $by)
                    : $this->money->read(refund: $before);
            } catch (DomainException $refusal) {
                return WhatBecameOfARefund::refused(inWords: WordsOfPaying::named($refusal->getMessage()));
            }
        }

        return $refunds === []
            ? WhatBecameOfARefund::refused(inWords: translate('this_is_more_than_what_is_left_to_give_back'))
            : new WhatBecameOfARefund(refunds: $refunds);
    }

    /** What is known of it without asking anybody, for a page. Null where nothing was sent for it. */
    public function toldOf(GivenBack $what, ?Order $order): ?WhatBecameOfARefund
    {
        $last = $this->of(what: $what, attempts: $this->thatTookTheMoneyOf(order: $order))->keyBy('attempt_id')->values()->all();

        return $last === [] ? null : new WhatBecameOfARefund(refunds: $last);
    }

    /**
     * Whether money went out for this decision, or may have, or a person was asked to send it: then no other way may be chosen for it and it cannot be
     * refused any more.
     *
     * Made before the transaction that writes the decision down and called in it, once the decision is locked. In there it reads only what it locks, so
     * it does not fix what the rest of that transaction can see.
     *
     * @return Closure(): bool
     */
    public function isOnItsWay(GivenBack $what, ?Order $order): Closure
    {
        $attempts = $this->thatTookTheMoneyOf(order: $order);

        return fn (): bool => $this->notRefused(refunds: $this->of(what: $what, attempts: $attempts, locks: DB::transactionLevel() > 0))->isNotEmpty();
    }

    /**
     * What the gateways were asked to send back of this order's payments besides this decision, written down already or not. Null where nothing was, and
     * where it was in two currencies.
     *
     * @return array{amount: float, currency: string}|null
     */
    public function askedBackBeside(GivenBack $what, ?Order $order): ?array
    {
        $attempts = $this->thatTookTheMoneyOf(order: $order);
        $sent = $attempts->isEmpty() ? collect() : PaymentAttemptRefund::query()->whereIn('attempt_id', $attempts->pluck('id'))
            ->whereNotIn('state', [RefundState::REFUSED, RefundState::CLAIMED])->where('asked_as', 'not like', $this->nameOf(what: $what) . '%')->get();

        return $sent->pluck('currency')->unique()->count() === 1
            ? ['amount' => (float) $sent->sum('amount'), 'currency' => (string) $sent->first()->currency]
            : null;
    }

    /**
     * Whether giving this back in another way would come to more than the customer paid, because a gateway was asked for some of it and no decision about
     * the order says so yet: from the page of the payment, or by another decision whose answer is not known. Nothing is refused where no gateway was asked.
     *
     * Called in the transaction that pays, once the order is held.
     *
     * @param float $stored in the amounts the order is stored in
     * @param bool $isWrittenDown whether the order is counted without it already, as it is once the desk has claimed its request
     */
    public function isMoreThanIsLeft(GivenBack $what, ?Order $order, float $stored, bool $isWrittenDown): bool
    {
        $sent = $stored > 0.0 ? $this->sentAndNotWrittenDown(what: $what, order: $order) : 0.0;
        if ($sent <= 0.0 && $stored > 0.0 && $order !== null) {
            return $this->isMoreThanAGatewayOfItsOwnLeft(order: $order, stored: $isWrittenDown ? 0.0 : $stored);
        }
        if ($sent <= 0.0) {
            return false;
        }
        try {
            $worth = $this->payout->wouldTake(what: $what, order: $order, stored: $stored, by: WhatAnOrderGaveBack::INTO_THE_WALLET);
        } catch (ThePaymentsCannotGiveThisBack) {
            return true;
        }
        if ((float) ($worth['amount'] ?? 0) <= 0.0) {
            return true;
        }
        $holds = WhatAnOrderStillHolds::of($order)->inAll + $this->decidedAndNotNamed(order: $order) - ($isWrittenDown ? 0.0 : $stored);

        return $sent - $holds * ((float) $worth['amount'] / $stored) > self::ROUNDING;
    }

    /**
     * What the gateways sent, or may have sent, of this order besides this decision and no decision says yet, in the amounts the order is stored in.
     */
    public function sentBeside(GivenBack $what, Order $order): float
    {
        $sent = $this->sentAndNotWrittenDown(what: $what, order: $order) + $this->sentByAGatewayOfItsOwn(order: $order);

        return $sent <= 0.0 ? 0.0 : max(0.0, $sent * $this->storedForOneOfThePayment(order: $order) - $this->decidedAndNotNamed(order: $order));
    }

    /** The gateways with a page of their own ({@see WhatAnOrderGaveBack::sentByAGatewayOfItsOwn()}). While refunds are recorded payment by payment that record judges it. */
    private function isMoreThanAGatewayOfItsOwnLeft(Order $order, float $stored): bool
    {
        $sent = $this->payout->isEnabled() ? 0.0 : $this->sentByAGatewayOfItsOwn(order: $order);

        return $sent > 0.0 && $sent * $this->storedForOneOfThePayment(order: $order) + $stored - WhatAnOrderStillHolds::of($order)->inAll - $this->decidedAndNotNamed(order: $order) > self::ROUNDING;
    }

    private function sentByAGatewayOfItsOwn(Order $order): float
    {
        if (blank($order->transaction_ref) || !($this->tables->has('myfatoorah_refunds') || ($this->payLater->isOn() && $this->tables->has('bnpl_attempt_operations')))) {
            return 0.0;
        }
        $paidWith = PaymentRequest::query()->where(['transaction_id' => $order->transaction_ref, 'is_paid' => 1])->pluck('id')->all();
        // Switched off, paying later does not exist and none of its tables is read.
        $sent = WhatAnOrderGaveBack::sentByAGatewayOfItsOwn($paidWith, withPromises: $this->payLater->isOn())->filter(static fn (object $refund): bool => $refund->order_id === null || (int) $refund->order_id === (int) $order->id);
        $written = $sent->isEmpty() ? collect() : RefundRequest::query()->withoutGlobalScopes()->whereIn('id', $sent->pluck('refund_request_id')->filter())->where('status', 'refunded')->pluck('id');

        return (float) $sent->whereNotIn('refund_request_id', $written->all())->sum('amount');
    }

    /** Nothing where it cannot be told. */
    private function storedForOneOfThePayment(Order $order): float
    {
        $paid = (float) PaymentRequest::query()->where(['transaction_id' => $order->transaction_ref, 'is_paid' => 1])->value('payment_amount');
        $charged = DB::table('orders')->where('transaction_ref', $order->transaction_ref)->get()->sum(static fn (object $one): float => WhatAnOrderStillHolds::chargedFor((array) $one)->toFloat());

        return blank($order->transaction_ref) || $paid <= 0.0 ? 0.0 : $charged / $paid;
    }

    /**
     * What is out of the order already and may be the very money a gateway sent without naming it: what an edit gave back by hand, whose screens have no other
     * word for the gateway, and what the desk gave back in cash until a person said that nobody had handed it over ({@see MoneyGivenAnotherWay}).
     */
    private function decidedAndNotNamed(Order $order): float
    {
        $byHand = WhatAnOrderGaveBack::returnsGivenBack(edits: WhatAnOrderGaveBack::editsOf([$order->id]), by: [WhatAnOrderGaveBack::BY_HAND])->toFloat();
        if (!$this->tables->has('money_not_handed_over')) {
            return $byHand;
        }
        $corrected = MoneyNotHandedOver::query()->where(['order_id' => $order->id, 'source_type' => GivenBack::BY_THE_DESK])->get(['source_id', 'amount']);
        $paidWith = $corrected->isEmpty() ? [] : PaymentRequest::query()->where(['transaction_id' => $order->transaction_ref, 'is_paid' => 1])->pluck('id')->all();
        $named = WhatAnOrderGaveBack::sentThroughAGateway($paidWith)->pluck('refund_request_id')->filter()->all();

        return $byHand + (float) $corrected->whereNotIn('source_id', $named)->sum('amount');
    }

    /** In the currency of the payment. What waits for a person to send it counts as sent. */
    private function sentAndNotWrittenDown(GivenBack $what, ?Order $order): float
    {
        $attempts = $this->thatTookTheMoneyOf(order: $order);
        if ($attempts->isEmpty()) {
            return 0.0;
        }
        $sent = PaymentAttemptRefund::query()->whereIn('attempt_id', $attempts->pluck('id'))->where('state', '!=', RefundState::REFUSED)
            ->where('asked_as', 'not like', $this->nameOf(what: $what) . '%')
            ->where(static fn ($refunds) => $refunds->whereNull('order_id')->orWhere('order_id', $order->id))
            ->when(DB::transactionLevel() > 0, static fn ($refunds) => $refunds->lockForUpdate())->get();
        $written = RefundRequest::query()->withoutGlobalScopes()->whereIn('id', $sent->pluck('refund_request_id')->filter())->where('status', 'refunded')->pluck('id');

        return (float) $sent->whereNotIn('refund_request_id', $written->all())->sum('amount');
    }

    public function wasPaidHere(?Order $order): bool
    {
        return $this->thatTookTheMoneyOf(order: $order)->isNotEmpty();
    }

    /**
     * A shop decides about its goods and has no way to the gateway: where the money is the platform's to send, only the platform says that it went, and a
     * shop refuses nothing that is on its way.
     */
    public function isThePlatformsToSend(RefundRequest $refund, string $status): bool
    {
        $order = Order::withoutGlobalScopes()->find($refund->order_id);

        return $status === 'refunded'
            ? $this->wasPaidHere(order: $order)
            : $this->notRefused(refunds: $this->of(what: GivenBack::byTheDesk(refundRequestId: $refund->id), attempts: $this->thatTookTheMoneyOf(order: $order)))->isNotEmpty();
    }

    private function ask(GivenBack $what, PaymentAttempt $attempt, string $amount, string $name, Order $order, ?int $by): PaymentAttemptRefund
    {
        $asked = new RefundAsked(
            attempt: $attempt,
            amount: $amount,
            askedAs: $name,
            by: $by,
            orderId: (int) $order->id,
            refundRequestId: $what->type === GivenBack::BY_THE_DESK ? $what->id : null,
            isStillDue: fn () => $this->refuseWhatWasGivenAnotherWay(what: $what, order: $order),
        );
        try {
            return $this->money->ask(asked: $asked);
        } catch (AmountNotExact) {
            return $this->money->claim(asked: $asked);
        } catch (DomainException $refusal) {
            return in_array($refusal->getMessage(), self::FOR_A_PERSON, true) ? $this->money->claim(asked: $asked) : throw $refusal;
        }
    }

    /** Holds the decision itself, so that of two people who give it back in two ways at one moment the second finds the first. */
    private function refuseWhatWasGivenAnotherWay(GivenBack $what, Order $order): void
    {
        $isDue = $what->type === GivenBack::BY_THE_DESK
            ? RefundRequest::query()->withoutGlobalScopes()->whereKey($what->id)->lockForUpdate()->first(['id', 'status'])?->status !== 'refunded'
                && $this->onCancellation->forTheOrderHeld(orderId: $order->id) === null
            : DB::table('orders')->where('id', $what->id)->lockForUpdate()->value('id') !== null && CancellationReturn::query()->where('order_id', $what->id)->where('way', '!=', MoneyOwedAfterACancellation::NOT_HANDED_OVER)->doesntExist();
        if (!$isDue) {
            throw new DomainException('this_money_was_given_back_already');
        }
    }

    /**
     * @param Collection<int, PaymentAttempt> $attempts
     * @return array<string, string>|null what comes out of each of them, in its own currency; null where that cannot be told
     */
    private function sharesOf(GivenBack $what, Order $order, Collection $attempts, string|int|float $stored): ?array
    {
        $payout = $this->payout->wouldTake(what: $what, order: $order, stored: $stored, by: WhatAnOrderGaveBack::DIGITALLY_PAID);
        if ($payout === null) {
            return null;
        }

        $shares = [];
        foreach ($attempts as $attempt) {
            $share = $this->payout->outOf(paymentId: (string) $attempt->payment_request_id, payout: $payout);
            if ($share === null || (float) $share['amount'] <= 0.0) {
                continue;
            }
            if (strcasecmp((string) $share['currency'], (string) $attempt->currency) !== 0) {
                return null;
            }
            $shares[$attempt->id] = $share['amount'];
        }

        return $shares;
    }

    /** @return Collection<int, PaymentAttempt> the oldest first, one for each payment */
    private function thatTookTheMoneyOf(?Order $order): Collection
    {
        if ($order === null || !$this->tables->has('payment_attempts', 'payment_attempt_refunds')) {
            return collect();
        }

        $paidWith = blank($order->transaction_ref) ? [] : PaymentRequest::query()->where(['transaction_id' => $order->transaction_ref, 'is_paid' => 1])->pluck('id')->all();
        $paidWith = array_unique([...$paidWith, ...$this->payout->gatewayPaymentsOf(orderId: $order->id)]);

        return $paidWith === [] ? collect() : PaymentAttempt::query()
            ->whereIn('payment_request_id', $paidWith)->where('state', PaymentState::COLLECTED)
            ->orderBy('collected_at')->orderBy('id')->get()->unique('payment_request_id')->values();
    }

    /**
     * @param Collection<int, PaymentAttempt> $attempts
     * @return Collection<int, PaymentAttemptRefund> the oldest first
     */
    private function of(GivenBack $what, Collection $attempts, bool $locks = false): Collection
    {
        return $attempts->isEmpty() ? collect() : PaymentAttemptRefund::query()
            ->whereIn('attempt_id', $attempts->pluck('id'))->where('asked_as', 'like', $this->nameOf(what: $what) . '%')
            ->when($locks, static fn ($refunds) => $refunds->lockForUpdate())
            ->get()->sortBy(static fn (PaymentAttemptRefund $refund): int => (int) substr(strrchr($refund->asked_as, '-'), 1))->values();
    }

    /** @param Collection<int, PaymentAttemptRefund> $refunds */
    private function notRefused(Collection $refunds): Collection
    {
        return $refunds->reject(static fn (PaymentAttemptRefund $refund): bool => $refund->state === RefundState::REFUSED);
    }

    /** @param Collection<int, PaymentAttemptRefund> $before */
    private function newNameOf(GivenBack $what, Collection $before): string
    {
        return $this->nameOf(what: $what) . ($before->count() + 1);
    }

    private function nameOf(GivenBack $what): string
    {
        return $what->type . '-' . $what->id . '-';
    }
}
