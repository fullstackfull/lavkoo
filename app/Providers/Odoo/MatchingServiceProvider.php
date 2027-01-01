<?php

namespace App\Providers\Odoo;

use App\Models\ApprovalRequest;
use App\Services\Odoo\Contracts\RunsByTheClock;
use App\Services\Odoo\Matching\OnTheClock;
use App\Services\Odoo\Matching\Proposals;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: the matching and closing centre. */
class MatchingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([OnTheClock::class], RunsByTheClock::TAG);
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/matching.php'));
        ApprovalRequest::updated(Proposals::heard(...));
    }
}
