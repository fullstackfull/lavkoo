<?php

namespace App\Services\Refund;

use App\Services\Money\DecimalAmount;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\Storefront\StorefrontCurrency;

/**
 * One payment's part of one order: what it was, and what is still held of it (D1-10).
 *
 * A payment took one amount of money for one stored amount, which is the whole cart it paid for. What a stored amount is worth of it is the
 * difference of two roundings of the cumulative share, in the decimals of the payment, so no smallest unit is lost or made up however many parts
 * it comes back in or how many orders shared it. Whoever takes the last of what it covered takes all the money that is left on it.
 *
 * Two kinds of return come out of it and each is told in its own unit. A refund, the return of an edit and a cancellation give back a STORED
 * amount. A gateway sends back MONEY, and the stored amount that stands for is its part of the payment. A refund the desk records as digitally
 * paid is what the gateway sends that money for, so the two are one: what was sent counts for itself only beyond what was decided.
 *
 * The return of an edit that was marked as given by hand says only that no wallet was credited: the screen has no word for the gateway. So money
 * a gateway sent for nobody known is that return as well, for as much of it as there is, whichever of the two was written down first. Which
 * payment the gateway took it from is what the gateway says, whatever the return was first counted against ({@see wasSentFor()}).
 */
final class HeldPayment
{
    /** What it covered was written down when it was taken. Any other basis is a word of the computation that reads it off the order today. */
    public const ON_RECORD = 'payment_record';

    /** Two sums of the same stored amounts differ below this, and nobody is owed the difference. */
    public const SAME = '0.000001';

    /** The places a stored amount is compared at. Two floats taken from each other differ after them, and a repeating share ends somewhere. */
    private const PLACES = 12;

    /** The stored amount that has come back out of it. */
    private Money $returned;

    /** What that was worth, in the money of the payment. */
    private Money $givenBack;

    /** The part of that which goes back through the gateway, and the stored amount it stands for. */
    private Money $decided;

    private Money $decidedStored;

    /** The part of it that was marked as given by hand and has not been seen to go through the gateway, and the stored amount it stands for. */
    private Money $byHand;

    private Money $byHandStored;

    /** What the gateway that took it has sent back. */
    private Money $sent;

    /** The part of that which names a refund nobody has decided yet. */
    private Money $sentAhead;

    private function __construct(
        public readonly int $id,
        /** Where what it covered was read: {@see ON_RECORD}, or off the order. */
        public readonly string $basis,
        public readonly string $paidBy,
        public readonly string $paymentId,
        public readonly ?string $currency,
        /** What was paid, for every order it paid for. */
        public readonly Money $paid,
        private readonly int $decimals,
        private readonly Money $covered,
        private readonly Money $coveredBefore,
        private readonly Money $coveredInAll,
    ) {
        $this->returned = Money::zero();
        $this->givenBack = Money::zero();
        $this->decided = Money::zero();
        $this->decidedStored = Money::zero();
        $this->byHand = Money::zero();
        $this->byHandStored = Money::zero();
        $this->sent = Money::zero();
        $this->sentAhead = Money::zero();
    }

    /** @param object $share a row of `order_payment_shares`, or the same said of a payment that has none */
    public static function of(object $share, StorefrontCurrency $currencies): self
    {
        $paid = DecimalAmount::canonical($share->payment_amount) ?? '0';

        return new self(
            id: (int) $share->id,
            basis: $share->basis ?? self::ON_RECORD,
            paidBy: $share->payment_type,
            paymentId: (string) $share->payment_id,
            currency: $share->payment_currency,
            paid: Money::of($paid),
            decimals: self::decimalsOf(share: $share, paid: $paid, currencies: $currencies),
            covered: self::money($share->covered_amount),
            coveredBefore: self::money($share->covered_before),
            coveredInAll: self::money($share->covered_in_all),
        );
    }

    /** What the payment paid for this order. */
    public function inAll(): Money
    {
        return $this->worthOf($this->covered);
    }

    /** The stored amount that can still be given back out of it. */
    public function room(): Money
    {
        return $this->covered->minus($this->returned)->minus($this->storedAmountOf($this->sentForNoDecision()))
            ->round(self::PLACES)
            ->max(Money::zero());
    }

    /** The money of it that has not come back yet. */
    public function left(): Money
    {
        return $this->inAll()->minus($this->givenBack)->minus($this->sentForNoDecision())->max(Money::zero());
    }

