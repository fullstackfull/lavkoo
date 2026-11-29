<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilSalesChannelsMigrated;
use App\Models\SalesChannelAccount;
use App\Enums\OperationalCosts\CostComponent;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Accounting\Odoo\OdooSchema;
use App\Services\Accounting\Odoo\OdooThreeWayReconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Builds the three-way reconciliation for a period: the channel's own document, our ledger, and Odoo.
 *
 * It READS all three and writes only its own report rows. No cost is recalculated — `OperationalCosts` is the only engine for
 * that — and **no difference is closed**: the report exists to show one, and a command that resolved differences would be
 * agreeing with whichever figure this code happened to trust.
 */
class OdooReconcileCommand extends Command
{
    use SkipsUntilSalesChannelsMigrated;

    protected $signature = 'odoo:reconcile
        {--from= : the first day of the period (default: the first day of last month)}
        {--to= : the last day (default: the last day of last month)}
        {--currency= : the currency to reconcile (default: the money the books of the company are kept in)}
        {--entity= : the legal entity whose books to reconcile; omit for every company the platform keeps books for}
        {--channel= : only this channel; omit for every channel together}
        {--component=* : only these cost components; omit for every one the ledger can produce}';

    protected $description = 'Build the three-way reconciliation (channel document / our ledger / Odoo) for a period. Reads only; closes no difference.';

    public function handle(OdooThreeWayReconciliation $reconciliation, OdooConnections $connections): int
    {
        if (!config('odoo.enabled')) {
            $this->line('The Odoo integration is switched off (ODOO_ENABLED); nothing to do.');

            return self::SUCCESS;
        }
        if ($this->notMigratedYet() || !OdooSchema::ready()) {
            $this->line('The Odoo migration has not been run yet; nothing to do.');

            return self::SUCCESS;
        }

        // EVERY company's books, or the one the run names (H2-10). A scheduled run that reconciled only the platform-wide connection
        // would leave a second company's period never compared, with nothing saying so.
        $books = $this->option('entity') === null || $this->option('entity') === ''
            ? $connections->all()->all()
            : array_filter([$connections->forEntity($this->option('entity'))]);

        if ($books === []) {
            $this->line('No Odoo connection has been saved yet; nothing to do.');

            return self::SUCCESS;
        }

        $from = CarbonImmutable::parse($this->option('from') ?: now()->subMonthNoOverflow()->startOfMonth()->toDateString());
        $to = CarbonImmutable::parse($this->option('to') ?: now()->subMonthNoOverflow()->endOfMonth()->toDateString());
        $components = $this->components();

        foreach ($books as $connection) {
            $this->reconcileOne($reconciliation, $connections, $connection, $from, $to, $components);
        }

        // A disagreement is a thing to look at, not a failure of this command: it did its job by finding one.
        return self::SUCCESS;
    }

    /** @param list<string> $components */
    private function reconcileOne(OdooThreeWayReconciliation $reconciliation, OdooConnections $connections, SalesChannelAccount $connection, CarbonImmutable $from, CarbonImmutable $to, array $components): void
    {
        // **The money the company's BOOKS are kept in, not a global SAR (H2-11).** `--currency=SAR` was the default, so reconciling a
        // Kuwaiti company compared its dinar ledger against a riyal figure and reported a difference that was a unit error. A
        // connection naming no company answers the platform's configured cost currency, which is SAR on this installation, so a
        // one-company platform reconciles exactly as it did.
        $currency = strtoupper(trim((string) $this->option('currency'))) ?: $connections->currencyOf($connection);
        $channel = $this->option('channel') ?: null;
        $disagreements = 0;

        foreach ($components as $component) {
            $row = $reconciliation->build($connection, $from, $to, $component, $currency, $channel === null ? null : (string) $channel);
            $missing = $row->missingLegs();
            if ($row->agrees() && $missing === []) {
                continue;
            }

            $disagreements += $row->agrees() ? 0 : 1;
            $this->line(sprintf(
                '%s: source %s · ledger %s · odoo %s%s%s',
                $component,
                $row->source_amount ?? 'not published',
                $row->ledger_amount ?? 'nothing settled',
                $row->odoo_amount ?? 'not read',
                $row->entries_not_posted > 0 ? sprintf(' · %d not posted', $row->entries_not_posted) : '',
                $missing === [] ? '' : ' · no figure from: ' . implode(', ', $missing),
            ));
        }

        $this->line(sprintf(
            '%s #%d: %d components reconciled in %s for %s..%s; %d disagree.',
            $connection->name,
            $connection->id,
            count($components),
            $currency,
            $from->toDateString(),
            $to->toDateString(),
            $disagreements,
        ));
    }

    /** @return list<string> */
    private function components(): array
    {
        $asked = array_values(array_filter(array_map('strval', (array) $this->option('component'))));
        if ($asked !== []) {
            return $asked;
        }

        return array_map(static fn (CostComponent $component): string => $component->value, CostComponent::cases());
    }
}
