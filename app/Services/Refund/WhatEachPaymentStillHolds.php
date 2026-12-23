<?php

namespace App\Services\Refund;

use App\Services\Money\DecimalAmount;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\PaymentBelongsToOrder;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What every payment of an order still holds of it, and what each return took out of which payment (D1-10).
 *
 * {@see WhatAPaymentCovered} recorded what each payment covered. This takes out of it everything that has gone back since, by the one account of
 * it ({@see WhatAnOrderGaveBack}), and answers what is left. A return made while both switches of {@see \App\Services\Storefront\RefundPayout}
 * are on recorded what it took out of each payment, in `order_payment_returns`, and that is what counts for it. One made while they were off
 * recorded nothing, so the stored amount it gave back is taken out here.
 *
 * **The oldest payment gives back first.** An edit adds its payment after the others, so what an earlier return was worked out from is never moved
 * by a payment that came later, and two people who work a refund out on two days start from the same payment. There are three exceptions, and in
 * each it is known which payment the money left. A cancellation may give back only what the wallet paid. A refund that goes back through a gateway
 * comes out of what a gateway took, never out of the wallet's own debit. And money a gateway has already sent went out of the payment that gateway
 * took, so a refund it was sent for takes that first, and one that was counted against another payment is moved to it when the gateway is seen to
 * have sent it ({@see countOnceWhatWasSent()}). So the desk and the gateway may act in either order, and the same money is taken out once.
 *
 * The return of an edit that was marked as given by hand is such a refund too, for as much as a gateway sent for nobody known: its screens have no
 * word for the gateway. {@see whyNot()} answers what is left unexplained: a return is not cut for it in silence.
 *
 * Where a gateway payment paid for several orders and nothing says which of them money was sent back for, it counts against the other orders
 * first, for as much as they still hold, and against this one for the rest: together they never give back more than was paid, and no order is
 * refused money that another one's refund explains.
 *
 * An order paid before the record existed has no recorded payment and none is made up for it. A refund of one goes on being worked out from the one
 * payment the order and its gateway record speak of today ({@see asTheOrderSays()}), and what has gone back is counted there too.
 */
#[Singleton]
final class WhatEachPaymentStillHolds
{
    private const TABLE = 'order_payment_returns';

    /** What a return is recorded against when none of the order's payments recorded what it covered. */
    private const NO_RECORDED_PAYMENT = 0;

    /** Every digit an amount of the platform is kept with. */
    private const PLACES = 20;

    /** The gateway's own screen sends an amount of two places, so what is no more than this beyond a refund is the rounding of that amount. */
    private const ROUNDING_OF_THE_GATEWAYS_SCREEN = '0.01';

    /** The desk's word for a refund it will not make: money a gateway sent for one is not waiting for its decision any more. */
    private const REJECTED = 'rejected';

    private bool $isMigrated = false;

    public function __construct(
        private readonly WhatAPaymentCovered $covered,
        private readonly PaymentBelongsToOrder $belongsToOrder,
        private readonly StorefrontCurrency $currencies,
    ) {
    }

    /**
     * The recorded payments of an order with what each still holds, the oldest first, or null where the record does not answer for the whole of
     * it: an order paid before the record existed, one part of which was settled by hand, or one whose payment is not its own.
     *
     * @param GivenBack|null $beside the return whose own share is being worked out, which is left out of what has gone back
     *
     * @return list<HeldPayment>|null
     */
    public function of(int|string $orderId, ?GivenBack $beside = null): ?array
    {
        $paidWith = $this->paidWith($orderId);

        return $paidWith === null ? null : $this->withEverythingThatWentBack(shares: $paidWith['shares'], order: $paidWith['order'], beside: $beside);
    }

    /**
     * The gateway payments that paid for an order, by the same record, or null where it does not answer for the whole of it.
     *
     * @return list<string>|null ids of `payment_requests`
     */
    public function gatewayPaymentsOf(int|string $orderId): ?array
    {
        $paidWith = $this->paidWith($orderId);

        return $paidWith === null ? null : $paidWith['shares']->where('payment_type', WhatAPaymentCovered::GATEWAY)->pluck('payment_id')->all();
    }