    /** The money its gateway can still send back. A refund that goes back through it takes nothing off: that is what it would be sent for. */
    public function leftToSend(): Money
    {
        return $this->inAll()->minus($this->givenBack)->plus($this->decided)->minus($this->sent)->max(Money::zero());
    }

    /** What was decided to go back through its gateway and has not been seen to be sent. */
    public function decidedAndNotSent(): Money
    {
        return $this->decided->minus($this->sent)->max(Money::zero());
    }

    /** What was marked as given by hand and has not been seen to go through a gateway. */
    public function givenByHand(): Money
    {
        return $this->byHand;
    }

    /** Money the gateway sent back beyond everything that was decided to go back through it. */
    public function sentForNoDecision(): Money
    {
        return $this->sent->minus($this->decided)->max(Money::zero());
    }

    /** The part of that which names no refund either. */
    public function sentForNobody(): Money
    {
        return $this->sentForNoDecision()->minus($this->sentAhead)->max(Money::zero());
    }

    /** The stored amount a refund that goes back through the gateway could be recorded for: none of what the wallet paid. */
    public function roomThroughTheGateway(): Money
    {
        return $this->isTheWallets() ? Money::zero() : $this->room()->plus($this->storedAmountOf($this->sentForNobody()));
    }

    /**
     * Takes a stored amount out of it, or as much of it as there is room for, and answers what that is worth.
     *
     * @return array{stored: Money, amount: Money}
     */
    public function take(Money $stored, bool $throughTheGateway = false, bool $byHand = false): array
    {
        $taken = $this->portionOf(asked: $stored, room: $this->room(), left: $this->left());
        $this->giveBack(...$taken, throughTheGateway: $throughTheGateway ? $taken['amount'] : null, byHand: $byHand);

        return $taken;
    }

    /**
     * The same out of the money the gateway has already sent for no refund that was known, for a refund it was sent for. Nothing more leaves the
     * payment.
     *
     * @param Money $atMost how much of that money may have been sent for this refund
     *
     * @return array{stored: Money, amount: Money}
     */
    public function takeWhatWasSent(Money $stored, Money $atMost): array
    {
        $sent = $this->sentForNoDecision()->min($atMost);
        $taken = $this->portionOf(asked: $stored, room: $this->storedAmountOf($sent), left: $sent);
        $this->giveBack(...$taken, throughTheGateway: $taken['amount']);

        return $taken;
    }

    /** What a return took out of it, how much of that goes back through the gateway, and whether the rest was marked as given by hand. */
    public function giveBack(Money $stored, Money $amount, ?Money $throughTheGateway = null, bool $byHand = false): void
    {
        $throughTheGateway ??= Money::zero();
        $storedThroughTheGateway = self::partOf(whole: $stored, part: $throughTheGateway, of: $amount);

        $this->returned = $this->returned->plus($stored);
        $this->givenBack = $this->givenBack->plus($amount);
        $this->decided = $this->decided->plus($throughTheGateway);
        $this->decidedStored = $this->decidedStored->plus($storedThroughTheGateway);

        if ($byHand) {
            $this->byHand = $this->byHand->plus($amount->minus($throughTheGateway));
            $this->byHandStored = $this->byHandStored->plus($stored->minus($storedThroughTheGateway));
        }
    }

    /**
     * What its gateway has sent back.
     *
     * @param Money|null $ahead the part of it that names a refund nobody has decided yet
     */
    public function sendBack(Money $amount, ?Money $ahead = null): void
    {
        $this->sent = $this->sent->plus($amount);
        $this->sentAhead = $this->sentAhead->plus($ahead ?? Money::zero());
    }

    /** What was marked as given by hand did go through its gateway, for as much as that sent for nobody. */
    public function sendWhatWasGivenByHand(): void
    {
        $amount = $this->byHand->min($this->sentForNobody());
        $stored = self::partOf(whole: $this->byHandStored, part: $amount, of: $this->byHand);

        $this->byHand = $this->byHand->minus($amount);
        $this->byHandStored = $this->byHandStored->minus($stored);
        $this->decided = $this->decided->plus($amount);
        $this->decidedStored = $this->decidedStored->plus($stored);
    }

