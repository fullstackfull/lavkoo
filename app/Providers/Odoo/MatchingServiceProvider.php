<?php

namespace App\Providers\Odoo;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: the matching and closing centre. */
class MatchingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/matching.php'));
    }
}
