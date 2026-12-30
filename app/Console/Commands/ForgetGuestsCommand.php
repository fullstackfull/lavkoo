<?php

namespace App\Console\Commands;

use App\Services\Privacy\ForgottenGuests;
use Illuminate\Console\Command;

/** Made to run every night. */
class ForgetGuestsCommand extends Command
{
    protected $signature = 'gcc:guests:forget {--dry-run : Say what would go and change nothing}';

    protected $description = 'Take the network address off visitors after the days the owner names (30), and take visitors away who have no cart, order or address, once the owner has named days for that';

    public function handle(ForgottenGuests $guests): int
    {
        $apply = !$this->option('dry-run');
        $addresses = $guests->takeOffTheAddresses(apply: $apply);
        $gone = $guests->takeAwayThoseWithNothing(apply: $apply);
        $would = $apply ? '' : ' would be';

        $this->info("{$addresses} network address(es){$would} taken off. " . ($gone === null ? 'No visitor is taken away: no days are named for it in the operating rules.' : "{$gone} visitor(s) with nothing{$would} taken away."));

        return self::SUCCESS;
    }
}
