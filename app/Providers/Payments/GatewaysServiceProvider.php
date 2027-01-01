<?php

namespace App\Providers\Payments;

use App\Services\Payments\Gateways\AccountsOnRecord;
use App\Services\Payments\Gateways\GatewaysThatStood;
use App\Services\Payments\Gateways\OpensAccounts;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: every gateway that stood before, brought under the engine, and the table of what each can do. */
class GatewaysServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(OpensAccounts::class, AccountsOnRecord::class);
        $this->app->tag([GatewaysThatStood::class], 'payments.gateways');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/gateways.php'));
        Route::prefix('api')->group(base_path('routes/rest_api/payment_notifications.php'));
    }
}