    /**
     * Money its gateway sent for nobody known is what a return that was counted against ANOTHER payment of the order went back as: one that was to
     * go through a gateway and was not seen to, or one that was marked as given by hand. It comes out of this payment then, and the other one holds
     * it again.
     */
    public function wasSentFor(self $countedAgainst, bool $byHand): void
    {
        $waiting = $countedAgainst->waiting($byHand);
        $stored = $waiting['stored']->min($this->covered->minus($this->returned));

        if ($stored->isPositive() && $this->sentForNobody()->isPositive()) {
            $taken = $this->takeWhatWasSent(stored: $stored, atMost: $this->sentForNobody());
            $countedAgainst->putBack(stored: $taken['stored'], waiting: $waiting, byHand: $byHand);
        }
    }

    /** An amount of this payment as it is written down, in the payment's own decimals. */
    public function inItsDecimals(Money $amount): string
    {
        return $amount->toScale($this->decimals);
    }

    public function isTheWallets(): bool
    {
        return $this->paidBy === WhatAPaymentCovered::WALLET;
    }

    /**
     * What has come out of it and no gateway has been seen to send.
     *
     * @return array{stored: Money, amount: Money}
     */
    private function waiting(bool $byHand): array
    {
        return $byHand
            ? ['stored' => $this->byHandStored, 'amount' => $this->byHand]
            : [
                'stored' => self::partOf(whole: $this->decidedStored, part: $this->decidedAndNotSent(), of: $this->decided),
                'amount' => $this->decidedAndNotSent(),
            ];
    }

    /**
     * Holds again what another payment turned out to have given back.
     *
     * @param array{stored: Money, amount: Money} $waiting all that was waiting, of which this is a part
     */
    private function putBack(Money $stored, array $waiting, bool $byHand): void
    {
        $isAllOfIt = $stored->plus(self::SAME)->compareTo($waiting['stored']) >= 0;
        $stored = $isAllOfIt ? $waiting['stored'] : $stored;
        $amount = $isAllOfIt
            ? $waiting['amount']
            : self::partOf(whole: $waiting['amount'], part: $stored, of: $waiting['stored'])->round($this->decimals);

        $this->returned = $this->returned->minus($stored);
        $this->givenBack = $this->givenBack->minus($amount);

        if ($byHand) {
            $this->byHand = $this->byHand->minus($amount);
            $this->byHandStored = $this->byHandStored->minus($stored);
        } else {
            $this->decided = $this->decided->minus($amount);
            $this->decidedStored = $this->decidedStored->minus($stored);
        }
    }

    private static function partOf(Money $whole, Money $part, Money $of): Money
    {
        return match (true) {
            !$part->isPositive() || !$of->isPositive() => Money::zero(),
            $part->equals($of) => $whole,
            default => $whole->times($part)->dividedBy($of, self::PLACES),
        };
    }

    /** @return array{stored: Money, amount: Money} */
    private function portionOf(Money $asked, Money $room, Money $left): array
    {
        if ($asked->compareTo(self::SAME) <= 0) {
            return ['stored' => Money::zero(), 'amount' => Money::zero()];
        }

        $taken = $asked->compareTo($room->plus(self::SAME)) <= 0 ? $asked : $room;
        $isTheRest = $taken->plus(self::SAME)->compareTo($room) >= 0;

        return [
            'stored' => $taken,
            'amount' => $isTheRest ? $left : $this->worthOf($this->returned->plus($taken))->minus($this->worthOf($this->returned))->min($left),
        ];
    }

    private function storedAmountOf(Money $amount): Money
    {
        return $amount->times($this->coveredInAll)->dividedBy($this->paid, self::PLACES);
    }

    private function worthOf(Money $stored): Money
    {
        return $this->portion($this->coveredBefore->plus($stored))->minus($this->portion($this->coveredBefore));
    }

    private function portion(Money $upTo): Money
    {
        return $this->paid->times($upTo)->dividedBy($this->coveredInAll, $this->decimals);
    }

    /**
     * The decimals its money is counted in: the currency's own. The wallet's debit is given back to the digit it was taken to, so its own count beside
     * them, and a balance that is kept in no currency, but in the unit the orders are stored in, has no smallest coin to round to.
     */
    private static function decimalsOf(object $share, string $paid, StorefrontCurrency $currencies): int
    {
        $ofTheCurrency = $currencies->decimalsOf((string) $share->payment_currency);

        return match (true) {
            $share->payment_type !== WhatAPaymentCovered::WALLET => $ofTheCurrency,
            $share->payment_currency === null => self::PLACES,
            default => max($ofTheCurrency, strlen(explode('.', $paid, 2)[1] ?? '')),
        };
    }

    private static function money(string|float|int|null $amount): Money
    {
        return Money::of(DecimalAmount::canonical($amount) ?? 0);
    }
}
