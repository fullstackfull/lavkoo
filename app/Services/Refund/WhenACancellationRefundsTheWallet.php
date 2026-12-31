<?php

namespace App\Services\Refund;

use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Platform\Policy;
use App\Services\Privacy\ConsentRules;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCountry;
use ArrayAccess;

/**
 * Whether cancelling an order pays the customer's wallet back, and which of the order's money it gives (E-13, finding E04-F10; e:331).
 *
 * Two cancellations behave differently today, and the difference is deliberate rather than accidental: a POS sale paid with the wallet
 * was debited at the counter and cancelling it returns the money, while any other wallet-paid order keeps the debit until somebody
 * refunds it by hand. Which of those is right is the owner's to say -- the automatic answer means an operator's click moves money, and
 * the manual one means a forgotten refund stays with the platform -- so all three answers are reachable here and the default is the
 * platform exactly as it runs today (docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 3).
 *
 * This class holds the rule and the ledger reference. The figures the rule chooses between are {@see WhatAnOrderStillHolds}'s, and
 * carrying the answer out -- the claim, the credit, the audit line, and paying an order back once however often it is cancelled -- is
 * {@see CancellationRefund}'s, which is what every writer of an order's status asks. The reference is keyed on what the order IS and not
 * on the rule, so changing the rule can never make one order's refund look like two.
 *
 * **Paid from the wallet is two words and not one.** Both checkouts write `pay_by_wallet` and only a till writes `wallet`, so a rule that
 * asked for the second alone never covered a website or an app order whatever it was set to.
 */
final class WhenACancellationRefundsTheWallet
{
    /** The name of the rule on the page of operating rules. */
    public const RULE = 'money_of_a_cancelled_order';

    /** The default: only a POS sale paid with the wallet refunds itself, which is the platform as it runs today. */
    public const MANUAL_AS_TODAY = 'manual_as_today';

    /** Option A: every cancelled order that was paid gives the wallet back what the order still holds, whatever it was paid with. */
    public const EVERY_PAID_CANCELLATION = 'every_paid_cancellation';

    /** Option C: automatic where the money came from the wallet, by hand where it has to go back the way it came in. */
    public const WALLET_PAYMENTS_ONLY = 'wallet_payments_only';

    public const RULES = [self::MANUAL_AS_TODAY, self::EVERY_PAID_CANCELLATION, self::WALLET_PAYMENTS_ONLY];

    private const PAID = 'paid';

    private const COUNTER_SALE_PREFIX = 'pos_order_cancel_';

    private const ORDER_PREFIX = 'order_cancel_';

    /** Which rule is in force. What the owner chose in the panel is obeyed first, then the server's own setting. */
    public static function rule(): string
    {
        return (string) app(Policy::class)->get(self::RULE);
    }

    /** What stands while the owner has not decided. An unrecognised value is read as today's behaviour, so a typo in the environment cannot move money. */
    public static function untilTheOwnerDecides(): string
    {
        $named = (string) config('gcc.refunds.when_a_cancellation_refunds_the_wallet');

        return in_array($named, self::RULES, true) ? $named : self::MANUAL_AS_TODAY;
    }

    /**
     * The rule for one order. In the countries where money has to go back the way it was paid, only what the wallet paid goes to the wallet by itself: anything else
     * needs the customer's word ({@see CancellationRefund::payIntoTheWalletAsAgreed()}).
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function ruleFor(array|ArrayAccess $order): string
    {
        $rule = self::rule();

        return $rule === self::EVERY_PAID_CANCELLATION && self::goesBackAsItWasPaid($order) ? self::WALLET_PAYMENTS_ONLY : $rule;
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    public static function goesBackAsItWasPaid(array|ArrayAccess $order): bool
    {
        return ConsentRules::isFixedIn(StorefrontCountry::of((string) (($order[OrderStorefrontSnapshot::COLUMN] ?? null) ?: HomeCountry::code())));
    }

    /**
     * What cancelling this order gives its customer's wallet back, in the amounts the order is stored in: nothing where the rule in force
     * leaves the order to a person, or where the order holds nothing any more.
     *
     * A guest's order never pays a wallet, under any rule ({@see hasAWalletToPay()}). Both options also want the order's payment on record:
     * one that an operator has put back to unpaid says the money never came, and who is owed what is then a person's to find out. Today's
     * rule asks for no such thing and is left as it is.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function storedAmountFor(array|ArrayAccess $order): float
    {
        if (!self::pays($order)) {
            return 0.0;
        }

        $held = WhatAnOrderStillHolds::of($order);

        return self::givesBackOnlyWhatTheWalletPaid($order) ? $held->fromTheWallet : $held->inAll;
    }

    /**
     * Whether the rule in force has cancelling this order pay its customer's wallet at all, whatever the order still holds.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function pays(array|ArrayAccess $order): bool
    {
        return self::hasAWalletToPay($order) && match (self::ruleFor($order)) {
            self::EVERY_PAID_CANCELLATION, self::WALLET_PAYMENTS_ONLY => self::isPaid($order),
            default => self::isACounterSaleFromTheWallet($order),
        };
    }

    /**
     * Whether what came in any other way is left to a person: under the rule that says so, and for an order paid later under every rule. What a
     * provider took of a promise goes back through that provider and what it has not taken is given up there, so a credit would be the same money twice.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function givesBackOnlyWhatTheWalletPaid(array|ArrayAccess $order): bool
    {
        return self::ruleFor($order) === self::WALLET_PAYMENTS_ONLY || app(BnplMode::class)->concerns((string) ($order['payment_method'] ?? ''));
    }

    /**
     * Whether the order is a customer's, who has a wallet to pay. A guest's is not: it carries the GUEST's id in `customer_id`, and the
     * customer who happens to have that number is somebody else. Neither is a walk-in's at the counter, which carries nobody's.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function hasAWalletToPay(array|ArrayAccess $order): bool
    {
        return !($order['is_guest'] ?? false) && (int) ($order['customer_id'] ?? 0) !== 0;
    }

    /**
     * A sale a till took from the wallet, which is the one order whose cancellation has always given the money back.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function isACounterSaleFromTheWallet(array|ArrayAccess $order): bool
    {
        return WhatAnOrderStillHolds::isACounterSale($order) && WhatAnOrderStillHolds::wasPaidFromTheWallet($order);
    }

    /**
     * The reference the ledger row carries. A POS cancellation keeps the reference it has always carried, so a refund already written
     * stays the one the reconciler, the reports and the existing tests know; anything else is an order cancellation and says so.
     *
     * @param array<string, mixed>|ArrayAccess<string, mixed> $order
     */
    public static function referenceFor(array|ArrayAccess $order): string
    {
        return (WhatAnOrderStillHolds::isACounterSale($order) ? self::COUNTER_SALE_PREFIX : self::ORDER_PREFIX) . $order['id'];
    }

    /**
     * Every reference a cancellation of this order can have been written under, for whoever asks whether one has already paid.
     *
     * @return list<string>
     */
    public static function referencesOf(int|string $orderId): array
    {
        return [self::COUNTER_SALE_PREFIX . $orderId, self::ORDER_PREFIX . $orderId];
    }

    /** @param array<string, mixed>|ArrayAccess<string, mixed> $order */
    private static function isPaid(array|ArrayAccess $order): bool
    {
        return ($order['payment_status'] ?? null) === self::PAID;
    }
}
