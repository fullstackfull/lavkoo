<?php

namespace App\Console\Commands;

use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\Gateways\Notifications\NotificationsDoor;
use Illuminate\Console\Command;

/**
 * Settles the payments a gateway took and whose customer never came back, and writes the orders of paid payments that have none.
 *
 * `--dry-run` asks the gateways and writes nothing. The schedule runs it every ten minutes while the shop leaves it on.
 */
class FollowUpPayments extends Command
{
    private const NOTICES_AT_ONCE = 100;

    protected $signature = FollowsUpPayments::COMMAND . '
                            {--dry-run : Ask the gateways and write nothing}
                            {--limit= : At most this many payments of each kind}';

    protected $description = 'Ask the gateways about payments nobody came back from, and write the orders of paid payments that have none';

    public function handle(FollowsUpPayments $payments, FollowsAttempts $attempts, NotificationsDoor $notifications): int
    {
        if (!$payments->isOn()) {
            $this->warn('Following up payments is switched off in the panel. Nothing was asked and nothing was written.');

            return self::SUCCESS;
        }

        $isDry = (bool) $this->option('dry-run');
        if (!$isDry) {
            $attempts->follow();
            $notifications->hearAgain(limit: self::NOTICES_AT_ONCE);
        }
        $found = $payments->run(isDry: $isDry, limit: $this->option('limit') === null ? null : max(1, (int) $this->option('limit')));
        if ($found === null) {
            $this->warn('Another run is at work, or the migration of the register has not run yet. Nothing was done.');

            return self::SUCCESS;
        }

        $this->table(array_keys($found), [array_values($found)]);
        if ($isDry) {
            $this->info('Dry run: nothing was written.');
        }

        return self::SUCCESS;
    }
}
