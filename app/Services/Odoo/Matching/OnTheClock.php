<?php

namespace App\Services\Odoo\Matching;

use App\Services\Odoo\Contracts\RunsByTheClock;
use Illuminate\Console\Scheduling\Schedule;

/** Asked every hour, because each company is compared in the early morning of its own days. It ends at once while no company switched it on. */
class OnTheClock implements RunsByTheClock
{
    public function putOn(Schedule $schedule): void
    {
        $schedule->command('odoo:match')->hourlyAt(40)->withoutOverlapping(180)->runInBackground();
    }
}
