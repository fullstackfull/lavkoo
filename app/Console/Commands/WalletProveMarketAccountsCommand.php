<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsInspectionReports;
use App\Console\Commands\Concerns\WorksOnTheDatabaseItNames;
use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityOptions;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyProbe;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyRunner;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Wallet\CustomerMarketBalances;
use App\Services\Wallet\ProvenMarketAccounts;
use App\Services\Wallet\Reconciliation\MarketAccountReconciler;
use Illuminate\Console\Command;

/**
 * Proves that the customer accounts of one country hold what its ledgers moved, and records it: the last step before the country may be listed
 * in `gcc.storefronts.market_accounts.writes_for` (E-01, step 4 of docs/gcc/OPEN-E01-DECISION-BRIEF.md).
 *
 * The comparison is the per-country half of `wallet:reconcile`, for this country alone, on a session locked read-only. A difference somebody
 * has explained is a difference still: that customer would be shown the wrong balance. Without `--write` nothing is recorded. The proof ends by
 * itself with the first movement of the country that does not reach its account ({@see ProvenMarketAccounts}), and `--withdraw` ends it by hand.
 */
class WalletProveMarketAccountsCommand extends Command
{
    use PrintsInspectionReports;
    use WorksOnTheDatabaseItNames;

    protected $signature = 'wallet:prove-market-accounts
        {market : the country whose accounts are compared with its ledgers}
        {--write : record the proof when nothing differs (without it nothing is written)}
        {--withdraw : take the recorded proof away; needs --write}
        {--tolerance=0.000001 : the largest difference that is called float residue}
        {--connection= : database connection to work on (default: the application default)}
        {--expect-database= : refuse to run unless the connected database has exactly this name; --write needs it}
        {--allow-production : run although APP_ENV is production}
        {--json : print the report as JSON}';

    protected $description = 'Compare the customer accounts of one country with its ledgers and, with --write, record that nothing differs';

    public function handle(ReadOnlyRunner $runner, MarketAccountReconciler $reconciler, CustomerMarketBalances $balances, ProvenMarketAccounts $proofs): int
    {
        $market = strtoupper(trim((string) $this->argument('market')));
        $refusal = match (true) {
            !in_array($market, StorefrontResolver::fromConfig()->countriesServed(), true) => StorefrontCountry::refusalToFileUnder($market) ?? "{$market} is not one of the configured countries.",
            preg_match('/^\d{1,12}(\.\d{1,8})?$/', (string) $this->option('tolerance')) !== 1 => '--tolerance must be a plain number that is not negative, such as 0.005.',
            $this->option('withdraw') && !$this->option('write') => '--withdraw needs --write.',
            !$balances->isEnabled() => 'The market accounts are off (gcc.storefronts.market_accounts.enabled), so there is nothing to compare.',
            default => null,
        };

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        return $this->onTheDatabaseItNames(fn (): int => $this->prove(runner: $runner, reconciler: $reconciler, proofs: $proofs, market: $market));
    }

    private function prove(ReadOnlyRunner $runner, MarketAccountReconciler $reconciler, ProvenMarketAccounts $proofs, string $market): int
    {
        $refusal = $this->option('write') ? $this->refusalToWriteHere() : null;
        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        if ($this->option('withdraw')) {
            $this->line($proofs->forget($market) ? "The proof of {$market} is withdrawn." : "{$market} had no proof.");

            return self::SUCCESS;
        }

        $report = $runner->run(
            new CompatibilityOptions(
                connection: $this->option('connection') ?: null,
                allowProduction: (bool) $this->option('allow-production'),
                expectDatabase: $this->option('expect-database') ?: null,
                scope: "What the customer accounts of {$market} hold against what its own ledger rows moved, customer by customer.",
            ),
            fn (ReadOnlyProbe $probe): array => $reconciler->checksBeforeListing(probe: $probe, market: $market, tolerance: (float) $this->option('tolerance')),
        );

        $this->option('json')
            ? $this->printReportAsJson($report)
            : $this->printReportAsTable($report, 'A failure above keeps the country on the one balance.');

        if ($report->hasFailures()) {
            $this->error("The accounts of {$market} are not proven. Fill them (wallet:backfill-market-accounts) or settle the differences (wallet:reconcile lists them), then run this again.");

            return self::FAILURE;
        }

        if ($this->option('write')) {
            $proofs->record($market);
        }

        $this->line($this->option('write')
            ? "The accounts of {$market} are proven. Keep the mirror on until the country is listed: a movement that does not reach its account ends the proof."
            : 'Nothing was written. Run it again with --write to record the proof.');

        return self::SUCCESS;
    }
}
