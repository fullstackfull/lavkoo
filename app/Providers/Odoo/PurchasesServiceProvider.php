<?php

namespace App\Providers\Odoo;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: purchase orders, supplier bills and goods sent straight from the supplier. */
class PurchasesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/purchases.php'));
    }
}
