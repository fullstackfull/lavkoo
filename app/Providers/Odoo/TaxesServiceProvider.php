<?php

namespace App\Providers\Odoo;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: the tax decision of every company, market and transaction. */
class TaxesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/taxes.php'));
    }
}
