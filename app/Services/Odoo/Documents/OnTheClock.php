<?php

namespace App\Services\Odoo\Documents;

use App\Services\Odoo\Contracts\RunsByTheClock;
use Illuminate\Console\Scheduling\Schedule;

/** The hourly look for money that was written past the models. It ends at once while Odoo is off. */
class OnTheClock implements RunsByTheClock
{
    public function putOn(Schedule $schedule): void
    {
        $schedule->command('odoo:note-money')->hourlyAt(41)->withoutOverlapping(50);
    }
}
