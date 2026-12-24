<?php

namespace App\Services\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Storefront\StorefrontCountry;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Log;

/**
 * Which balance a movement is WRITTEN TO: the account of the market the movement names, for a market that has been switched over, and the
 * one `users` column for every other market and for every movement no market names (E-01's third criterion, GCC-15 slice 4).
 *
 * This is the first slice that moves money somewhere new, and it is the one that makes the criterion true: *a gateway top-up of legal
 * entity X credits only entity X's wallet*. Until now every movement went to the one column and was MIRRORED into its market's account
 * ({@see MarketShadowWrite}), so a Kuwaiti top-up added to the same number a Saudi customer spends -- the mirror recorded where it
 * belonged, and the balance did not.
 *
 * ## It ships writing exactly where the platform writes today
 *
 * `gcc.storefronts.market_accounts.writes_for` is empty, so {@see appliesTo()} answers false for every market and every caller does what
 * it did before, down to the figure on the ledger row.
 *
 * ## Three rules, enforced here rather than trusted to the configuration
 *
 * 1. **A market reads its own account before it writes to it.** A market listed for writes but not for reads is ignored -- writing where
 *    the customer is not shown would have them watch a column the money no longer goes to. So the write list is intersected with
 *    {@see MarketBalanceReader::marketsAnsweringFromTheirAccount()}, and the ordering cannot be got wrong by configuration alone.
 * 2. **The account must already be open.** Opening one inside the writer's transaction is the single thing
 *    `MarketAccountRepository::open` says must not be done, so a movement in a switched-over market with no account is REFUSED: nothing
 *    is written to the account, nothing to the column, and the refusal is logged as the configuration error it is. A market is listed
 *    only after the backfill.
 * 3. **The mirror stands down.** For a market listed here the account is written by the movement itself, so mirroring the same ledger row
 *    would apply it twice.
 *
 * What is NOT decided here: whether a debit is affordable. That is judged before anything is written, against the balance of the market
 * being served ({@see MarketBalanceReader}), which answers that same account for every market this class can apply to -- rule 1 is what
 * makes the question and the write agree.
 */
#[Singleton]
final class MarketBalanceAuthority
{
    public function __construct(
        private readonly CustomerMarketBalances $accounts,
        private readonly MarketBalanceReader $reader,
    ) {
    }

    /** Whether a movement of this market is written to the market's own account instead of the one `users` column: the account is its country's. */
    public function appliesTo(?string $market): bool
    {
        $code = StorefrontCountry::of((string) $market);

        return $code !== ''
            && $this->accounts->isEnabled()
            && in_array($code, $this->marketsWritingToTheirAccount(), true);
    }

    /**
     * The markets whose own account a movement is written to: those configured for it that also READ their own account (rule 1).
     *
     * @return list<string>
     */
    public function marketsWritingToTheirAccount(): array
    {
        $configured = array_map(
            static fn (mixed $code): string => strtoupper(trim((string) $code)),
            (array) config('gcc.storefronts.market_accounts.writes_for'),
        );

        $named = array_values(array_unique(array_filter($configured, static fn (string $code): bool => $code !== '')));

        return array_values(array_intersect($named, $this->reader->marketsAnsweringFromTheirAccount()));
    }

    /** What this customer holds in the market a movement is about to be written to, which is the figure the movement is computed from. */
    public function balanceOf(MarketBalanceKind $kind, int|string $customerId, string $market): float
    {
        return $this->accounts->amount(kind: $kind, customerId: $customerId, market: $market);
    }

    /**
     * The balance a movement is to be judged against: the market's own account where this class applies, and otherwise whatever the
     * caller would have judged it against before -- its one `users` column, or what the market being served reads.
     *
     * The alternative is a callback and not a value because reading it can cost a query, and a market that keeps its own balance must
     * not pay for a figure it is not going to use. Each of the four writers of a customer's money and points asks this, so the rule that
     * a debit is judged against the balance it will be taken FROM lives in one place.
     */
    public function balanceToJudge(MarketBalanceKind $kind, int|string $customerId, ?string $market, Closure $otherwise): float
    {
        return $this->appliesTo($market)
            ? $this->balanceOf(kind: $kind, customerId: $customerId, market: (string) $market)
            : (float) $otherwise();
    }

    /**
     * Applies one movement to the account of the market it names, and answers what that account holds afterwards -- or null when the
     * account refused it, in which case NOTHING has been written and the caller must write nothing either.
     *
     * The caller passes the movement the way it computes it for the column: what it adds (a credit and, on a top-up, the bonus the
     * platform gives with it) less what it takes. A movement of nothing is not an error and needs no account -- the ledger row still
     * records it, as it does today -- so the balance is answered unchanged.
     */
    public function apply(MarketBalanceKind $kind, int|string $customerId, string $market, float $delta): ?float
    {
        if (abs($delta) <= 0.0) {
            return $this->balanceOf(kind: $kind, customerId: $customerId, market: $market);
        }

        $change = $this->accounts->moveOpenAccount(kind: $kind, customerId: $customerId, market: $market, delta: $delta);

        if (!$change->applied) {
            Log::warning('wallet.market_write_refused', [
                'kind' => $kind->value,
                'customer_id' => $customerId,
                'market' => strtoupper(trim($market)),
                'delta' => $delta,
                'refusal' => $change->refusal?->value,
                'because' => $change->refusal?->because(),
            ]);

            return null;
        }

        return $change->amount;
    }
}
