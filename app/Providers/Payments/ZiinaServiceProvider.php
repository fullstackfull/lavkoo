<?php

namespace App\Providers\Payments;

use App\Services\Payments\Ziina\ZiinaConnector;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: the connector of Ziina, for every shop. */
class ZiinaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(ZiinaConnector::class, 'payments.connectors');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/ziina.php'));
    }
}
