<?php

namespace App\Services\Odoo\Expenses;

use App\Console\Commands\Odoo\WriteExpenseDraftsOfContracts;
use App\Services\Odoo\Contracts\RunsByTheClock;
use Illuminate\Console\Scheduling\Schedule;

/** Asked every day and answered with nothing while the contracts are switched off. */
class OnTheClock implements RunsByTheClock
{
    public function putOn(Schedule $schedule): void
    {
        $schedule->command(WriteExpenseDraftsOfContracts::class)->dailyAt('03:25')->withoutOverlapping()->onOneServer();
    }
}
