<?php

namespace Tests\Feature\SalesChannels;

use App\Services\SalesChannels\Dispatch\DispatchOutcome;
use App\Models\ChannelOrderDispatch;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A channel order becomes an order OF ONE MARKET -- the market of the account it came through -- or it is refused (M2-13).
 *
 * A channel order has no cart of ours, no storefront request and no customer, so the only thing on it that knows a market is the account: a
 * Trendyol storefront code, a noon country, an Amazon marketplace. Until this, the order row carried no market at all, and the runbook's own
 * known limits said the materializer sat outside the storefront gate.
 *
 * What is pinned here:
 *
 *  1. with the stamp OFF -- which is how it ships -- a channel order is created exactly as it is today, with no market on the row and
 *     nothing refused;
 *  2. with it on, the order carries the market the ACCOUNT names;
 *  3. an account that names no market has its dispatch REFUSED, and refused rather than stamped with the default storefront: guessing would
 *     put another market's order into Saudi Arabia's inventory and its figures into Saudi Arabia's reports;
 *  4. a refusal writes no order at all, because the materializer's whole step is one transaction.
 */
class ChannelOrderLandsInItsMarketTest extends DispatchTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasColumn('orders', 'storefront_country')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->char('storefront_country', 2)->nullable());
        }
    }

    private function stampOn(): void
    {
        config(['gcc.sales_channels.dispatch.stamp_market' => true]);
    }

    private function marketOfTheAccountIs(?string $market): void
    {
        $settings = (array) $this->account->settings;
        $market === null ? ($settings['storefront_code'] = '') : ($settings['storefront_code'] = $market);
        $this->account->forceFill(['settings' => $settings])->save();
        $this->account->refresh();
    }

    public function test_with_the_stamp_off_the_order_carries_no_market_and_nothing_is_refused(): void
    {
        $outcome = $this->dispatcher()->dispatch($this->placed());

        $this->assertSame(DispatchOutcome::MATERIALIZED, $outcome->state);
        $this->assertNull(
            DB::table('orders')->where('id', $outcome->internalOrderId)->value('storefront_country'),
            'the market was stamped although the switch is off, so a channel order changes before anybody turned it on',
        );
    }

    public function test_with_the_stamp_on_the_order_carries_the_market_of_its_account(): void
    {
        $this->stampOn();
        $this->marketOfTheAccountIs('KW');

        $outcome = $this->dispatcher()->dispatch($this->placed());

        $this->assertSame(DispatchOutcome::MATERIALIZED, $outcome->state);
        $this->assertSame(
            'KW',
            DB::table('orders')->where('id', $outcome->internalOrderId)->value('storefront_country'),
            "the order did not land in the account's own market",
        );
    }

    public function test_an_account_that_names_no_market_is_refused_and_no_order_is_written(): void
    {
        $this->stampOn();
        $this->marketOfTheAccountIs(null);
        $ordersBefore = DB::table('orders')->count();

        $outcome = $this->dispatcher()->dispatch($this->placed());

        $this->assertNotSame(DispatchOutcome::MATERIALIZED, $outcome->state, 'an account with no market still produced an order of some market');
        $this->assertSame($ordersBefore, DB::table('orders')->count(), 'a refused dispatch left an order behind');
        $this->assertSame(
            'account_names_no_market',
            ChannelOrderDispatch::query()->latest('id')->value('reason_code'),
            'the dispatch row does not say why it was refused',
        );
    }
}
