<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilSalesChannelsMigrated;
use App\Enums\OperationalCosts\CostState;
use App\Models\OdooPosting;
use App\Models\OperationalCostEntry;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Accounting\Odoo\OdooEntryAttribution;
use App\Services\Accounting\Odoo\OdooOutbox;
use App\Services\Accounting\Odoo\OdooPostingKey;
use App\Services\Accounting\Odoo\OdooSchema;
use App\Services\DirectSupply\CostOfADirectLine;
use Illuminate\Console\Command;

/**
 * Puts settled costs the application has not queued yet into the Odoo outbox (H2-04).
 *
 * **`OdooOutbox::enqueue()` had no caller outside the tests.** Every piece of the integration existed -- the connection, the chart mapping,
 * the duplicate-proof queue, the draft builder, the drain, the three-way reconciliation -- and nothing ever put a cost INTO the queue by
 * itself, so a shop that switched the whole family on and waited saw nothing reach its accountant. The drain was a button on a screen and
 * `odoo:reconcile` was not scheduled either.
 *
 * **A SWEEP and not an event, deliberately.** A cost settles inside the ledger's own transaction, and enqueueing there would put a second
 * write on a money path for the sake of a few seconds -- and a queue row written in a transaction that then rolls back is a row about a
 * cost that does not exist. The sweep is idempotent by construction: the queue's unique key is
 * `(source_type, source_id, source_version)`, so a cost already queued at its current version is found rather than added
 * ({@see OdooOutbox::enqueue}), and a cost whose figure has since been corrected is a NEW version and so a new row, which is the accounting
 * policy's reversal rather than a second posting.
 *
 * It queues only what may be posted at all: `actual` and `reconciled`. An ESTIMATE is not among them and that is policy, not an omission --
 * `OdooDraftBuilder` refuses one too, so queueing estimates would only fill the queue with rows that can never drain.
 *
 * **It posts nothing and contacts nobody.** Queueing is a row in our own table; whether anything reaches Odoo is the drain's business and
 * its own switches'. So this is safe to schedule before a single draft has ever been created, which is the state every installation is in.
 */
class OdooEnqueueCommand extends Command
{
    use SkipsUntilSalesChannelsMigrated;

    /** The cost states that may be posted at all; the same two `OdooDraftBuilder` will accept. */
    private const POSTABLE_STATES = [CostState::Actual, CostState::Reconciled];

    protected $signature = 'odoo:enqueue
        {--limit=200 : the most entries to queue in one pass, oldest first}
        {--entity= : only the costs of this legal entity; omit for every company the platform keeps books for}';

    protected $description = 'Queue settled costs for Odoo that the application has not queued yet. Writes one row per cost and contacts nobody.';

    public function handle(OdooOutbox $outbox, OdooConnections $connections, OdooEntryAttribution $attribution): int
    {
        if (!config('odoo.enabled')) {
            $this->line('The Odoo integration is switched off (ODOO_ENABLED); nothing to do.');

            return self::SUCCESS;
        }
        if (!config('odoo.auto_enqueue_enabled')) {
            $this->line('Queueing settled costs by itself is switched off (ODOO_AUTO_ENQUEUE_ENABLED); nothing to do.');

            return self::SUCCESS;
        }
        if ($this->notMigratedYet() || !OdooSchema::ready()) {
            $this->line('The Odoo migration has not been run yet; nothing to do.');

            return self::SUCCESS;
        }

        if ($connections->all()->isEmpty()) {
            $this->line('No Odoo connection has been saved yet; nothing to do.');

            return self::SUCCESS;
        }

        $only = $this->option('entity');
        [$candidates, $alreadyThere] = $this->settledCosts((int) $this->option('limit'));
        $queued = 0;
        $noBooks = 0;

        foreach ($candidates as $entry) {
            // **The Odoo company is read PER COST, from the connection that keeps its own company's books** (H2-10). Taking it from one
            // connection would stamp a Kuwaiti cost with the Saudi instance's company id, which is the attribution fault one layer down.
            $entity = $attribution->ofCostEntry($entry);

            if ($only !== null && $only !== '' && (int) ($entity->id ?? 0) !== (int) $only) {
                continue;
            }

            $books = $connections->forEntity($entity?->id);

            if ($books === null) {
                $noBooks++;

                continue;
            }

            // `wasRecentlyCreated` and not a count before and after: `enqueue()` catches the unique-key collision and hands back the row
            // that already covers the fact, so a cost the filter let through and the key refused is counted with the rest of them.
            $outbox->enqueue($entry, (int) $books->setting('company_id', 0) ?: null, (int) $entry->seller_id)->wasRecentlyCreated ? $queued++ : $alreadyThere++;
        }

        $this->line(sprintf(
            '%d settled cost(s) queued; %d were already in the queue at this version%s.',
            $queued,
            $alreadyThere,
            $noBooks === 0 ? '' : sprintf('; %d belong to a company with no Odoo connection', $noBooks),
        ));

        return self::SUCCESS;
    }

    /**
     * The settled costs with no queue row at their CURRENT version, oldest first.
     *
     * The absence is asked by `(source_id, source_version)`, which is the queue's own unique key minus the type, and NOT by the entry id
     * alone: an entry whose figure was corrected has a row for its OLD version and needs one for the new, and matching on the id would
     * decide it was already done. The version is deliberately independent of which company the entry is attributed to -- that is in the
     * reference, not in the version -- so this comparison cannot drift from what `enqueue()` writes.
     *
     * The filter is a convenience, not the guarantee: `enqueue()` catches the collision, so a cost that slips through is still queued once.
     *
     * @return array{0: list<OperationalCostEntry>, 1: int} the costs to queue, and how many settled costs are already there at their
     *         current version -- counted rather than dropped in silence, so a pass that found work and a pass that found none read
     *         differently to whoever is watching the schedule
     */
    private function settledCosts(int $limit): array
    {
        $states = array_map(static fn (CostState $state): string => $state->value, self::POSTABLE_STATES);
        $queued = OdooPosting::query()
            ->where('source_type', OdooPostingKey::SOURCE_COST_ENTRY)
            ->get(['source_id', 'source_version'])
            ->map(static fn (OdooPosting $row): string => $row->source_id . '@' . $row->source_version)
            ->all();

        // The bill of a supplier who sent the goods is the document of the books, and is told as a bill: its costs are not told a second time as entries of their own.
        $settled = OperationalCostEntry::query()->whereIn('state', $states)->where('source', '!=', CostOfADirectLine::SOURCE)->orderBy('id')->get();
        $waiting = $settled->reject(static fn (OperationalCostEntry $entry): bool => in_array(
            $entry->id . '@' . OdooPostingKey::forCostEntry($entry)->sourceVersion,
            $queued,
            true,
        ));

        return [$waiting->take(max(1, $limit))->values()->all(), $settled->count() - $waiting->count()];
    }
}
