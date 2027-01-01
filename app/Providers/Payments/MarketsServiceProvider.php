<?php

namespace App\Providers\Payments;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: drafts of new markets and what makes them ready. */
class MarketsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/markets.php'));
    }
}
