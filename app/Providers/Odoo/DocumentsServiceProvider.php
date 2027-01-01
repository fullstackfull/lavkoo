<?php

namespace App\Providers\Odoo;

use App\Services\Odoo\Documents\Register\DocumentEvents;
use App\Services\Odoo\Documents\Register\EventsOfTheOtherParts;
use App\Services\Odoo\Documents\Register\FinancialEventRegister;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: customer invoices, credit notes, payments, refunds, commissions, balances and the register of financial events. */
class DocumentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([DocumentEvents::class], 'odoo.financial_events');
        $this->app->bind(FinancialEventRegister::class, static fn (Application $app): FinancialEventRegister => new FinancialEventRegister(
            declared: $app->tagged('odoo.financial_events'),
            proposed: $app->make(EventsOfTheOtherParts::class),
        ));
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/documents.php'));
    }
}
