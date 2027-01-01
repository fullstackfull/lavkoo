<?php

namespace App\Providers\Payments;

use App\Services\Payments\Gateways\AccountsOnRecord;
use App\Services\Payments\Gateways\OpensAccounts;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: every gateway that stood before, brought under the engine, and the table of what each can do. */
class GatewaysServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(OpensAccounts::class, AccountsOnRecord::class);
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/gateways.php'));
    }
}
