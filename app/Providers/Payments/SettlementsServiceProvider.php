<?php

namespace App\Providers\Payments;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: tariffs, statements, transfers, the wallet of the provider, the bank and the books. */
class SettlementsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/settlements.php'));
    }
}
