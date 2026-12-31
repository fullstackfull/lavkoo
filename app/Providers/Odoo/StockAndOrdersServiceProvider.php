<?php

namespace App\Providers\Odoo;

use App\Services\Odoo\StockAndOrders\Stock\MovesFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\QuantsFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaces;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: stock, reservations, sales orders, fulfilment and physical returns. */
class StockAndOrdersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(StockPlaces::class);
        $this->app->tag([QuantsFromOdoo::class, MovesFromOdoo::class], 'odoo.hears');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/stock-and-orders.php'));

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('odoo:read-stock')->everyTenMinutes()->withoutOverlapping(30);
        });
    }
}
