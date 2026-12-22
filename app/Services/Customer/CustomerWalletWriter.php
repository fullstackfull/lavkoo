<?php

namespace App\Services\Customer;

use App\Models\BusinessSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Wallet\WalletOverdraft;
use Illuminate\Support\Str;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\LedgerOrigin;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\MarketBalanceAuthority;
use App\Services\Wallet\MarketBalanceReader;

/**
 * The single place a customer's `wallet_balance` is read and written, and the only writer of `wallet_transactions`.
 *
 * ## Why there is one
 *
 * There were four near-identical copies of this write — App\Traits\CustomerTrait::createWalletTransaction,
 * App\Utils\OrderManager::createWalletTransaction, App\Utils\CustomerManager::create_wallet_transaction and
 * App\Repositories\WalletTransactionRepository::addWalletTransaction — and each read the balance BEFORE opening its
 * transaction and without locking the customer's row. Two concurrent credits therefore both read the same figure and each wrote
 * its own total: the later write replaced the earlier one, the ledger kept both rows, and a credit was gone from the account.
 * Here the balance is read inside the transaction with the customer's row locked (CustomerBalanceLock), so a second writer
 * waits for the first to commit and then reads what it wrote.
 *
 * ## The row agrees with the balance
 *
 * All four copies wrote `balance = previous + credit - debit` onto the ledger row while setting the account to
 * `previous + bonus + credit - debit`. For an `add_fund` that earned a bonus the row understated the account by exactly that
 * bonus — visible on the admin wallet report, which prints the bonus and the balance on one line, and in the add-fund email,
 * which prints the row's balance as the customer's new balance. Here the row carries the balance the account ends with.
 *
 * Rows written before this are NOT rewritten and keep the understated figure. They stay reconcilable, because `admin_bonus` is
 * on the row in both eras: summing `credit + admin_bonus - debit` over a customer's rows reaches their balance across the
 * boundary. What cannot be done from the row alone is tell an old `add_fund` row from a new one.
 */
final class CustomerWalletWriter
{
    /**
     * The transaction types whose callers are handed the row rather than `true`.
     *
     * `order_refund` is absent because the one copy that served it returned `true`, and both of its callers ignore the answer.
     * The asymmetry is inherited, not chosen.
     */
    private const RETURNS_THE_ROW = [
        'add_fund',
        'add_fund_by_admin',
        'due_payment_for_order',
        'loyalty_point',
        'order_place',
        'return_order_amount_by_admin',
    ];

