<?php

namespace App\Providers\Odoo;

use App\Services\Odoo\Contracts\RunsByTheClock;
use App\Services\Odoo\Contracts\StandsInTheSidebar;
use App\Services\Odoo\Taxes\InTheSidebar;
use App\Services\Odoo\Taxes\Matching\TaxesToMatch;
use App\Services\Odoo\Taxes\OnTheClock;
use App\Services\Odoo\Taxes\TaxFinancialEvents;
use App\Services\Odoo\Taxes\Ties\HearsTaxes;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: the tax decision of every company, market and transaction. */
class TaxesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([OnTheClock::class], RunsByTheClock::TAG);
        $this->app->tag([InTheSidebar::class], StandsInTheSidebar::TAG);
        $this->app->tag([HearsTaxes::class], 'odoo.hears');
        $this->app->tag([TaxFinancialEvents::class], 'odoo.financial_events');
        $this->app->tag([TaxesToMatch::class], 'odoo.matching');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/taxes.php'));
    }
}
