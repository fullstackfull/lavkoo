<?php

namespace App\Services\Refund;

use App\Services\Storefront\RefundPayout;
use ArrayAccess;

/**
 * Whether cancelling an order pays the customer's wallet back, and how much (E-13, finding E04-F10).
 *
 * Two cancellations behave differently today, and the difference is deliberate rather than accidental: a POS sale paid with the wallet
 * was debited at the counter and cancelling it returns the money, while any other wallet-paid order keeps the debit until somebody
 * refunds it by hand. Which of those is right is the owner's to say -- the automatic answer means an operator's click moves money, and
 * the manual one means a forgotten refund stays with the platform -- so all three answers are reachable here and the default is the
 * platform exactly as it runs today (docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 3).
 *
 * This class holds the rule, the amount and the ledger reference, which both panels asked separately and identically before it existed.
 * Paying once per cancellation is not this class's doing and never was: the move to the status IS the claim (RF-04), one conditional
 * UPDATE inside the refund's own transaction, so two cancels arriving together pay once whichever rule is in force. The reference is
 * keyed on what the order IS and not on the rule, so changing the rule can never make one cancellation look like two.
 *
 * ## What the money is worth (D1-10, criterion 4)
 *
 * The figure was `usdToDefaultCurrency` of the stored amount, which converts a sale again at the rate of the day it is cancelled: an
 * order paid for at 3.75 gives back 300 of a 375 payment once the rate stands at 3.00. Of the six paths on this platform that return
 * money to a customer, two already ask App\Services\Storefront\RefundPayout for the share of the ORIGINAL payment instead -- the
 * refund desk's wallet credit and the record on the refund transaction -- and the two cancellations are this one rule, so both panels
 * are answered here at once. The payout answers null while either of its switches is off, which is how it ships, and for every order it
 * cannot work from, and null is today's figure to the last digit.
 */
final class WhenACancellationRefundsTheWallet
{
    /** The default: only a POS sale paid with the wallet refunds itself, which is the platform as it runs today. */
    public const MANUAL_AS_TODAY = 'manual_as_today';

    /** Option A: every cancelled order with money on it pays the wallet back, whatever it was paid with. */
    public const EVERY_PAID_CANCELLATION = 'every_paid_cancellation';

    /** Option C: automatic where the money came from the wallet, by hand where it has to go back the way it came in. */
    public const WALLET_PAYMENTS_ONLY = 'wallet_payments_only';

    private const CANCELED = 'canceled';

    private const POS = 'POS';

    private const WALLET = 'wallet';

    /** Which rule is in force. An unrecognised value is read as today's behaviour, so a typo in the environment cannot move money. */
    public static function rule(): string
    {
        $named = (string) config('gcc.refunds.when_a_cancellation_refunds_the_wallet');

        return in_array($named, [self::EVERY_PAID_CANCELLATION, self::WALLET_PAYMENTS_ONLY], true) ? $named : self::MANUAL_AS_TODAY;
    }

