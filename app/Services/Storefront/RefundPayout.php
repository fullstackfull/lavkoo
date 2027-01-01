<?php

namespace App\Services\Storefront;

use App\Services\Money\DecimalAmount;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\OrderPaymentAccount;
use App\Services\Refund\GivenBack;
use App\Services\Refund\HeldPayment;
use App\Services\Refund\ThePaymentsCannotGiveThisBack;
use App\Services\Refund\WhatAnOrderGaveBack;
use App\Services\Refund\WhatEachPaymentStillHolds;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Schema;

/**
 * D1-10, criteria 3, 4 and 6: what a return gives back, and through which merchant account, worked out from the payments the customer actually made.
 *
 * The stored amount of a refund, converted at the rate of the day it is paid out (`usdToDefaultCurrency`), is not what was paid: a sale made when the
 * riyal stood at 3.75 and refunded when it stands at 3.00 gives the buyer back 300 of a 375 payment. A refund follows the original payment, with no loss
 * and no duplication, so this answers the other figure: the share of the money that was TAKEN, in the currency it was taken in, together with the
 * merchant account and the company that took it (App\Services\Payments\OrderPaymentAccount). The rate of the day is not an input to either.
 *
 * What was taken, and for how much of the order, is what App\Services\Payments\WhatAPaymentCovered wrote down when the payment came in, and what has
 * come back since is App\Services\Refund\WhatEachPaymentStillHolds's to say. So an order that was edited since, or paid twice, is answered as well, and
 * the refund desk, the return of an edit and a cancellation give back out of one account. An order paid before that record existed has none, and none is
 * made up for it: a refund of one is worked out from the one payment the order speaks of today (App\Services\Storefront\RefundFromOriginalPayment), and
 * the return of an edit of one keeps the figure it has always had.
 *
 * It is the only place in the application that reaches the computation, and it answers NOTHING at all while `gcc.storefronts.refunds.from_original_payment`
 * is off, which it is by default: no statement is issued, no table is asked for, and every caller falls back to exactly the figure it used before.
 *
 * `shareOfTheOriginalPayment()` is the same figure without the switches, for the one refund that leaves no such decision: an order that was paid later is
 * given back through the promise that paid for it (App\Services\Payments\Bnpl\BnplOrderDesk), which can only be asked for money of its own currency.
 * While they are off it is worked out as it was before the record existed.
 *
 * While it is on, an order with no original payment to work from — a cash-on-delivery order, a payment that was never marked paid, a payment that belongs
 * to another market's order or paid for orders of two companies — answers null as well, unless the order recorded its own currency and rate, so the flow
 * does what it always did rather than guess.
 *
 * It also answers nothing while per-company payment accounts are off (`gcc.storefronts.payment_accounts.enabled`). The two switches move together on
 * purpose: what D1-10 asks for is a refund that returns what was paid THROUGH THE MERCHANT ACCOUNT THAT TOOK IT, and a platform that records no merchant
 * account at all would otherwise get the money half of that with no record of whose account the money belongs to. Where accounts are on but a particular
 * payment carries no stamp — every payment taken before the switch was thrown — the money is still worked out from that payment and no account is named;
 * whether that is right is the owner's decision and it is recorded, not taken here.
 */
#[Singleton]
final class RefundPayout
{
    public const SETTING = 'gcc.storefronts.refunds.from_original_payment';

    private const AMOUNT_COLUMN = 'original_payment_amount';

    private const CURRENCY_COLUMN = 'original_payment_currency';

    /** Every digit an amount of the platform is kept with. */
    private const PLACES = 20;

    /** @var array<string, bool> */
    private array $tableHasColumn = [];

    public function __construct(
        private readonly RefundFromOriginalPayment $computation,
        private readonly WhatEachPaymentStillHolds $held,
        private readonly OrderPaymentAccount $paymentAccount,
        private readonly GatewayAccountRegistry $accounts,
    ) {
    }

