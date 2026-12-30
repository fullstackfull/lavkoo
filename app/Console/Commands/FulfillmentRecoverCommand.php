<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilMigrated;
use App\Services\DeliverySyria\ParcelDispatch;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Support\WorkForTheClock;
use Illuminate\Console\Command;

class FulfillmentRecoverCommand extends Command
{
    use SkipsUntilMigrated;

    protected $signature = 'fulfillment:recover';

    protected $description = 'Do what a checkout left for the clock, route eligible orders, dispatch due fulfillments, reconcile unknown outcomes and cancel for closed orders';

    public function handle(FulfillmentRecovery $recovery, ParcelDispatch $parcels): int
    {
        // The letters of the orders first: a courier that does not answer costs each parcel its whole time limit.
        WorkForTheClock::doWhatWaits(clock: $this);

        // The courier Delivery Syria stands beside the providers and needs none of their switches. Said only where there was something to send.
        if (($tried = $parcels->sendWaiting()) > 0) {
            $this->line("Delivery Syria: {$tried} waiting parcel(s) tried.");
        }

        if (!config('fulfillment.enabled')) {
            $this->line('Fulfillment integrations are disabled (FULFILLMENT_INTEGRATIONS_ENABLED); nothing to do.');

            return self::SUCCESS;
        }
        if ($this->notMigratedYet()) {
            return self::SUCCESS;
        }

        $counts = $recovery->runAll();
        $this->table(['sweep', 'handled'], array_map(static fn (string $sweep, int $count): array => [$sweep, $count < 0 ? 'FAILED (see log)' : $count], array_keys($counts), $counts));

        return min($counts) < 0 ? self::FAILURE : self::SUCCESS;
    }
}