    /**
     * The one payment an order speaks of today, with what it still holds, for an order the record does not answer for.
     *
     * What it covered is the order's amount NOW. The returns of its edits are out of that already, so they are not taken out again.
     *
     * @param object|array<string, mixed> $order
     * @param array{currency: string, paid: Money, whole: Money, covered: Money, basis: string, transaction: ?string} $payment as the order and its
     *        gateway record say it
     *
     * @return list<HeldPayment>
     */
    public function asTheOrderSays(object|array $order, array $payment, ?GivenBack $beside = null): array
    {
        $share = (object) [
            'id' => self::NO_RECORDED_PAYMENT,
            'order_id' => data_get($order, 'id'),
            'payment_type' => WhatAPaymentCovered::GATEWAY,
            'payment_id' => $payment['transaction'] === null
                ? ''
                : (string) DB::table('payment_requests')->where('transaction_id', $payment['transaction'])->where('is_paid', 1)->value('id'),
            'payment_amount' => $payment['paid']->toScale(self::PLACES),
            'payment_currency' => $payment['currency'],
            'covered_amount' => $payment['covered']->toScale(self::PLACES),
            'covered_before' => '0',
            'covered_in_all' => $payment['whole']->toScale(self::PLACES),
            'reference' => $payment['transaction'],
            'basis' => $payment['basis'],
        ];

        return $this->withEverythingThatWentBack(shares: collect([$share]), order: $order, beside: $beside);
    }

    /**
     * What one return takes out of these payments, or what they still hold when that is less: an entry for every payment, and another before those
     * for what a gateway has already sent for this return.
     *
     * @param list<HeldPayment> $payments the first of them gives back first
     * @param string|null $by the way it goes back, or null where nobody has chosen one yet
     *
     * @return list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>
     */
    public function takeOutOf(array $payments, Money $stored, ?GivenBack $what, ?string $by = null): array
    {
        $mayBeWhatWasSent = in_array($by, [WhatAnOrderGaveBack::DIGITALLY_PAID, WhatAnOrderGaveBack::BY_HAND], true);
        $parts = [];

        foreach ($payments as $payment) {
            $sentForIt = $this->sentFor($payment, $what)->plus($mayBeWhatWasSent ? $payment->sentForNobody() : Money::zero());
            $parts[] = self::part(
                $payment,
                $payment->takeWhatWasSent(stored: self::rest($stored, $parts), atMost: $sentForIt),
                throughTheGateway: true,
            );
        }

        foreach ($by === null || $mayBeWhatWasSent ? [] : $payments as $payment) {
            $onlyTheGateway = self::whatOnlyTheGatewayExplains(payments: $payments, stored: self::rest($stored, $parts));
            $parts[] = self::part(
                $payment,
                $payment->takeWhatWasSent(stored: $onlyTheGateway, atMost: $payment->sentForNobody()),
                throughTheGateway: true,
            );
        }

        $parts = array_values(array_filter($parts, static fn (array $part): bool => $part['amount']->isPositive()));

        foreach ($payments as $payment) {
            $isDigital = $by === WhatAnOrderGaveBack::DIGITALLY_PAID;
            $throughTheGateway = $isDigital && !$payment->isTheWallets();
            $asked = $isDigital && $payment->isTheWallets() ? Money::zero() : self::rest($stored, $parts);
            $parts[] = self::part(
                $payment,
                $payment->take(stored: $asked, throughTheGateway: $throughTheGateway, byHand: $by === WhatAnOrderGaveBack::BY_HAND),
                throughTheGateway: $throughTheGateway,
            );
        }

        return $parts;
    }

