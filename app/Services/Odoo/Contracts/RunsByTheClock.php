<?php

namespace App\Services\Odoo\Contracts;

use Illuminate\Console\Scheduling\Schedule;

/** Puts the commands of one part on the clock of the shop, where the monitoring page sees them too. Tag: `odoo.clock`. */
interface RunsByTheClock
{
    public const TAG = 'odoo.clock';

    public function putOn(Schedule $schedule): void;
}
