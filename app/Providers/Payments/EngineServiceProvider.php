<?php

namespace App\Providers\Payments;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: accounts, assignments, who sells, the choice, attempts, versions of the settings, moving over from the old ones. */
class EngineServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/engine.php'));
    }
}
