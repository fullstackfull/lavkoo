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
 * A movement of such a market goes to its account AND to the one column, which stays the total of everything (E-01, option 2): every other
 * market reads that column less what the listed markets hold ({@see MarketBalanceReader}), so none of them sees or spends this one's money.
 *
 * ## It ships writing exactly where the platform writes today
 *
 * `gcc.storefronts.market_accounts.writes_for` is empty, so {@see appliesTo()} answers false for every market and every caller does what
 * it did before, down to the figure on the ledger row.
 *
 * ## Four rules, enforced here rather than trusted to the configuration
 *
 * 1. **A market reads its own account before it writes to it.** A market listed for writes but not for reads is ignored -- writing where
 *    the customer is not shown would have them watch a column the money no longer goes to. So the write list is intersected with
 *    {@see MarketBalanceReader::marketsAnsweringFromTheirAccount()}, and the ordering cannot be got wrong by configuration alone.
 * 2. **The accounts of the market are proven.** They were filled, and what they hold was found equal to what their ledger moved
 *    ({@see ProvenMarketAccounts}). A market listed without that proof is not switched over, and the log names the command that gives it one.
 * 3. **A credit opens the account and a debit never does.** The proof is what makes it right to open one at nothing: whoever has none, held
 *    nothing there. A debit where there is no account is refused, and nothing is written anywhere.
 * 4. **The mirror stands down.** For a market listed here the account is written by the movement itself, so mirroring the same ledger row
 *    would apply it twice.
 *
 * What is NOT decided here: whether a debit is affordable. That is judged before anything is written, against the balance of the market
 * being served ({@see MarketBalanceReader}), which answers that same account for every market this class can apply to -- rule 1 is what
 * makes the question and the write agree.
 */
#[Singleton]
final class MarketBalanceAuthority
{
    /** @var array<string, true> the listed markets this process has already said are not proven */
    private array $reportedAsUnproven = [];

    public function __construct(
        private readonly CustomerMarketBalances $accounts,
        private readonly MarketBalanceReader $reader,
        private readonly ProvenMarketAccounts $proofs,
    ) {
    }

    /** Whether a movement of this market is written to the market's own account instead of the one `users` column: the account is its country's. */
    public function appliesTo(?string $market): bool
    {
        $code = StorefrontCountry::of((string) $market);

        return $code !== ''
            && $this->accounts->isEnabled()
            && in_array($code, $this->marketsListedForBoth(), true)
            && $this->isProven($code);
    }

    /**
     * The markets whose own account a movement is written to: those configured for it that also READ their own account (rule 1) and whose
     * accounts are proven (rule 2).
     *
     * @return list<string>
     */
    public function marketsWritingToTheirAccount(): array
    {
        return array_values(array_filter($this->marketsListedForBoth(), $this->isProven(...)));
    }

    private function isProven(string $code): bool
    {
        if ($this->proofs->holds($code)) {
            return true;
        }

        if (!isset($this->reportedAsUnproven[$code])) {
            $this->reportedAsUnproven[$code] = true;
            Log::error('wallet.market_listed_without_proof', [
                'market' => $code,
                'because' => 'the accounts of this market were not proven, so it still writes to the one balance: run wallet:prove-market-accounts ' . $code . ' --write',
            ]);
        }

        return false;
    }

    /** @return list<string> */
    private function marketsListedForBoth(): array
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
     * Opens the account a credit is about to be put into, where this customer has none in that market yet (rule 3). It is called with the
     * customer's row locked, which is what keeps two first credits of one customer apart. A market that is still being mirrored gets its new
     * customers an account the same way, once it is proven: without one the mirror would refuse, and the market could never be listed.
     */
    public function openForACredit(MarketBalanceKind $kind, int|string $customerId, ?string $market): void
    {
        $code = StorefrontCountry::of((string) $market);

        if ($code === '' || !$this->accounts->isEnabled() || $this->accounts->hasAccount(kind: $kind, customerId: $customerId, market: $code)) {
            return;
        }

        if ($this->appliesTo($code) || (app(MarketShadowWrite::class)->isEnabled() && $this->proofs->holds($code))) {
            $this->accounts->openWith(kind: $kind, customerId: $customerId, market: $code, amount: 0.0);
        }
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
