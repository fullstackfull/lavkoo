<?php

namespace Tests\Feature\SalesChannels;

use App\Services\SalesChannels\Dispatch\DispatchOutcome;
use App\Models\ChannelOrderDispatch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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
 *  4. a refusal writes no order at all, because the materializer's whole step is one transaction;
 *  5. the MONEY of that market is recorded beside it, on the order and on its lines (D1-06).
 *
 * ## The money, and why a market without it was a defect
 *
 * The market alone was not enough. Every per-order document and every money row of this platform reads `orders.currency_code` and falls back
 * to the platform's settings when it is empty, so a channel order stamped `KW` and nothing else had its dinars printed, totalled and refunded
 * as riyals -- an order labelled with one country and counted in another country's money, which is the same failure the market stamp exists to
 * prevent, one column along. Its lines carried no currency either, while the platform's own checkout labels all four money-row tables.
 *
 * Both halves are now written the way the platform's own checkout writes them: the code and a rate of one from `StorefrontCurrency`, because
 * the channel's amounts ARE in that market's money and were never converted, and the lines from the order's own saved record through
 * `OrderStorefrontSnapshot::stampMoneyRows()`. Nothing new reads the settings, and an order of a market that has no money of its own records
 * its market and no money, which every reader of those columns already treats as "as before".
 *
 * **The teeth.** Two mutations, each reddening the two cases that ask for money and leaving the other five green: `moneyOf()` answering
 * nothing, and the `stampMoneyRows()` call taken out. The five stay green under both because they are about the market and the refusal, which
 * neither mutation touches -- the switch-off case and the inactive-currency case assert the empty columns the mutations produce by accident,
 * and say so here rather than claiming teeth they cannot have.
 */
class ChannelOrderLandsInItsMarketTest extends DispatchTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The real migrations, not hand-made columns: the first brings the currency and the rate with the market, which is what an order of a
        // market has to record, and the second brings them to the money rows the lines are. The money cases below would otherwise be
        // measuring columns this test invented.
        $this->ordersCanRecordTheirMarket();
        (require database_path('migrations/2026_11_27_100000_add_order_currency_to_order_money_rows.php'))->up();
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

    /**
     * How the market stamp ships for an installation that has not switched storefront currencies on: the market is recorded and the money
     * columns stay empty, which is the order of today in every figure it holds.
     */
    public function test_with_the_currency_switch_off_the_market_is_recorded_and_no_money_is(): void
    {
        $this->stampOn();
        $this->marketOfTheAccountIs('KW');

        $outcome = $this->dispatcher()->dispatch($this->placed());

        $this->assertSame(['KW', null, null], $this->whatTheOrderRecorded($outcome->internalOrderId));
        $this->assertSame([[null, null]], $this->whatTheLinesRecorded($outcome->internalOrderId), 'a line was labelled although no order currency was');
    }

    public function test_an_order_of_a_market_that_trades_in_its_own_money_records_that_money_and_so_do_its_lines(): void
    {
        $this->stampOn();
        $this->marketsTradeInTheirOwnMoney();
        $this->marketOfTheAccountIs('KW');

        $outcome = $this->dispatcher()->dispatch($this->placed());

        $this->assertSame(
            ['KW', 'KWD', 1.0],
            $this->whatTheOrderRecorded($outcome->internalOrderId),
            'a Kuwaiti channel order does not say its amounts are dinars, so every document of it prints them as riyals',
        );
        $this->assertSame(
            [['KWD', 1.0]],
            $this->whatTheLinesRecorded($outcome->internalOrderId),
            "the order says dinars and its line says nothing, so the line's own amount is counted by the platform's settings",
        );
    }

    /**
     * The default market, which must keep recording the platform's own money: the stamp is not a licence to leave Saudi orders unlabelled,
     * and the code has to come from the platform's currency settings rather than from the market's name.
     */
    public function test_an_order_of_the_default_market_records_the_platforms_own_money(): void
    {
        $this->stampOn();
        $this->marketsTradeInTheirOwnMoney();
        $this->marketOfTheAccountIs('SA');

        $outcome = $this->dispatcher()->dispatch($this->placed());

        $this->assertSame(['SA', 'SAR', 1.0], $this->whatTheOrderRecorded($outcome->internalOrderId));
        $this->assertSame([['SAR', 1.0]], $this->whatTheLinesRecorded($outcome->internalOrderId));
    }

    /**
     * A market whose currency the platform has switched OFF trades in the platform's money, and the label has to follow the money and not the
     * market's name: an order saying KWD over amounts in riyals is the same defect in the other direction. The market is still recorded,
     * because where the order was sold is not in doubt -- only what its figures are counted in.
     */
    public function test_a_market_whose_currency_is_not_active_records_its_market_and_no_money(): void
    {
        $this->stampOn();
        $this->marketsTradeInTheirOwnMoney();
        DB::table('currencies')->where('code', 'KWD')->update(['status' => 0]);
        Cache::forget('active_currency_list');
        $this->marketOfTheAccountIs('KW');

        $outcome = $this->dispatcher()->dispatch($this->placed());

        $this->assertSame(['KW', null, null], $this->whatTheOrderRecorded($outcome->internalOrderId));
        $this->assertSame([[null, null]], $this->whatTheLinesRecorded($outcome->internalOrderId));
    }

    /**
     * The six markets switched on with their own currency rows, and the money-row columns of the lines, so that a line can be labelled at
     * all. The platform itself stays the single-currency Saudi store the dispatch world builds.
     */
    private function marketsTradeInTheirOwnMoney(): void
    {
        DB::table('currencies')->insert([
            ['id' => 4, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 0.307, 'status' => 1],
            ['id' => 3, 'name' => 'UAE Dirham', 'code' => 'AED', 'symbol' => 'AED', 'exchange_rate' => 3.6725, 'status' => 1],
        ]);

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.AE.active' => true,
        ]);

        Cache::forget('active_currency_list');
        clearWebConfigCacheKeys();
    }

    /**
     * The market, the currency and the rate the order recorded. The rate is read as a number, not as the engine's own spelling of one:
     * `decimal(20,8)` comes back as '1.00000000' from MySQL and MariaDB and as '1' from SQLite, and this test is about the rate, not the
     * driver.
     *
     * @return array{0: ?string, 1: ?string, 2: ?float}
     */
    private function whatTheOrderRecorded(int|string $orderId): array
    {
        $order = DB::table('orders')->where('id', $orderId)->first(['storefront_country', 'currency_code', 'currency_rate']);

        return [$order->storefront_country, $order->currency_code, $order->currency_rate === null ? null : (float) $order->currency_rate];
    }

    /** @return list<array{0: ?string, 1: ?float}> the currency and the rate of each line of the order, in the order they were written */
    private function whatTheLinesRecorded(int|string $orderId): array
    {
        return DB::table('order_details')->where('order_id', $orderId)->orderBy('id')
            ->get(['currency_code', 'currency_rate'])
            ->map(static fn (object $line): array => [$line->currency_code, $line->currency_rate === null ? null : (float) $line->currency_rate])
            ->all();
    }
}
