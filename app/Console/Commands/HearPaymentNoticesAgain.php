<?php

namespace App\Console\Commands;

use App\Services\Payments\Gateways\Notifications\NotificationsDoor;
use Illuminate\Console\Command;

/**
 * Hears again the notifications of the payment providers that came before their attempt was known, or whose question was cut off. It starts no payment and
 * gives nothing back; the provider is asked and the engine is told, which changes nothing for an attempt that is settled. `payments:follow-up` does the
 * same every ten minutes; this is for a person who does not want to wait.
 */
class HearPaymentNoticesAgain extends Command
{
    protected $signature = 'payments:hear-notices-again
                            {--limit=100 : Hear at most this many}
                            {--now : Also those that were tried a moment ago}';

    protected $description = 'Hear again what the payment providers wrote and could not be matched or asked about yet';

    public function handle(NotificationsDoor $door): int
    {
        if (!$door->isOpen()) {
            $this->warn('The tables of payments are not installed yet. Nothing was heard.');

            return self::SUCCESS;
        }
        $limit = max(1, (int) $this->option('limit'));
        $done = $this->option('now') ? $door->hearAgain(limit: $limit, minutesSinceTheLastTry: 0) : $door->hearAgain(limit: $limit);
        $this->info(sprintf('%d heard, %d still waiting.', $done['heard'], $done['kept']));

        return self::SUCCESS;
    }
}