    /** Both switches, in this order: the payout one is read first so that a shop with it off issues no statement and asks no question at all. */
    public function isEnabled(): bool
    {
        return (bool) config(self::SETTING, false) && $this->accounts->isEnabled();
    }

    /**
     * What this refund gives back of the original payment, and the account that took it. One that has been taken out of the payments already answers what
     * was taken.
     *
     * `currency`, `amount` and `paid` are null for a refund that comes out of payments of two currencies, because those are never added; `parts` says
     * what comes out of each.
     *
     * @param object|array<string, mixed>|null $order the order being refunded, with its amount, its transaction reference and its recorded currency
     * @param object|array<string, mixed>|null $refund the refund request, with the amount it is for and the order it belongs to
     *
     * @return array{currency: ?string, amount: ?string, paid: ?string, basis: string, transaction: ?string, capped: bool,
     *     account_id: ?int, company_id: ?int, parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null
     */
    public function forRefund(object|array|null $order, object|array|null $refund): ?array
    {
        return $this->isEnabled() ? $this->shareOfTheOriginalPayment(order: $order, refund: $refund) : null;
    }

    /**
     * The same statement whatever the switches say; who may ask for it that way, and why, is in the class comment.
     *
     * @param object|array<string, mixed>|null $order
     * @param object|array<string, mixed>|null $refund
     *
     * @return array{currency: ?string, amount: ?string, paid: ?string, basis: string, transaction: ?string, capped: bool,
     *     account_id: ?int, company_id: ?int, parts?: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null
     */
    public function shareOfTheOriginalPayment(object|array|null $order, object|array|null $refund): ?array
    {
        if ($order === null || $refund === null) {
            return null;
        }

        $amount = data_get($refund, 'amount');

        if (!is_numeric($amount) || (float) $amount < 0) {
            return null;
        }

        return $this->isEnabled()
            ? $this->outOfThePayments(what: $this->nameOf($refund), order: $order, stored: $amount)
            : $this->beforeTheRecord(order: $order, refund: $refund);
    }

    /**
     * What a refund would give back of the payments that recorded what they covered, whatever the switches say: for a reader who is shown it and pays
     * nothing. Null where the record does not answer for the order.
     *
     * @param object|array<string, mixed> $order
     * @param object|array<string, mixed> $refund
     *
     * @return array{currency: ?string, amount: ?string, paid: ?string, basis: string, transaction: ?string, capped: bool,
     *     account_id: ?int, company_id: ?int, parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null
     */
    public function onTheRecord(object|array $order, object|array $refund): ?array
    {
        $what = $this->nameOf($refund);
        $payments = $this->held->of(orderId: data_get($order, 'id'), beside: $what);

        return $payments === null ? null : $this->statement(order: $order, payments: $payments, what: $what, stored: data_get($refund, 'amount'));
    }

    /**
     * What a return that is being made gives back of the order's payments, taken out of them and written down.
     *
     * For the refund desk and the return of an edit, in the transaction that gives the money back and directly after its claim. Whatever gives money of
     * the same order back at the same moment waits here, and then finds this one counted. A credit the wallet refuses has to take the whole of that
     * transaction with it. Null while this is off, and for the return of an edit the record does not answer for.
     *
     * @param object|array<string, mixed> $order
     * @param string $by the way the person who gives it back chose, in the words of its screen ({@see WhatAnOrderGaveBack})
     *
     * @return array{parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null
     *
     * @throws ThePaymentsCannotGiveThisBack when it cannot be given back that way, and then the whole decision is taken back with it
     */
    public function take(GivenBack $what, object|array $order, string|int|float $stored, string $by): ?array
    {
        $this->hold(data_get($order, 'id'));
        $payments = $this->isEnabled() ? $this->paymentsOf(what: $what, order: $order) : null;

        if ($payments === null) {
            return null;
        }

        $payout = $this->statement(order: $order, payments: $payments, what: $what, stored: $stored, by: $by);
        $refusal = $this->held->whyNot(payments: $payments, stored: $this->exact($stored), parts: $payout['parts'], by: $by);

        if ($refusal !== null) {
            throw $refusal;
        }

        $this->record(what: $what, order: $order, payout: $payout);

        return $payout;
    }