    /**
     * Whether this status change pays the customer's wallet back.
     *
     * A guest order (customer 0) never does: there is no wallet to pay. Both options also refuse an amount of nothing, so an order that
     * was never paid for cannot write a ledger row worth zero; today's rule carries no such condition and is left exactly as it is.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function refunds(array|ArrayAccess $order, string $newStatus): bool
    {
        if ($newStatus !== self::CANCELED || (int) self::of($order, 'customer_id') === 0) {
            return false;
        }

        $paidWithTheWallet = self::of($order, 'payment_method') === self::WALLET;

        return match (self::rule()) {
            self::EVERY_PAID_CANCELLATION => self::amountFor($order) > 0.0,
            self::WALLET_PAYMENTS_ONLY => $paidWithTheWallet && self::amountFor($order) > 0.0,
            default => $paidWithTheWallet && self::of($order, 'order_type') === self::POS && self::somethingIsStillOwed($order),
        };
    }

    /**
     * What the refund is worth, in the currency the wallet is kept in.
     *
     * Which SHARE of the order is given back is one question ({@see theStoredAmountGivenBack}); what that share is worth in money is
     * another ({@see theShareOfTheOriginalPayment}), and only the second of them can be decided by the rate of a later day. The share is
     * converted at today's rate, exactly as it always has been, unless the payout mechanism answers what the customer actually paid.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function amountFor(array|ArrayAccess $order): float
    {
        $stored = self::theStoredAmountGivenBack($order);

        return self::theShareOfTheOriginalPayment(order: $order, stored: $stored) ?? (float) usdToDefaultCurrency(amount: $stored);
    }

    /**
     * Which share of the order cancelling it gives back, in the amounts the order is stored in.
     *
     * A POS sale paid with the wallet is paid in full at the counter, so the whole order amount is what cancelling it has always
     * credited. Every order the options newly cover gives back what was actually PAID on it, capped at what it costs -- crediting a
     * customer more than they handed over is the one mistake nobody can take back quietly.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    private static function theStoredAmountGivenBack(array|ArrayAccess $order): float
    {
        $orderAmount = (float) self::of($order, 'order_amount');

        return self::isAPosWalletSale($order) ? $orderAmount : min($orderAmount, (float) self::of($order, 'paid_amount'));
    }

    /**
     * That share of what the customer ACTUALLY PAID, when the payout mechanism is what decides the figure, else null.
     *
     * `usdToDefaultCurrency` above applies the rate of the day the cancellation is made to a sale taken at another rate: an order paid
     * for at 3.75 gives back 300 of a 375 payment once the rate stands at 3.00. App\Services\Storefront\RefundPayout answers the other
     * figure -- this cancellation's share of the original payment, in the currency that payment was taken in -- and answers null
     * whenever it is not its to decide: while either of its two switches is off (both are off as shipped), for an order with no payment
     * record to work from, and for a payment in a currency the single wallet balance cannot hold. Null is today's figure, unchanged.
     *
     * The earlier refunds of the same order are subtracted by the payout itself, so a cancellation after a partial refund gives back
     * the rest of the payment rather than the whole of it a second time.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    private static function theShareOfTheOriginalPayment(array|ArrayAccess $order, float $stored): ?float
    {
        $payout = app(RefundPayout::class);
        $statement = $payout->forRefund(order: $order, refund: ['amount' => $stored, 'order_id' => self::of($order, 'id')]);
        $credit = $statement === null ? null : $payout->walletCredit($statement);

        return $credit === null ? null : (float) $credit;
    }

    /**
     * Whether a cancellation still owes the customer anything, asked ONLY where the share of the original payment is what decides the
     * figure.
     *
     * Today's rule asks nothing at all about the amount, and with the payout switched off that stays exactly true: the share is null and
     * this answers true without looking. While the share decides, a POS sale whose payment has already been given back writes nothing --
     * where today it writes the whole amount a second time, into a wallet that has already had it.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    private static function somethingIsStillOwed(array|ArrayAccess $order): bool
    {
        $share = self::theShareOfTheOriginalPayment(order: $order, stored: self::theStoredAmountGivenBack($order));

        return $share === null || $share > 0.0;
    }

    /**
     * The reference the ledger row carries. A POS cancellation keeps the reference it has always carried, so a refund already written
     * stays the one the reconciler, the reports and the existing tests know; anything else is an order cancellation and says so.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function referenceFor(array|ArrayAccess $order): string
    {
        $prefix = self::of($order, 'order_type') === self::POS ? 'pos_order_cancel_' : 'order_cancel_';

        return $prefix . self::of($order, 'id');
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    private static function isAPosWalletSale(array|ArrayAccess $order): bool
    {
        return self::of($order, 'order_type') === self::POS && self::of($order, 'payment_method') === self::WALLET;
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    private static function of(array|ArrayAccess $order, string $key): mixed
    {
        return $order[$key] ?? null;
    }
}
