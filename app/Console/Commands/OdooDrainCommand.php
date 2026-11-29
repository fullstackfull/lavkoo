<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilSalesChannelsMigrated;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Accounting\Odoo\OdooPostingRun;
use App\Services\Accounting\Odoo\OdooPreflightRun;
use App\Services\Accounting\Odoo\OdooSchema;
use App\Services\SalesChannels\Exceptions\ChannelPermissionDenied;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use Illuminate\Console\Command;

/**
 * Works a batch of the Odoo outbox: the same thing the button on the posting screen does, on a schedule (H2-04).
 *
 * The drain existed only as a POST from a screen, so a queue nobody was watching never emptied. The run itself is unchanged -- every row has
 * its reference looked for in Odoo before any create, which is the only uniqueness Odoo can be asked for, and a row whose outcome is unknown
 * waits for a person and is never created from again by a machine.
 *
 * It is behind `ODOO_AUTO_ENQUEUE_ENABLED` with the enqueue it drains, because a schedule that queues without draining and one that drains
 * without queueing are each half a mechanism. Everything further is behind the switches it always was: `external_writes_enabled`,
 * `draft_creation_enabled` and the connection's own write permission and recorded approval, each of which the run asks for itself. So this
 * being scheduled cannot by itself put anything in anybody's books.
 *
 * One connection per run, by entity, so a platform keeping two companies' books drains each through the connection that keeps it (H2-10).
 */
class OdooDrainCommand extends Command
{
    use SkipsUntilSalesChannelsMigrated;

    protected $signature = 'odoo:drain
        {--limit=50 : the most queue rows to work in one pass}
        {--entity= : the legal entity whose books to drain; omit for every company the platform keeps books for}';

    protected $description = 'Work a batch of the Odoo posting queue (asks Odoo for each reference before any create). Honours every Odoo switch.';

    public function handle(OdooPostingRun $run, OdooPreflightRun $preflight, OdooConnections $connections): int
    {
        if (!config('odoo.enabled')) {
            $this->line('The Odoo integration is switched off (ODOO_ENABLED); nothing to do.');

            return self::SUCCESS;
        }
        if (!config('odoo.auto_enqueue_enabled')) {
            $this->line('Draining the outbox by itself is switched off (ODOO_AUTO_ENQUEUE_ENABLED); nothing to do.');

            return self::SUCCESS;
        }
        if ($this->notMigratedYet() || !OdooSchema::ready()) {
            $this->line('The Odoo migration has not been run yet; nothing to do.');

            return self::SUCCESS;
        }

        $books = $this->option('entity') === null || $this->option('entity') === ''
            ? $connections->all()->all()
            : array_filter([$connections->forEntity($this->option('entity'))]);

        if ($books === []) {
            $this->line('No Odoo connection has been saved yet; nothing to do.');

            return self::SUCCESS;
        }

        // EVERY company's books, one connection at a time, because a schedule that drained only the platform-wide connection would leave a
        // second company's queue growing with nothing saying so (H2-10). A run of one is a run of one: the rows of each are claimed and
        // worked under the connection that keeps them.
        foreach ($books as $connection) {
            $this->drainOne($run, $preflight, $connection);
        }

        return self::SUCCESS;
    }

    private function drainOne(OdooPostingRun $run, OdooPreflightRun $preflight, SalesChannelAccount $connection): void
    {
        $named = $connection->name . ' #' . $connection->id;

        try {
            $readiness = $preflight->run($connection);
            if (!$readiness->couldBuildAnEntry()) {
                $this->line($named . ': not ready to build an entry (' . implode(', ', $readiness->readinessCodes()) . ').');

                return;
            }
            $stats = $run->drain($connection, $readiness, (int) $this->option('limit'));
        } catch (ChannelUnavailableException | ChannelPermissionDenied $refused) {
            // A switch, an approval or the connection itself said no. That is the integration working, not a failure of this run, and it
            // must not stop the companies after this one.
            $this->line($named . ': refused — ' . $refused->getMessage());

            return;
        }

        $this->line(sprintf(
            '%s: claimed %d · posted %d · found %d · failed %d · needs a person %d · not postable %d · waiting %d%s',
            $named,
            $stats['claimed'],
            $stats['posted'],
            $stats['found'],
            $stats['failed'],
            $stats['needs_review'],
            $stats['not_postable'],
            $stats['waiting'],
            $stats['stopped'] === null ? '' : ' · stopped: ' . $stats['stopped'],
        ));
    }
}