    /**
     * Moves money into or out of a customer's wallet and records it, or answers false and moves nothing.
     *
     * @return bool|WalletTransaction the row for the types above, `true` for the rest, and false when the wallet is switched
     *                                off, the customer does not exist, or the write failed and was rolled back.
     */
    public static function write(int|string $customerId, WalletPosting $posting, ?LedgerOrigin $origin = null): bool|WalletTransaction
    {
        // `->value('value')` rather than `->first()->value`: the latter reads a property on null wherever the row was never written,
        // which `HandleExceptions` raises as an ErrorException -- a 500 on this method's own first line, where its contract above
        // promises `false`. `value()` answers null for no row and `null != 1` holds, so an unseeded installation refuses the movement
        // rather than crashing on it.
        //
        // NOT `getWebConfig()`, which is the remedy the same shape took in `RestAPI/v3/seller/POSController::get_invoice`. That accessor
        // answers from `Cache::remember(CACHE_BUSINESS_SETTINGS_TABLE, CACHE_FOR_3_HOURS, ...)` -- the whole table, cached for three
        // hours -- and a gate on money is not a thing to read from a snapshot: an operator switching the wallet off would go on being
        // ignored for up to three hours. Measured: swapping this line to `getWebConfig` turned
        // AHandMadeWalletCreditRecordsItselfTest::test_the_balance_on_the_line_is_the_one_of_the_account_the_credit_was_written_to from
        // green to a refused credit, because the cache held a snapshot taken before that world wrote its row. A till refusal tolerates
        // the staleness; a ledger write does not.
        //
        // AND NOT `->value('value')`, which this line was for one commit. It is null-safe and current, and it answers the same thing --
        // but it issues a DIFFERENT STATEMENT (`select "value" from ...` where `first()` issues `select * from ... limit 1`), and a
        // refund payout's statements are pinned byte for byte by
        // {@see \Tests\Feature\Storefront\RefundGivesBackTheOriginalPaymentTest::test_with_the_switch_off_both_routes_do_exactly_the_work_the_base_did}.
        // That case went red on the change and the count assertion beside it stayed green, which is exactly what it is built to say: the
        // same number of statements, one of them not the one the base issued. `?->` keeps the statement the base recorded and makes the
        // property read safe, so the gate is current, null-safe and silent on the pinned path, all three.
        if (BusinessSetting::where('type', 'wallet_status')->first()?->value != 1) {
            return false;
        }

        return CustomerBalanceLock::apply($customerId, function (User $customer) use ($posting, $origin): bool|WalletTransaction {
            // A debit never takes a wallet below nothing. The balance is read under the customer's row lock just above, so this
            // judges the figure the write is about to be made from, not one another writer has since moved. Every other wallet
            // writer on the platform asks the same question in the same place (WalletTransactionRepository, CustomerManager,
            // CustomerTrait), and this one answers the six callers that now come through here.
            // The balance a debit is judged against is the one of the market being served: its own account's once that market has been
            // switched over, and this same column for every other market and for every write no storefront serves -- a queue worker, a
            // panel, a console command (E-01). WHERE the movement is then written follows the same account for a market switched over for
            // writes as well, which is what makes the question and the write agree ({@see MarketBalanceAuthority}).
            $transaction = new WalletTransaction();
            $transaction->user_id = $customer->id;
            $transaction->transaction_id = Str::uuid();
            $transaction->reference = $posting->reference;
            $transaction->transaction_type = $posting->transactionType;
            $transaction->payment_method = $posting->paymentMethod;
            $transaction->credit = $posting->credit;
            $transaction->debit = $posting->debit;
            $transaction->admin_bonus = $posting->bonus;
            $transaction->created_at = now();
            $transaction->updated_at = now();

            // What stands behind the row (E-05), as the other four writers record it. Dormant until its migration runs: of()
            // answers [] while none of the attribution columns exist. Written AFTER the overdraft guard and inside the balance
            // lock, so it records the write rather than deciding it.
            $transaction->fill(app(LedgerAttribution::class)->of(table: $transaction->getTable(), origin: $origin));

            // WHICH balance this movement is read from and written to: the account of the market the ROW names, for a market that has
            // been switched over for writes, and this same column for every other market and for every movement no market names (E-01,
            // GCC-15 slice 4). The market is read off the row rather than off the request, so the guard below, the write, and the mirror
            // that follows them cannot disagree about which market a movement was in -- a gateway reports a top-up back in a request
            // that serves no storefront, and only the row knows which market the payment was started in.
            $market = (string) ($transaction->{MarketBalanceKind::MARKET_COLUMN} ?? '');
            $authority = app(MarketBalanceAuthority::class);
            $movement = $posting->bonus + $posting->credit - $posting->debit;
            $marketKeepsItsOwnBalance = $authority->appliesTo($market);

            // A debit never takes a wallet below nothing, and the balance it is judged against is the one it is about to be taken from:
            // the market's own account for a market switched over for writes, and otherwise what the market being served reads -- its own
            // account once that market reads from it, and this column for every other market and for every write no storefront serves, a
            // queue worker, a panel, a console command. Read under the customer's row lock, so it judges the figure the write is made
            // from and not one another writer has since moved; the account path judges again inside the account's own lock, which is the
            // one that cannot be raced. Cast because the balance of a customer whose column was never filled is null, and nothing
            // recorded is nothing to spend.
            //
            // A posting whose amounts are already in the stored unit settles both balances to the cent, which is what the checkout's
            // wallet payment has always done with the figures it holds; every other posting is left at the precision it arrives in.
            // The places are the ones that payment itself was rounded at, two as it ships: a debit of 10.015 dinars taken from 150 and
            // settled at two would leave 139.99 where 139.985 is left, and no refund could bring the balance back to where it was (e:331).
            $settle = static fn (float $balance): float => $posting->settlesBalancesToTwoPlaces
                ? round($balance, WalletOrderDebit::places())
                : $balance;

            $balanceBefore = $authority->balanceToJudge(
                kind: MarketBalanceKind::Wallet,
                customerId: $customer->id,
                market: $market,
                otherwise: static fn (): float => $settle((float) app(MarketBalanceReader::class)->wallet($customer)),
            );

            if (WalletOverdraft::refuses($balanceBefore, $posting->debit)) {
                return false;
            }

            $columnAfter = $settle((float) $customer->wallet_balance + $movement);
            $transaction->balance = $columnAfter;

            if ($marketKeepsItsOwnBalance) {
                $held = $authority->apply(kind: MarketBalanceKind::Wallet, customerId: $customer->id, market: $market, delta: $movement);

                // The account refused it -- there is none open in that market -- so nothing is written here either: not the account, not
                // the column, not the ledger. The refusal is logged by the authority as the configuration error it is.
                if ($held === null) {
                    return false;
                }

                // The row carries the balance of the market the movement was in, because a statement of that market is read against it.
                $transaction->balance = $held;
            }

            // The one column goes on recording every movement exactly as it does today, switched-over market or not: it is the platform's
            // one total, every reader of it keeps the figure it has always read, and turning `writes_for` off leaves nothing in it that
            // was ever wrong. What a switched-over market changes is which balance is READ, JUDGED and REPORTED as that market's --
            // its own account's -- and not whether this column goes on being kept (E-01, option 2 of
            // docs/gcc/OPEN-E01-WHICH-BALANCE-IS-THE-AUTHORITY.md).
            $customer->wallet_balance = $columnAfter;
            $customer->save();

            $transaction->save();

            return in_array($posting->transactionType, self::RETURNS_THE_ROW, true) ? $transaction : true;
        });
    }

    /**
     * The common case: a type and an amount in the store's own currency, shaped by WalletPosting::of().
     *
     * Two kinds of figure do not come through here. A count of loyalty points is not an amount, and has two formulas the caller has to
     * choose between. And a figure the platform STORES is in the balance's unit already, where this would divide it by the rate
     * ({@see HowAStoredFigureReachesTheWallet}).
     *
     * @param array<string, mixed>|object $paymentData
     */
    public static function record(int|string $customerId, float $amount, string $transactionType, ?string $reference = null, array|object $paymentData = [], ?LedgerOrigin $origin = null): bool|WalletTransaction
    {
        return self::write(
            customerId: $customerId,
            posting: WalletPosting::of(
                transactionType: $transactionType,
                amount: $amount,
                reference: $reference,
                paymentData: $paymentData,
            ),
            origin: $origin,
        );
    }
}
