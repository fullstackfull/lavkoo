<?php

namespace App\Providers\Odoo;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: catalogue, prices, customers and suppliers. */
class TradeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/trade.php'));
    }
}