    /**
     * What {@see take()} would take for it, with nothing held and nothing written: for money that has to be sent before it may be written down. While this is
     * off it is the share of the one payment the order speaks of.
     *
     * @param object|array<string, mixed> $order
     *
     * @return array<string, mixed>|null
     *
     * @throws ThePaymentsCannotGiveThisBack as {@see take()} does
     */
    public function wouldTake(GivenBack $what, object|array $order, string|int|float $stored, string $by): ?array
    {
        if (!$this->isEnabled()) {
            return $this->beforeTheRecord(order: $order, refund: [
                'id' => $what->type === GivenBack::BY_THE_DESK ? $what->id : null,
                'order_id' => data_get($order, 'id'),
                'amount' => $stored,
            ]);
        }
        $payments = $this->paymentsOf(what: $what, order: $order);
        if ($payments === null) {
            return null;
        }
        $payout = $this->statement(order: $order, payments: $payments, what: $what, stored: $stored, by: $by);
        $refusal = $this->held->whyNot(payments: $payments, stored: $this->exact($stored), parts: $payout['parts'], by: $by);

        return $refusal === null ? $payout : throw $refusal;
    }

    /** @return list<string> ids of the `payment_requests` that recorded that they paid for this order; none while this is off */
    public function gatewayPaymentsOf(int|string $orderId): array
    {
        return $this->isEnabled() ? $this->held->gatewayPaymentsOf(orderId: $orderId) ?? [] : [];
    }

    /**
     * What cancelling an order gives its customer's wallet back: all that its payments still hold, or all that the wallet's do where the rule in force
     * gives back no more. {@see record()} writes it down once the wallet has taken it.
     *
     * @param object|array<string, mixed> $order
     * @param Closure(): float $storedToday the stored amount the rule gives back of an order the record does not answer for
     *
     * @return array{parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null
     */
    public function onCancellation(object|array $order, bool $onlyTheWallets, Closure $storedToday): ?array
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $what = GivenBack::onCancellation(data_get($order, 'id'));
        $payments = $this->held->of(orderId: $what->id);

        if ($payments === null) {
            return $this->outOfThePayments(what: $what, order: $order, stored: $storedToday());
        }

        $payments = array_values(array_filter($payments, static fn (HeldPayment $payment): bool => !$onlyTheWallets || $payment->isTheWallets()));
        $left = Money::sum(array_map(static fn (HeldPayment $payment): Money => $payment->room(), $payments));

