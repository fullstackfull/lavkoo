<?php

namespace App\Providers\Payments;

use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\Local\Paymob\PurchaseOfAPayment;
use App\Services\Payments\Local\Paymob\TellsWhatIsPaidFor;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: Paymob in Egypt, Paymera and MTN Cash in Syria. */
class LocalGatewaysServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TellsWhatIsPaidFor::class, PurchaseOfAPayment::class);
        $this->app->tag([PaymobConnector::class, PaymeraConnector::class, MtnCashConnector::class], 'payments.connectors');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/local-gateways.php'));
    }
}