    /**
     * Why a return that a person is recording may not be recorded this way, or null when it may. Money that is not said to be on its way must not be
     * written down as given back, so the person is told and nothing is recorded:
     *
     *  - a refund through the gateway for more than the gateway took, on an order the wallet paid some of;
     *  - a return that is cut only because a gateway sent money back that nothing explains. What it was sent for is recorded first. The return of
     *    an edit that is marked as given by hand is that explanation itself.
     *
     * @param list<HeldPayment> $payments with this return already taken out of them
     * @param list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}> $parts what {@see takeOutOf()} answered
     */
    public function whyNot(array $payments, Money $stored, array $parts, string $by): ?ThePaymentsCannotGiveThisBack
    {
        if (self::rest($stored, $parts)->compareTo(HeldPayment::SAME) <= 0) {
            return null;
        }

        $payments = collect($payments);
        $unexplained = $payments->filter(
            static fn (HeldPayment $payment): bool => $payment->sentForNoDecision()->compareTo(self::ROUNDING_OF_THE_GATEWAYS_SCREEN) > 0,
        );
        $isStillInTheWallets = $payments->contains(
            static fn (HeldPayment $payment): bool => $payment->isTheWallets() && $payment->room()->compareTo(HeldPayment::SAME) > 0,
        );

        return match (true) {
            $by === WhatAnOrderGaveBack::DIGITALLY_PAID => !$isStillInTheWallets ? null : ThePaymentsCannotGiveThisBack::throughTheGateway(
                canSend: self::inEachCurrency(
                    collect($parts)->where('throughTheGateway', true)->map(static fn (array $part): array => [$part['payment'], $part['amount']]),
                ),
            ),
            $by === WhatAnOrderGaveBack::BY_HAND || $unexplained->isEmpty() => null,
            default => ThePaymentsCannotGiveThisBack::becauseTheGatewaySentSomeOfIt(
                sent: self::inEachCurrency($unexplained->map(static fn (HeldPayment $payment): array => [$payment, $payment->sentForNoDecision()])),
            ),
        };
    }

    /**
     * What a return that has been made did take out of each of these payments, in the same entries, or nothing for one that recorded none.
     *
     * @param list<HeldPayment> $payments
     *
     * @return list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>
     */
    public function takenOutOf(array $payments, GivenBack $what): array
    {
        $rows = $this->isRecorded() ? self::returns()->where('source_type', $what->type)->where('source_id', $what->id)->get() : collect();
        $parts = [];

        foreach ($rows->isEmpty() ? [] : $payments as $payment) {
            foreach ($rows->where('order_payment_share_id', $payment->id) as $row) {
                [$stored, $amount, $sent] = [self::money($row->stored_amount), self::money($row->amount), self::money($row->gateway_amount)];
                $storedAndSent = $amount->isPositive() ? $stored->times($sent)->dividedBy($amount, self::PLACES) : Money::zero();

                $parts[] = ['payment' => $payment, 'stored' => $storedAndSent, 'amount' => $sent, 'throughTheGateway' => true];
                $parts[] = [
                    'payment' => $payment,
                    'stored' => $stored->minus($storedAndSent),
                    'amount' => $amount->minus($sent),
                    'throughTheGateway' => false,
                ];
            }
        }

        return $parts;
    }

    /**
     * Writes down what one return took out of the payments, in the transaction that gives the money back. Every payment it was worked out from gets
     * its row, one that nothing came out of as well: that a return was counted is then on record too. The unique key refuses a second one.
     *
     * @param list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}> $parts
     */
    public function record(GivenBack $what, int|string $orderId, array $parts): void
    {
        if (!$this->isRecorded()) {
            return;
        }

        self::returns()->insert(collect($parts)->groupBy(static fn (array $part): int => $part['payment']->id)->map(
            static fn (Collection $ofOnePayment, int $shareId): array => [
                'order_id' => $orderId,
                'order_payment_share_id' => $shareId,
                'source_type' => $what->type,
                'source_id' => $what->id,
                'stored_amount' => Money::sum($ofOnePayment->pluck('stored'))->toScale(self::PLACES),
                'amount' => Money::sum($ofOnePayment->pluck('amount'))->toScale(self::PLACES),
                'currency' => $ofOnePayment->first()['payment']->currency,
                'gateway_amount' => Money::sum($ofOnePayment->where('throughTheGateway', true)->pluck('amount'))->toScale(self::PLACES),
                'created_at' => now(),
            ],
        )->values()->all());
    }

