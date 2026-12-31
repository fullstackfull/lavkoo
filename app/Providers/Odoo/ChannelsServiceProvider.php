<?php

namespace App\Providers\Odoo;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: settlements of marketplaces, gateways and carriers, and the bank. */
class ChannelsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/channels.php'));
    }
}
