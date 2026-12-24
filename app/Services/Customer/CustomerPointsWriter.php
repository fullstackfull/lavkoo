<?php

namespace App\Services\Customer;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\LoyaltyPointTransaction;
use App\Models\User;
use App\Services\Loyalty\LoyaltyEarning;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Wallet\MarketBalanceAuthority;
use App\Services\Wallet\MarketBalanceReader;
use Illuminate\Support\Str;

/**
 * The single place a customer's `loyalty_point` balance is read and written, and the one writer of a `loyalty_point_transactions` row
 * that moves points. (`App\Repositories\LoyaltyPointTransactionRepository::add()` still creates a row from one its caller has already
 * built -- the generic create its interface requires -- and nothing in the application calls it.)
 *
 * ## Why there is one
 *
 * There were two near-identical copies of this write -- `App\Repositories\LoyaltyPointTransactionRepository::addLoyaltyPointTransaction`
 * and `App\Utils\CustomerManager::create_loyalty_point_transaction` -- and they did not agree. Both took the customer's row lock, so
 * neither lost a credit; what they lost was each other. Two writers of one customer's points are two answers to every question asked
 * about them, and the questions had already been answered differently once (a refund below zero, the market an order earned in).
 *
 * ## The one difference that was left, and how it is settled here
 *
 * The repository refused a movement of nothing -- `if ($credit == 0 && $debit == 0) return false` -- and `CustomerManager` wrote a row
 * of two zeroes and answered `true`. An order worth less than one point therefore left a ledger row through the seller APIs and none
 * through the panels, for the same order and the same customer. A statement row that records no movement is not a movement, so the
 * refusal is what this writer keeps, and `Tests\Feature\Loyalty\LoyaltyPointCharacterizationTest` carries the flip: the case that
 * pinned the zero-point row was marked `test_current_behaviour` and not endorsed.
 *
 * No live caller reads the answer it changes. The seller endpoints discard it, and the conversion
 * ({@see \App\Services\Loyalty\PointsToWalletConversion}) only ever debits a positive number of points.
 */
final class CustomerPointsWriter
{
    /** The movement types that take points away rather than add them. */
    private const DEBITS = ['point_to_wallet', 'refund_order'];

    /**
     * Moves points into or out of a customer's balance and records it.
     *
     * @param int|null $pointsOfTheOrder the points an `order_place` gives where its caller has counted them ({@see \App\Services\Loyalty\PointsOfADelivery});
     *                                   null counts them here, from the amount
     * @return bool false when the programme's own refusals apply -- nothing to move, no customer, more points than are held, or no
     *              account open in the market the row names -- and true when the movement was written, or when the loyalty programme
     *              is off for the market this belongs to and there was nothing to write.
     */
    public static function write(int|string $customerId, string $reference, string|int|float $amount, string $transactionType, ?LedgerOrigin $origin = null, ?int $pointsOfTheOrder = null): bool
    {
        // Read for the MARKET THE ORDER WAS SOLD IN (E-02, J-V2), and not off the `business_settings` row: both copies of this write
        // were reached from pages and seller endpoints whose request serves no storefront, so both earned at the platform's rate for an
        // order of any market, and a market whose programme is switched off earned points anyway. Only the order knows which market it
        // was sold in, and this is what asks it.
        $earning = app(LoyaltyEarning::class);

        if (!$earning->programmeIsOn(origin: $origin)) {
            return true;
        }

        $credit = 0;
        $debit = 0;
        if ($transactionType === 'order_place') {
            $credit = $pointsOfTheOrder ?? $earning->pointsForAnOrder(amount: $amount, origin: $origin);
        } elseif (in_array($transactionType, self::DEBITS, true)) {
            $debit = $amount;
        }

        // Nothing to move writes nothing: an order worth less than one point, or a type this writer does not know. See the class
        // docblock -- this is the one place the two copies disagreed.
        if ($credit == 0 && $debit == 0) {
            return false;
        }

        return CustomerBalanceLock::apply($customerId, function (User $customer) use ($reference, $transactionType, $credit, $debit, $origin): bool {
            // What stands behind the row (E-05), read BEFORE the two point guards because it is what says which market's points these
            // are: a market switched over for writes (E-01, GCC-15 slice 4) is judged against ITS OWN account -- the balance the
            // movement is about to be made from -- and not against the one column. The market is read off the ROW and not off the
            // request, because the request that reaches here serves no storefront.
            $attribution = app(LedgerAttribution::class)->of(table: (new LoyaltyPointTransaction())->getTable(), origin: $origin);
            $market = (string) ($attribution[MarketBalanceKind::MARKET_COLUMN] ?? '');
            $authority = app(MarketBalanceAuthority::class);
            // The points of the listed countries are in the one column too and are nobody else's: every other market has the rest of it.
            $reader = app(MarketBalanceReader::class);
            $heldInTheMarket = $market !== '' && $reader->answersFromItsAccount($market)
                ? $reader->points($customer, $market)
                : $customer->loyalty_point - $reader->heldByTheListedMarkets(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, underTheCustomersLock: true);
            $pointsHeld = $authority->balanceToJudge(
                kind: MarketBalanceKind::Loyalty,
                customerId: $customer->id,
                market: $market,
                otherwise: static fn (): float => (float) $heldInTheMarket,
            );

            // A refund takes back more points than the customer still holds and the balance goes NEGATIVE: the conversion debit below
            // has always been checked against the balance and the refund debit never was (E-14). What should happen instead -- refuse,
            // clamp, or allow and report -- is the owner's, so the rule is a setting that ships as today's behaviour and this call
            // returns the debit unchanged while it does.
            if ($transactionType === 'refund_order') {
                $allowed = WhenARefundWouldTakePointsBelowZero::debitFor(held: $pointsHeld, debit: (float) $debit);
                if ($allowed === null) {
                    return false;
                }
                $debit = $allowed;
            }

            $movement = $credit - $debit;

            if ($transactionType === 'point_to_wallet' && $pointsHeld + $movement < 0) {
                return false;
            }

            $columnAfter = $customer->loyalty_point + $movement;
            $rowBalance = $heldInTheMarket + $movement;

            if ($movement > 0) {
                $authority->openForACredit(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, market: $market);
            }

            if ($authority->appliesTo($market)) {
                $held = $authority->apply(kind: MarketBalanceKind::Loyalty, customerId: $customer->id, market: $market, delta: $movement);

                // The account refused it, so nothing is written: not the account, not the column, not the ledger row.
                if ($held === null) {
                    return false;
                }

                // The row carries the points of the market the movement was in, because a statement of that market is read against it.
                $rowBalance = $held;
            }

            // And the one column goes on recording every movement exactly as it does today, so no reader of it goes stale and turning
            // `writes_for` off leaves nothing in it that was ever wrong (option 2 of OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md).
            $customer->loyalty_point = $columnAfter;
            $customer->save();

            LoyaltyPointTransaction::query()->create([
                'user_id' => $customer->id,
                'transaction_id' => Str::uuid(),
                'transaction_type' => $transactionType,
                'reference' => $reference,
                'balance' => $rowBalance,
                'credit' => $credit,
                'debit' => $debit,
                'created_at' => now(),
                'updated_at' => now(),
            ] + $attribution);

            return true;
        });
    }
}
