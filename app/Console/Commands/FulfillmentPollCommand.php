<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilMigrated;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\Providers\Direct\DirectSweep;
use App\Services\Fulfillment\Providers\Oto\OtoSweep;
use Illuminate\Console\Command;

class FulfillmentPollCommand extends Command
{
    use SkipsUntilMigrated;

    protected $signature = 'fulfillment:poll';

    protected $description = 'Ask each provider where its open fulfillments stand (the net under a missed webhook)';

    public function handle(FulfillmentRecovery $recovery, OtoSweep $oto, DirectSweep $direct): int
    {
        if (!config('fulfillment.enabled')) {
            $this->line('Fulfillment integrations are disabled; nothing to do.');

            return self::SUCCESS;
        }
        if ($this->notMigratedYet()) {
            return self::SUCCESS;
        }

        $this->info('Polled ' . ($recovery->pollOpenStatuses() + $oto->run() + $direct->run()) . ' fulfillment(s).');

        return self::SUCCESS;
    }
}
