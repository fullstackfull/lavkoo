<?php

namespace App\Services\Odoo\Taxes;

use App\Services\Odoo\Contracts\RunsByTheClock;
use Illuminate\Console\Scheduling\Schedule;

/** The tax of what was sold is decided once a day, for what nobody asked about yet. */
class OnTheClock implements RunsByTheClock
{
    public function putOn(Schedule $schedule): void
    {
        $schedule->command('odoo:taxes:decide')->dailyAt('04:10')->withoutOverlapping(60)->runInBackground()->when((bool) config('odoo.enabled'));
    }
}
