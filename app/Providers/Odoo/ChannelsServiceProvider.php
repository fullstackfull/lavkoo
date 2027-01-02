<?php

namespace App\Providers\Odoo;

use App\Services\Odoo\Channels\FiguresOfStatements;
use App\Services\Odoo\Channels\Odoo\BankLinesFromOdoo;
use App\Services\Odoo\Channels\Odoo\CarrierTransfersToMatch;
use App\Services\Odoo\Channels\Odoo\SettlementEvents;
use App\Services\Odoo\Channels\Odoo\SettlementRowsToMatch;
use App\Services\Odoo\Channels\Odoo\SettlementsToOdoo;
use App\Services\Odoo\Channels\Odoo\StatementTies;
use App\Services\Odoo\Channels\SourceKind;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Odoo: settlements of marketplaces, gateways and carriers, and the bank. */
class ChannelsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One row for each statement. The payments part gives a gateway's single payments, as a kind of its own, and a shipping company's transfers are read where its statements are kept.
        $rows = [];
        foreach ([SourceKind::Marketplace, SourceKind::Gateway] as $payer) {
            $this->app->bind($rows[] = 'odoo.matching.' . $payer->value . '_settlements', static fn (Application $app): SettlementRowsToMatch => new SettlementRowsToMatch(payer: $payer, figures: $app->make(FiguresOfStatements::class)));
        }
        $this->app->bind($rows[] = 'odoo.matching.' . SourceKind::Carrier->value . '_settlements', CarrierTransfersToMatch::class);

        $this->app->tag($rows, 'odoo.matching');
        $this->app->tag([SettlementEvents::class], 'odoo.financial_events');
        $this->app->tag([SettlementsToOdoo::class], 'odoo.tells');
        $this->app->tag([SettlementsToOdoo::class], 'odoo.writes');
        $this->app->tag([BankLinesFromOdoo::class], 'odoo.hears');
        $this->app->tag([StatementTies::class], 'odoo.ties');
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/admin/odoo/channels.php'));
    }
}
