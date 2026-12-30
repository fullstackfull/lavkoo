<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PrintsInspectionReports;
use App\Console\Commands\Concerns\ReadsAnEvidenceFile;
use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityCheck;
use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityOptions;
use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityReport;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyProbe;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyRunner;
use App\Services\Orders\Reconciliation\OrderMoneyReconciler;
use App\Services\Orders\Reconciliation\OrderReconciliationOptions;
use App\Services\Payments\ChecksOfTheMoney;
use App\Services\Payments\DifferencesOfACheck;
use Closure;
use Illuminate\Console\Command;

/**
 * Proves, on a restored copy and without writing, that what every order says it costs is what its lines add up to, what was captured for it, what its
 * delivery settled and what was given back; the order and payment half of the proof `wallet:reconcile` gives for balances. The session is locked read-only;
 * the report holds counts and sums, by market and by currency, never a name, a contact detail or a row. Exit code 1 while a difference is unexplained.
 */
class OrdersReconcileCommand extends Command
{
    use PrintsInspectionReports;
    use ReadsAnEvidenceFile;

    protected $signature = 'orders:reconcile
        {--explained= : path of a file with one id per line (a # starts a comment): the id of an order, or of a payment no order carries, whose difference an operator has explained with evidence}
        {--list-unexplained=0 : list the ids of up to this many rows under each kind of unexplained difference}
        {--connection= : database connection to inspect (default: the application default)}
        {--expect-database= : refuse to run unless the connected database has exactly this name}
        {--allow-production-read-only : run although APP_ENV is production (it only reads)}
        {--only-new : fail only for a difference that the last run with this option did not find; every difference is still printed}
        {--json : print the report as JSON}';

    protected $description = 'Read-only proof that orders, payments, settlements and refunds agree, by market and by currency, with every difference classed (A to E)';

    protected $help = <<<'HELP'
        Every order, captured payment and refund is read, a page at a time, up to the last one there was when the run began. So is every line and every
        transaction row whose order is not there. Two amounts are compared in the smallest unit of their own currency, and no two currencies are ever added.

        What it cannot judge, and says so instead of passing it:
          - an order that names no currency is read in the base currency of the store (class A)
          - an order that names no currency and was charged in another one: the rate it was charged at was not kept (class B)
          - an order paid in cash, by transfer or at a till has no payment row; one paid from the wallet is judged by wallet:reconcile, and one paid on a
            marketplace by its channel statements (class B)
          - a wallet refund from before a credit named its refund can be found by its amount only (class B)
          - an order that costs nothing and has no line: there is nothing to add up (class B). One that costs something and has no line is a difference
          - whether a gateway really holds what a captured payment says: that is in the statement of the gateway, not in this database

        Class C is rounding the platform's own arithmetic leaves: amounts settled one by one and then added, or cut to the decimals money is shown with. It is
        counted by itself and does not fail the run; it has not been explained either.
        HELP;

    public function handle(ReadOnlyRunner $runner, OrderMoneyReconciler $reconciler): int
    {
        if ($this->option('only-new') && ($this->option('connection') || $this->option('explained'))) {
            $this->error('--only-new remembers what the shop itself has open: it goes with neither --connection nor --explained.');

            return self::FAILURE;
        }

        $differences = new DifferencesOfACheck(check: ChecksOfTheMoney::ORDERS);
        $options = $this->reconciliationOptions(seesEach: $this->option('only-new') ? $differences->add(...) : null);
        if (is_string($options)) {
            $this->error($options);

            return self::FAILURE;
        }

        $report = $runner->run(
            new CompatibilityOptions(
                connection: $this->option('connection') ?: null,
                allowProduction: (bool) $this->option('allow-production-read-only'),
                expectDatabase: $this->option('expect-database') ?: null,
                scope: 'Every order against its lines, its captured payment, the row its delivery settled and its refunds, by market and by currency. Counts and sums only. It proves nothing about traffic that arrives later, and it does not say which side of a difference is right.',
            ),
            static fn (ReadOnlyProbe $probe): array => $reconciler->checks(probe: $probe, options: $options),
        );

        $new = $differences->newOnes();
        if ($this->option('only-new') && !$this->option('json')) {
            array_map($this->line(...), $differences->lines());
        }

        $this->option('json')
            ? $this->printReportAsJson($report)
            : $this->printReportAsTable($report, 'Class E blocks a migration of money. A, B and C are counted so that they can be judged; D needs evidence an operator wrote down. Nothing was written to the database.');

        if (!$this->option('only-new') || $this->couldNotLook(report: $report)) {
            return $report->hasFailures() ? self::FAILURE : self::SUCCESS;
        }
        $differences->remember();

        return $new === [] ? self::SUCCESS : self::FAILURE;
    }

    /** A run that was refused, or that failed at something else than a difference, says nothing about what is open. */
    private function couldNotLook(CompatibilityReport $report): bool
    {
        return array_filter($report->checks, static fn (CompatibilityCheck $check): bool => $check->status === CompatibilityCheck::FAIL && !str_starts_with($check->name, 'class E: ')) !== [];
    }

    /** @return OrderReconciliationOptions|string the options, or what is wrong with the ones the operator gave */
    private function reconciliationOptions(?Closure $seesEach): OrderReconciliationOptions|string
    {
        if (preg_match('/^\d{1,9}$/', (string) $this->option('list-unexplained')) !== 1) {
            return '--list-unexplained must be a whole number that is not negative.';
        }

        $explained = $this->idsTheEvidenceNames(
            pattern: '/^[A-Za-z0-9-]{1,64}$/',
            what: 'rows',
            wrongLine: 'is not the id of an order or of a payment: one id per line, a # starts a comment.',
        );

        return is_string($explained)
            ? $explained
            : new OrderReconciliationOptions(explained: $explained, listUnexplained: (int) $this->option('list-unexplained'), seesEach: $seesEach);
    }
}
