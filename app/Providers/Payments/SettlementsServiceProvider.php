<?php

namespace App\Providers\Payments;

use App\Services\Payments\Engine\Contracts\SettlementProfiles;
use App\Services\Payments\Settlements\Contracts\ProviderStatements;
use App\Services\Payments\Settlements\Odoo\PaymentsToMatch;
use App\Services\Payments\Settlements\Odoo\SettlementOfPaymentEvents;
use App\Services\Payments\Settlements\ProfilesInForce;
use App\Services\Payments\Settlements\StatementsOfTheImport;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Payments: tariffs, statements, transfers, the wallet of the provider, the bank and the books. */
class SettlementsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SettlementProfiles::class, ProfilesInForce::class);
        $this->app->bindIf(ProviderStatements::class, StatementsOfTheImport::class);
        $this->app->tag([SettlementOfPaymentEvents::class], 'odoo.financial_events');
        $this->app->tag([PaymentsToMatch::class], 'odoo.matching');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/payments/settlements.php'));
    }
}
