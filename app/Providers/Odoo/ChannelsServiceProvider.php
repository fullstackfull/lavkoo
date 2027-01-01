<?php

namespace App\Providers\Odoo;

use App\Services\Odoo\Channels\FiguresOfStatements;
use App\Services\Odoo\Channels\Odoo\BankLinesFromOdoo;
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
        // The rows of a gateway are given by the payments part, payment by payment.
        $payers = [SourceKind::Marketplace, SourceKind::Carrier];
        $rows = array_map(static fn (SourceKind $payer): string => 'odoo.matching.' . $payer->value . '_settlements', $payers);
        foreach ($payers as $index => $payer) {
            $this->app->bind($rows[$index], static fn (Application $app): SettlementRowsToMatch => new SettlementRowsToMatch(payer: $payer, figures: $app->make(FiguresOfStatements::class)));
        }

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
