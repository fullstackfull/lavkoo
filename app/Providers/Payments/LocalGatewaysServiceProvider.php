<?php

namespace App\Providers\Payments;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: Paymob in Egypt, Paymera and MTN Cash in Syria. */
class LocalGatewaysServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/local-gateways.php'));
    }
}
