<?php

namespace App\Providers\Payments;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: the settings pages, the preview, the history and the permissions. */
class PanelServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/panel.php'));
    }
}