    /**
     * The money the gateway can still send back of one payment, whichever of its orders it is for. Null where the payment recorded nothing, or was
     * made in another currency than the one that is asked about.
     */
    public function leftToSendOf(string $paymentId, string $currency): ?Money
    {
        $shares = $this->isRecorded()
            ? $this->covered->byThePayment(paidBy: WhatAPaymentCovered::GATEWAY, paymentId: $paymentId)->where('payment_currency', strtoupper($currency))
            : collect();

        if ($shares->isEmpty()) {
            return null;
        }

        $held = $shares->map($this->heldFor(...));
        $sentForNoOrder = self::sentForNoOrder($shares->first());
        $explainedByHand = Money::sum($held->map(static fn (HeldPayment $payment): Money => $payment->givenByHand()))->min($sentForNoOrder);

        return Money::sum($held->map(static fn (HeldPayment $payment): Money => $payment->leftToSend()))
            ->minus($sentForNoOrder)
            ->plus($explainedByHand)
            ->max(Money::zero());
    }

    /**
     * Holds the order and the payments it was paid with until the transaction that gives the money back is over: of two returns made at the same
     * moment the second waits and then sees the first. A payment is held by its own row, which is the lock its settlement takes too
     * ({@see \App\Services\Payments\OneOrderPerPayment}): it may have paid for other orders, and what they gave back counts. The order comes
     * first and its payments after it, in the order of their ids.
     *
     * Call it before anything is READ in that transaction. Under REPEATABLE READ the first plain read fixes what the transaction can see, and one
     * made before the wait would not see what was committed during it. A claim is a conditional UPDATE and may come first.
     */
    public function hold(int|string $orderId): void
    {
        DB::table('orders')->where('id', $orderId)->lockForUpdate()->first(['id']);

        $this->holdThePayments($this->covered->gatewayPaymentsHeldFor($orderId));
    }

