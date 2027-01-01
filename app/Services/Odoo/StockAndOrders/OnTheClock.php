<?php

namespace App\Services\Odoo\StockAndOrders;

use App\Services\Odoo\Contracts\RunsByTheClock;
use Illuminate\Console\Scheduling\Schedule;

/** Each of them ends at once while Odoo is off. */
class OnTheClock implements RunsByTheClock
{
    public function putOn(Schedule $schedule): void
    {
        $schedule->command('odoo:read-stock')->everyTenMinutes()->withoutOverlapping(30);
        $schedule->command('odoo:let-holds-go')->everyMinute()->withoutOverlapping(10);
        $schedule->command('odoo:note-sales')->hourlyAt(23)->withoutOverlapping(50);
    }
}
