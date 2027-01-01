<?php

namespace App\Providers\Odoo;

use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\Corrections\TellsCreditNotes;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\NoTaxIsDecided;
use App\Services\Odoo\Documents\Invoicing\TellsInvoices;
use App\Services\Odoo\Documents\Payments\TellsPayments;
use App\Services\Odoo\Documents\Payments\TellsRefunds;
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
        $this->app->tag([TellsInvoices::class, TellsCreditNotes::class, TellsPayments::class, TellsRefunds::class], 'odoo.tells');
        $this->app->tag([DocumentWrites::class], 'odoo.writes');
        $this->app->bindIf(SaysTheTaxOfALine::class, NoTaxIsDecided::class);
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