    /** @param list<string> $paymentIds ids of `payment_requests` */
    public function holdThePayments(array $paymentIds): void
    {
        if ($paymentIds !== []) {
            DB::table('payment_requests')->whereIn('id', $paymentIds)->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    /** Both tables, because what is left cannot be told from one of them. Asked again for as long as the answer is no. */
    private function isRecorded(): bool
    {
        return $this->isMigrated = $this->isMigrated || ($this->covered->isRecorded() && Schema::hasTable(self::TABLE));
    }

    /**
     * The recorded payments of an order beside the order itself, when they paid for the whole of it and are its own.
     *
     * @return array{shares: Collection<int, object>, order: object}|null
     */
    private function paidWith(int|string $orderId): ?array
    {
        $shares = $this->isRecorded() ? $this->covered->of($orderId) : collect();
        $order = $shares->isEmpty() ? null : DB::table('orders')->where('id', $orderId)->first();

        return $order !== null && $this->coverTheWholeOf(shares: $shares, order: $order) && $this->areItsOwn(shares: $shares, order: $order)
            ? ['shares' => $shares, 'order' => $order]
            : null;
    }

    /**
     * Whether the recorded payments paid for all of the order. `orders.order_amount` is what has been paid for it less the returns of its edits
     * that were given, so an order that holds more than its payments covered has money in it that no recorded payment took: a due an operator
     * marked as paid, or one collected at the door.
     *
     * @param Collection<int, object> $shares
     */
    private function coverTheWholeOf(Collection $shares, object $order): bool
    {
        $covered = Money::sum($shares->map(static fn (object $share): Money => self::money($share->covered_amount)));
        $returned = Schema::hasTable('order_edit_histories')
            ? WhatAnOrderGaveBack::returnsGivenBack(WhatAnOrderGaveBack::editsOf([$order->id]))
            : Money::zero();

        return $covered->plus(HeldPayment::SAME)->compareTo(self::money($order->order_amount)->plus($returned)) >= 0;
    }

    /**
     * Whether each gateway payment was started for the market the order was sold from, and the orders it paid for are one cart.
     *
     * @param Collection<int, object> $shares
     */
    private function areItsOwn(Collection $shares, object $order): bool
    {
        $taken = $shares->where('payment_type', WhatAPaymentCovered::GATEWAY);

        if ($taken->isEmpty()) {
            return true;
        }

        $payments = DB::table('payment_requests')->whereIn('id', $taken->pluck('payment_id'))->get()->keyBy('id');

        return $taken->every(fn (object $share): bool => $this->belongsToOrder->payment(payment: (array) $payments->get($share->payment_id), order: $order)
            && (self::paidForNoOther($share) || $this->belongsToOrder->oneCartOf($this->sharesOfTheSamePayment($share)->pluck('order_id')->all())));
    }

    /**
     * The payments with everything taken out that has gone back, for this order or for one that shared a payment with it.
     *
     * @param Collection<int, object> $shares
     * @param object|array<string, mixed> $order
     *
     * @return list<HeldPayment>
     */
    private function withEverythingThatWentBack(Collection $shares, object|array $order, ?GivenBack $beside): array
    {
        $payments = $this->withWhatWentBackFor(shares: $shares, order: $order, beside: $beside);

        foreach ($shares->reject(self::paidForNoOther(...)) as $position => $share) {
            $this->countWhatWasSentForNoOrder(payment: $payments[$position], share: $share);
        }
        self::countOnceWhatWasSent($payments);

        return $payments;
    }

    /**
     * The payments with everything taken out that is known to have gone back for THIS order.
     *
     * @param Collection<int, object> $shares
     * @param object|array<string, mixed> $order
     *
     * @return list<HeldPayment>
     */
    private function withWhatWentBackFor(Collection $shares, object|array $order, ?GivenBack $beside = null): array
    {
        $orderId = data_get($order, 'id');
        $payments = $shares->map(fn (object $share): HeldPayment => HeldPayment::of(share: $share, currencies: $this->currencies))->all();
        $recorded = $this->isRecorded() ? self::returns()->where('order_id', $orderId)->get() : collect();
        $counted = $recorded->whereIn('order_payment_share_id', $shares->pluck('id'));
        $eachTime = collect(WhatAnOrderGaveBack::eachTimeOn(orderId: $orderId, customerId: data_get($order, 'is_guest') ? null : data_get($order, 'customer_id')));
        $waitsForTheDesk = fn (object $refund): bool => $beside?->is(GivenBack::BY_THE_DESK, $refund->refund_request_id) === true || (
            !$eachTime->contains(static fn (array $time): bool => $time['what']->is(GivenBack::BY_THE_DESK, $refund->refund_request_id))
            && DB::table('refund_requests')->where('id', $refund->refund_request_id)->where('status', '!=', self::REJECTED)->exists()
        );

        foreach ($payments as $position => $payment) {
            $sent = self::sentForItsOrder($shares[$position]);
            $payment->sendBack(self::sum($sent), ahead: self::sum($sent->whereNotNull('refund_request_id')->filter($waitsForTheDesk)));

            foreach ($counted->where('order_payment_share_id', $payment->id) as $row) {
                if ($beside?->is($row->source_type, $row->source_id) !== true) {
                    $payment->giveBack(
                        stored: self::money($row->stored_amount),
                        amount: self::money($row->amount),
                        throughTheGateway: self::money($row->gateway_amount),
                        byHand: $eachTime->contains(static fn (array $time): bool => $time['by'] === WhatAnOrderGaveBack::BY_HAND
                            && $time['what']->is($row->source_type, $row->source_id)),
                    );
                }
            }
        }

        foreach ($eachTime as ['what' => $what, 'stored' => $stored, 'by' => $by]) {
            $isOutAlready = $what->type === GivenBack::ON_AN_EDIT && !self::isRecordedShare($shares->first());

            if ($isOutAlready || $beside?->is($what->type, $what->id) === true || self::isAmong($counted, $what)) {
                continue;
            }

            $this->takeOutOf(
                payments: $what->type === GivenBack::ON_CANCELLATION ? self::theWalletsFirst($payments) : $payments,
                stored: self::isAmong($recorded, $what) ? self::storedAmountOf($recorded, $what) : $stored,
                // The wallet was credited with the whole of it then, whatever the gateway had sent for the same refund.
                what: $by === WhatAnOrderGaveBack::INTO_THE_WALLET ? null : $what,
                by: $by,
            );
        }
        self::countOnceWhatWasSent($payments);

        return $payments;
    }

    /**
     * Money a gateway sent for nobody known is first what the desk decided to send and is still waiting for, out of whichever payment that was
     * counted, and then what was marked as given by hand. What is left after both is money nobody has explained.
     *
     * @param list<HeldPayment> $payments
     */
    private static function countOnceWhatWasSent(array $payments): void
    {
        $taken = array_filter($payments, static fn (HeldPayment $payment): bool => !$payment->isTheWallets());

        foreach ([false, true] as $byHand) {
            foreach ($taken as $payment) {
                if ($byHand) {
                    $payment->sendWhatWasGivenByHand();
                }

                foreach ($payments as $other) {
                    if ($other !== $payment) {
                        $payment->wasSentFor(countedAgainst: $other, byHand: $byHand);
                    }
                }
            }
        }
    }

    /**
     * The stored amount of a return that nothing but money a gateway sent for nobody can account for: it is more than the payments still hold, and
     * more than a gateway took, so it cannot be recorded as a refund through the gateway either.
     *
     * @param list<HeldPayment> $payments
     */
    private static function whatOnlyTheGatewayExplains(array $payments, Money $stored): Money
    {
        $room = Money::sum(array_map(static fn (HeldPayment $payment): Money => $payment->room(), $payments));
        $throughTheGateway = Money::sum(array_map(static fn (HeldPayment $payment): Money => $payment->roomThroughTheGateway(), $payments));

        return $stored->compareTo($throughTheGateway->plus(HeldPayment::SAME)) > 0 ? $stored->minus($room)->max(Money::zero()) : Money::zero();
    }

    /**
     * @param array{stored: Money, amount: Money} $taken
     *
     * @return array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}
     */
    private static function part(HeldPayment $payment, array $taken, bool $throughTheGateway): array
    {
        return ['payment' => $payment, ...$taken, 'throughTheGateway' => $throughTheGateway];
    }

    /** @param list<array{stored: Money}> $parts */
    private static function rest(Money $stored, array $parts): Money
    {
        return $stored->minus(Money::sum(array_column($parts, 'stored')));
    }

    /**
     * Amounts of several payments as a person reads them. Two currencies are never added.
     *
     * @param Collection<int, array{0: HeldPayment, 1: Money}> $amounts
     */
    private static function inEachCurrency(Collection $amounts): string
    {
        return $amounts->groupBy(static fn (array $one): string => (string) $one[0]->currency)->map(
            static fn (Collection $ofOneCurrency, string $code): string => $ofOneCurrency->first()[0]->inItsDecimals(Money::sum($ofOneCurrency->pluck(1)))
                . ' ' . $code,
        )->implode(', ');
    }

    /**
     * Money that was sent back of a payment for one of its orders, and nothing says which. What was decided for any of them is what it was sent
     * for; what is beyond that counts against the other orders for as much as they still hold, and against this one for the rest.
     */
    private function countWhatWasSentForNoOrder(HeldPayment $payment, object $share): void
    {
        $sent = self::sentForNoOrder($share);

        if (!$sent->isPositive()) {
            return;
        }

        $others = $this->sharesOfTheSamePayment($share)->where('order_id', '!=', $share->order_id)->map($this->heldFor(...));
        $explained = Money::sum($others->map(
            static fn (HeldPayment $other): Money => $other->decidedAndNotSent()->plus($other->givenByHand())->plus($other->left()),
        ));

        $payment->sendBack($sent->minus($explained)->max(Money::zero()));
    }

    /** One payment as one of its orders holds it, by everything that is known to have gone back for that order. */
    private function heldFor(object $share): HeldPayment
    {
        $order = (array) DB::table('orders')->where('id', $share->order_id)->first(['id', 'customer_id', 'is_guest']);
        $shares = self::isRecordedShare($share) ? $this->covered->of($share->order_id) : collect([$share]);

        return collect($this->withWhatWentBackFor(shares: $shares, order: $order))->firstWhere('id', (int) $share->id);
    }

    /**
     * Each order one payment paid for with its part of it, this one among them. Where nothing was recorded they are the orders that carry its
     * reference, each with the amount it has now.
     *
     * @return Collection<int, object>
     */
    private function sharesOfTheSamePayment(object $share): Collection
    {
        return self::isRecordedShare($share)
            ? $this->covered->byThePayment(paidBy: $share->payment_type, paymentId: $share->payment_id)
            : DB::table('orders')->where('transaction_ref', $share->reference)->orderBy('id')->get(['id', 'order_amount'])->map(
                static fn (object $order): object => (object) [
                    ...(array) $share,
                    'order_id' => $order->id,
                    'covered_amount' => self::money($order->order_amount)->toScale(self::PLACES),
                ],
            );
    }

    private static function isRecordedShare(object $share): bool
    {
        return (int) $share->id !== self::NO_RECORDED_PAYMENT;
    }

    private static function paidForNoOther(object $share): bool
    {
        return self::money($share->covered_amount)->equals(self::money($share->covered_in_all));
    }

    /**
     * What the gateway sent back of this payment for this order: all of it where it paid for no other, and else what names the order.
     *
     * @return Collection<int, object>
     */
    private static function sentForItsOrder(object $share): Collection
    {
        return self::sentOutOf($share->payment_type, $share->payment_id)->filter(
            static fn (object $refund): bool => self::paidForNoOther($share) || (int) $refund->order_id === (int) $share->order_id,
        );
    }

    private static function sentForNoOrder(object $share): Money
    {
        return self::paidForNoOther($share) ? Money::zero() : self::sum(self::sentOutOf($share->payment_type, $share->payment_id)->whereNull('order_id'));
    }

    /** What the gateway sent back of this payment for this very refund. */
    private function sentFor(HeldPayment $payment, ?GivenBack $what): Money
    {
        return $what?->type !== GivenBack::BY_THE_DESK ? Money::zero() : self::sum(self::sentOutOf($payment->paidBy, $payment->paymentId)->filter(
            static fn (object $refund): bool => $refund->refund_request_id !== null && $what->is(GivenBack::BY_THE_DESK, $refund->refund_request_id),
        ));
    }

    /** @return Collection<int, object> */
    private static function sentOutOf(string $paidBy, string $paymentId): Collection
    {
        return $paidBy === WhatAPaymentCovered::GATEWAY && $paymentId !== '' ? WhatAnOrderGaveBack::sentThroughAGateway([$paymentId]) : collect();
    }

    /**
     * @param list<HeldPayment> $payments
     *
     * @return list<HeldPayment>
     */
    private static function theWalletsFirst(array $payments): array
    {
        return collect($payments)->sortBy(static fn (HeldPayment $payment): int => $payment->isTheWallets() ? 0 : 1)->values()->all();
    }

    /** @param Collection<int, object> $rows */
    private static function isAmong(Collection $rows, GivenBack $what): bool
    {
        return $rows->contains(static fn (object $row): bool => $what->is($row->source_type, $row->source_id));
    }

    /** @param Collection<int, object> $rows */
    private static function storedAmountOf(Collection $rows, GivenBack $what): Money
    {
        return Money::sum($rows->filter(static fn (object $row): bool => $what->is($row->source_type, $row->source_id))
            ->map(static fn (object $row): Money => self::money($row->stored_amount)));
    }

    private static function returns(): Builder
    {
        return DB::table(self::TABLE);
    }

    /** @param Collection<int, object> $refunds */
    private static function sum(Collection $refunds): Money
    {
        return Money::sum($refunds->map(static fn (object $refund): Money => self::money($refund->amount)));
    }

    private static function money(string|float|int|null $amount): Money
    {
        return Money::of(DecimalAmount::canonical($amount) ?? 0);
    }
}
