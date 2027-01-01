<?php

namespace App\Providers\Payments;

use App\Contracts\Repositories\PayPlanSettingsRepositoryInterface;
use App\Repositories\PayPlanSettingsRepository;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: what may be paid later under a price, and the settings of it. */
class PayPlansServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PayPlanSettingsRepositoryInterface::class, PayPlanSettingsRepository::class);
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/plans.php'));
    }
}