        return $this->statement(order: $order, payments: $payments, what: $what, stored: $left->toScale(self::PLACES));
    }

    /** Makes whoever gives money of the same order back at the same moment wait. {@see WhatEachPaymentStillHolds::hold()} says when to call it. */
    public function hold(int|string $orderId): void
    {
        if ($this->isEnabled()) {
            $this->held->hold($orderId);
        }
    }

    /**
     * @param object|array<string, mixed> $order
     * @param array{parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>} $payout
     */
    public function record(GivenBack $what, object|array $order, array $payout): void
    {
        $this->held->record(what: $what, orderId: data_get($order, 'id'), parts: $payout['parts']);
    }

    /**
     * The amount to credit a customer's wallet with so that what they get back is exactly what they paid, or null when that is not this mechanism's to
     * decide.
     *
     * A wallet credit is given in the platform's own currency (`App\Services\Customer\WalletPosting` converts it from there into the amounts balances are
     * kept in, before the one writer opens the balance lock), so a payment taken in that same currency can be handed back whole. One taken in another
     * currency goes whole only into an account a market keeps in that currency, and App\Services\Refund\HowAReturnReachesTheWallet asks for that. Where
     * there is none the flow uses the figure it used before, and what is owed is recorded on the refund transaction: at what rate one currency becomes
     * another in a refund is a decision nobody has taken.
     *
     * @param array{currency: string, amount: string} $payout
     */
    public function walletCredit(array $payout): ?string
    {
        return strcasecmp($payout['currency'], (string) getCurrencyCode(type: 'default')) === 0 ? $payout['amount'] : null;
    }

    /**
     * What the refund transaction records of the original payment: the amount it gives back of it and the currency it was taken in. Neither, for a refund
     * out of payments of two currencies: the row has room for one, and `order_payment_returns` holds each in its own.
     *
     * A column is written only when the table has it, so a database that has not run the migration writes the row exactly as it wrote it before.
     *
     * @param array{currency: ?string, amount: ?string} $payout
     *
     * @return array<string, string>
     */
    public function recordOn(string $table, array $payout): array
    {
        return array_filter([
            self::AMOUNT_COLUMN => $this->hasColumn(table: $table, column: self::AMOUNT_COLUMN) ? $payout['amount'] : null,
            self::CURRENCY_COLUMN => $this->hasColumn(table: $table, column: self::CURRENCY_COLUMN) ? $payout['currency'] : null,
        ], static fn (?string $value): bool => $value !== null);
    }

    /**
     * The part of a statement that comes out of one payment, in its own money, or null when none of it does. A statement made without the record is of
     * one payment, the one the order's reference names.
     *
     * @param array{currency: ?string, amount: ?string,
     *     parts?: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>} $payout
     *
     * @return array{currency: ?string, amount: string}|null
     */
    public function outOf(string $paymentId, array $payout): ?array
    {
        if (!isset($payout['parts'])) {
            return $payout;
        }

        $parts = collect($payout['parts'])
            ->filter(static fn (array $part): bool => $part['payment']->paymentId === $paymentId && $part['amount']->isPositive());
        $payment = $parts->first()['payment'] ?? null;

        return $payment === null ? null : [
            'currency' => $payment->currency,
            'amount' => $payment->inItsDecimals(Money::sum($parts->pluck('amount'))),
        ];
    }

    /**
     * The money a gateway can still send back of a payment it took, once whoever gives money of it back at the same moment is done. Null while this is
     * off, and for a payment that recorded nothing. Asked under the lock of the gateway's own attempt, before anything is read there.
     *
     * @param string $currency the one the gateway would be told, which has to be the payment's own
     */
    public function leftToSendOf(string $paymentId, string $currency): ?Money
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $this->held->holdThePayments([$paymentId]);

        return $this->held->leftToSendOf(paymentId: $paymentId, currency: $currency);
    }

    /** @param object|array<string, mixed> $refund a refund request, or the bare amount of one that has no row yet */
    private function nameOf(object|array $refund): ?GivenBack
    {
        $refundId = data_get($refund, 'id');

        return $refundId === null ? null : GivenBack::byTheDesk($refundId);
    }

    /**
     * @param object|array<string, mixed> $order
     *
     * @return array<string, mixed>|null
     */
    private function outOfThePayments(?GivenBack $what, object|array $order, string|int|float $stored): ?array
    {
        $payments = $this->paymentsOf(what: $what, order: $order);

        return $payments === null ? null : $this->statement(order: $order, payments: $payments, what: $what, stored: $stored);
    }

    /**
     * The recorded payments, or the one the order speaks of where nothing was recorded. The return of an edit has no such second answer: what the
     * order says today is what is left after it.
     *
     * @param object|array<string, mixed> $order
     *
     * @return list<HeldPayment>|null
     */
    private function paymentsOf(?GivenBack $what, object|array $order): ?array
    {
        $payments = $this->held->of(orderId: data_get($order, 'id'), beside: $what);

        if ($payments !== null || $what?->type === GivenBack::ON_AN_EDIT) {
            return $payments;
        }

        $payment = $this->computation->paymentOf($order);

        return $payment === null ? null : $this->held->asTheOrderSays(order: $order, payment: $payment, beside: $what);
    }

    /**
     * What these payments give back for one return: what it did take where it has been made, and what it would take where it has not.
     *
     * @param object|array<string, mixed> $order
     * @param list<HeldPayment> $payments
     * @param string|null $by the way it is given back, once a person has chosen one
     *
     * @return array<string, mixed>
     */
    private function statement(object|array $order, array $payments, ?GivenBack $what, string|int|float $stored, ?string $by = null): array
    {
        $stored = $this->exact($stored);
        $parts = $what === null ? [] : $this->held->takenOutOf(payments: $payments, what: $what);
        $parts = $parts !== [] ? $parts : $this->held->takeOutOf(payments: $payments, stored: $stored, what: $what, by: $by);

        $paidFrom = collect($parts)->filter(static fn (array $part): bool => $part['amount']->isPositive())->whenEmpty(static fn () => collect($parts))
            ->pluck('payment')->unique(static fn (HeldPayment $payment): int => $payment->id);
        $first = $paidFrom->first();
        $isOneMoney = $first?->currency !== null && $paidFrom->every(static fn (HeldPayment $payment): bool => $payment->currency === $first->currency);
        $basis = $first?->basis ?? HeldPayment::ON_RECORD;
        $stamp = $this->paymentAccount->of(order: $order);

        return [
            'currency' => $isOneMoney ? $first->currency : null,
            'amount' => $isOneMoney ? $first->inItsDecimals(Money::sum(array_column($parts, 'amount'))) : null,
            'paid' => $isOneMoney ? $first->inItsDecimals(Money::sum($paidFrom->pluck('paid'))) : null,
            'basis' => $basis,
            'transaction' => $basis === RefundFromOriginalPayment::GATEWAY_RECORD ? trim((string) data_get($order, 'transaction_ref')) : null,
            'capped' => Money::sum(array_column($parts, 'stored'))->plus(HeldPayment::SAME)->compareTo($stored) < 0,
            'account_id' => $stamp?->accountId,
            'company_id' => $stamp?->companyId,
            'parts' => $parts,
        ];
    }

    /**
     * The share as it was worked out before what a payment covered was recorded: of the one payment the order speaks of, less what the desk's earlier
     * refunds gave back.
     *
     * @param object|array<string, mixed> $order
     * @param object|array<string, mixed> $refund
     *
     * @return array<string, mixed>|null
     */
    private function beforeTheRecord(object|array $order, object|array $refund): ?array
    {
        $orderId = data_get($refund, 'order_id') ?? data_get($order, 'id');
        $worked = $this->computation->of(
            order: $order,
            refundAmount: $this->plain(data_get($refund, 'amount')),
            alreadyRefunded: $orderId === null ? '0' : $this->plain(WhatAnOrderGaveBack::refundedByTheDeskBeside(
                orderId: $orderId,
                refundRequestId: data_get($refund, 'id'),
            )),
        );

        if ($worked === null) {
            return null;
        }

        $stamp = $this->paymentAccount->of(order: $order);

        return $worked + ['account_id' => $stamp?->accountId, 'company_id' => $stamp?->companyId];
    }

    private function exact(string|int|float $amount): Money
    {
        return Money::of(DecimalAmount::canonical($amount) ?? $amount);
    }

    private function plain(mixed $amount): string
    {
        return is_int($amount) || is_float($amount) ? number_format((float) $amount, 8, '.', '') : trim((string) $amount);
    }

    private function hasColumn(string $table, string $column): bool
    {
        return $this->tableHasColumn["{$table}.{$column}"] ??= Schema::hasTable($table) && Schema::hasColumn($table, $column);
    }
}
