<?php

namespace Tests\Feature\Loyalty;

use App\Services\Loyalty\WhatPointsAreCountedFrom;
use App\Services\Loyalty\WhenADeliveryEarnsPoints;
use App\Utils\CustomerManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A delivery credits no points in a store that holds no factor to convert at, and the order is delivered all the same.
 *
 * The decision of 2026-12-21, taken under the owner's delegation of list C, with the measurement that produced it and the option that
 * was refused: {@see WhatPointsAreCountedFrom}. In one line -- the points question is set aside and recorded; the order's own business
 * goes ahead -- because at all three delivery sites the status, the stock movement, `payment_status = 'paid'`, the shop's settlement
 * and the courier's credit are written BEFORE the conversion is reached, so a refusal there would have to undo a delivery that
 * happened.
 *
 * Driven through the real channels, in the world the referral characterization uses, which is the only fixture in this repository that
 * reaches all three seller-API sites.
 *
 * WHAT THIS CHANGED, in figures rather than in words. One store moves: the one with no `USD` row. There `Convert::default(100)`
 * answered **375.0** -- the default rate applied as though a dollar stood at one riyal -- so a 100-riyal order credited **37 points**
 * where 10 were meant, in silence. It now credits nothing and writes a log line naming the order. The other three unusable stores were
 * a **500** after the books had moved, and are now the same quiet nothing. Every store that can convert is untouched, and three cases
 * below say so with the figure.
 */
class WhatPointsAreCountedFromTest extends TestCase
{
    use BuildsReferralRewardWorld;
    use RestoresLanguageFiles;

    private const CUSTOMER = 2;

    /** 100 riyals of order times the ten-per-hundred rate, under the SAR default that makes `Convert::default` answer 375. */
    private const POINTS_IN_A_CONVERTING_STORE = 37.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $this->buildLoyaltyLedger();
        $this->setSetting(type: 'loyalty_point_status', value: '1');
        $this->setSetting(type: 'loyalty_point_for_each_order', value: '1');
        $this->setSetting(type: 'loyalty_point_item_purchase_point', value: '10');
        config()->set('gcc.loyalty.when_a_delivery_earns_points', WhenADeliveryEarnsPoints::AS_EACH_CHANNEL_DOES_TODAY);
        config()->set(WhenADeliveryEarnsPoints::SELLER_CLAIM_SETTING, false);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the reader itself -------------------------------------------------------------------------------------------

    /**
     * Each store whose factor cannot be worked out, by what is missing from it. The same four
     * {@see \Tests\Feature\Money\AStoreWithNoUsableRateRefusesRatherThanConvertTest} drives, so one list of unusable stores serves the
     * typed-money writers and the loyalty credit alike.
     *
     * @return array<string, array{0: string|null, 1: string}>
     */
    public static function theStoresWithNoUsableRate(): array
    {
        return [
            'the setting names a currency that is not there' => ['1', '999'],
            'no USD row' => [null, '2'],
            'the USD row holds a rate of 0' => ['0', '2'],
        ];
    }

    #[DataProvider('theStoresWithNoUsableRate')]
    public function test_a_store_with_no_usable_rate_counts_points_from_nothing(?string $usdRate, string $setting): void
    {
        $this->aStoreWhose(usdRate: $usdRate, setting: $setting);

        self::assertNull(
            WhatPointsAreCountedFrom::theOrdersMoney(orderId: 100, beforeConversion: 100, surface: 'a_test'),
            'the store holds no factor to convert at, and a figure was handed back anyway',
        );
    }

    public function test_a_store_with_no_default_currency_setting_at_all_counts_points_from_nothing(): void
    {
        $this->setSetting(type: 'currency_model', value: 'multi_currency');
        DB::table('business_settings')->where('type', 'system_default_currency')->delete();
        Cache::flush();

        self::assertNull(WhatPointsAreCountedFrom::theOrdersMoney(orderId: 100, beforeConversion: 100, surface: 'a_test'));
    }

    public function test_a_store_that_can_convert_counts_points_from_the_converted_figure(): void
    {
        $this->useMultiCurrencyWithSarDefault();

        self::assertSame(
            375.0,
            WhatPointsAreCountedFrom::theOrdersMoney(orderId: 100, beforeConversion: 100, surface: 'a_test'),
            'a store with both rows must convert exactly as it always has',
        );
    }

    public function test_the_panels_reader_answers_nothing_in_a_store_with_no_usable_rate(): void
    {
        $this->aStoreWhose(usdRate: '0', setting: '2');

        self::assertNull(WhatPointsAreCountedFrom::theOrdersMoneyAsAPanelConvertsIt(orderId: 100, beforeConversion: 100, surface: 'a_test'));
    }

    public function test_the_panels_reader_converts_exactly_as_it_always_has_where_the_store_holds_a_rate(): void
    {
        $this->useMultiCurrencyWithSarDefault();

        self::assertSame(
            375.0,
            WhatPointsAreCountedFrom::theOrdersMoneyAsAPanelConvertsIt(orderId: 100, beforeConversion: 100, surface: 'a_test'),
            "the panels' own conversion must be exactly what it was",
        );
    }

    /** The single-currency model reads no row and refuses nothing: the shop's money IS the base money, so there is no rate to be missing. */
    public function test_the_single_currency_model_counts_points_from_the_figure_itself(): void
    {
        self::assertSame(100.0, WhatPointsAreCountedFrom::theOrdersMoney(orderId: 100, beforeConversion: 100, surface: 'a_test'));
    }

    /** Setting the points aside is only defensible if it is written down: the log line is the whole of what makes it recoverable. */
    public function test_the_points_set_aside_are_recorded_naming_the_order(): void
    {
        $this->aStoreWhose(usdRate: '0', setting: '2');

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(static fn (string $message, array $context): bool => $message === 'loyalty.the_store_holds_no_rate_to_count_points_from'
                && $context['order'] === '4321'
                && $context['surface'] === 'seller_api_v2.order_detail_status'
                && $context['amount_before_conversion'] === '250');

        WhatPointsAreCountedFrom::theOrdersMoney(orderId: 4321, beforeConversion: 250, surface: 'seller_api_v2.order_detail_status');
    }

    // ---- the three delivery sites ------------------------------------------------------------------------------------

    public function test_every_seller_api_site_delivers_the_order_and_credits_nothing_where_the_store_holds_no_rate(): void
    {
        $this->aStoreWhose(usdRate: '0', setting: '2');

        foreach ($this->everySellerApiSite() as $name => $deliver) {
            $this->anOrderWithAReward(id: 100);
            $deliver(100);

            self::assertSame('delivered', DB::table('orders')->where('id', 100)->value('order_status'), $name . ' refused a delivery over a missing rate');
            self::assertSame(0.0, $this->pointsCredited(), $name . ' credited points at a factor the store does not hold');
            $this->startAgain();
        }
    }

    /** The same three sites, the same orders, in a store that CAN convert: the figure is the one this platform has always credited. */
    public function test_every_seller_api_site_credits_as_it_always_has_where_the_store_holds_a_rate(): void
    {
        $this->useMultiCurrencyWithSarDefault();

        foreach ($this->everySellerApiSite() as $name => $deliver) {
            $this->anOrderWithAReward(id: 100);
            $deliver(100);

            self::assertSame(self::POINTS_IN_A_CONVERTING_STORE, $this->pointsCredited(), $name . ' stopped crediting a store that converts perfectly well');
            $this->startAgain();
        }
    }

    /**
     * The one store whose FIGURE this decision moved, named on its own so that a revert flips it.
     *
     * With no `USD` row, `Convert::default()`'s `?? 1` takes a dollar to be one riyal and answers 375 for a 100-riyal order, so the
     * credit was 37 points rather than the 10 the order is worth -- a wrong figure in a balance, in silence, which is the one outcome
     * no record can repair. It is now nothing, recorded.
     */
    public function test_the_store_with_no_usd_row_credited_thirty_seven_points_for_a_hundred_riyal_order_and_now_credits_nothing(): void
    {
        $this->aStoreWhose(usdRate: null, setting: '2');
        $this->anOrderWithAReward(id: 100);

        $this->deliverThroughSellerApiV2(100);

        self::assertSame(0.0, $this->pointsCredited());
        self::assertSame('delivered', DB::table('orders')->where('id', 100)->value('order_status'));
    }

    /**
     * The two panels, which convert through `usdToDefaultCurrency()` and not `Convert::default()`.
     *
     * They never threw: `defaultCurrencyRate()` falls back to 1.0 and `?? 1`, so a panel credited at a factor the store does not hold
     * in all four stores, quietly. Measured here before the change: **37 points for a 100-riyal order**, the same wrong figure the
     * seller API's third store gave. They ask the question now and credit nothing.
     */
    public function test_the_two_panels_credit_nothing_in_the_same_store_and_deliver_the_order(): void
    {
        $this->aStoreWhose(usdRate: '0', setting: '2');

        foreach ($this->everyPanel() as $name => $deliver) {
            $this->anOrderWithAReward(id: 100);
            $deliver(100);

            self::assertSame('delivered', DB::table('orders')->where('id', 100)->value('order_status'), $name . ' refused a delivery over a missing rate');
            self::assertSame(0.0, $this->pointsCredited(), $name . ' credited points at a factor the store does not hold');
            $this->startAgain();
        }
    }

    /** The panels in a store that CAN convert: their own floor-at-the-currency's-decimals arithmetic is untouched. */
    public function test_the_two_panels_credit_as_they_always_have_where_the_store_holds_a_rate(): void
    {
        $this->useMultiCurrencyWithSarDefault();

        foreach ($this->everyPanel() as $name => $deliver) {
            $this->anOrderWithAReward(id: 100);
            $deliver(100);

            self::assertSame(self::POINTS_IN_A_CONVERTING_STORE, $this->pointsCredited(), $name . ' stopped crediting a store that converts perfectly well');
            $this->startAgain();
        }
    }

    // ---- the fourth site: the refund-request gate --------------------------------------------------------------------

    public function test_the_refund_request_gate_asks_for_no_points_where_the_store_holds_no_rate(): void
    {
        $this->aStoreWhose(usdRate: '0', setting: '2');
        $this->anOrderLineWorth(200.0);

        self::assertSame(0, CustomerManager::countLoyaltyPointForAmount(1), 'a gate that cannot work the figure out refused the request instead of standing aside');
    }

    public function test_the_refund_request_gate_asks_for_the_same_points_it_always_has_where_the_store_holds_a_rate(): void
    {
        $this->useMultiCurrencyWithSarDefault();
        $this->anOrderLineWorth(200.0);

        self::assertSame(75, CustomerManager::countLoyaltyPointForAmount(1), '200 riyals at 3.75 is 750 base units, and ten per hundred of that is 75');
    }

    // ---- the world ---------------------------------------------------------------------------------------------------

    private function aStoreWhose(?string $usdRate, string $setting): void
    {
        $this->setSetting(type: 'currency_model', value: 'multi_currency');
        $this->setSetting(type: 'system_default_currency', value: $setting);

        $usdRate === null
            ? DB::table('currencies')->where('code', 'USD')->delete()
            : DB::table('currencies')->where('code', 'USD')->update(['exchange_rate' => $usdRate]);

        Cache::flush();
    }

    private function anOrderLineWorth(float $price): void
    {
        $this->makeOrder(100, ['payment_status' => 'paid'] + $this->undeliveredVendorOrder());
        DB::table('order_details')->insert([
            'id' => 1, 'order_id' => 100, 'qty' => 1, 'price' => $price, 'discount' => 0, 'tax' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function everyPanel(): array
    {
        return [
            'the admin panel' => fn (int $id) => $this->deliverThroughAdminPanel($id),
            'the vendor panel' => fn (int $id) => $this->deliverThroughVendorPanel($id),
        ];
    }

    private function everySellerApiSite(): array
    {
        return [
            'seller API v2' => fn (int $id) => $this->deliverThroughSellerApiV2($id),
            'seller API v3 order-detail-status' => fn (int $id) => $this->deliverThroughSellerApiV3OrderDetailStatus($id),
            'seller API v3 order-detail-info-update' => fn (int $id) => $this->deliverThroughSellerApiV3UpdateOrderDetails($id),
        ];
    }

    private function anOrderWithAReward(int $id): void
    {
        $this->makeOrder($id, ['payment_status' => 'paid'] + $this->undeliveredVendorOrder());
        DB::table('order_details_rewards')->insert([
            'order_id' => $id, 'order_details_id' => $id, 'reward_type' => 'loyalty_point', 'reward_amount' => 10,
            'reward_delivered' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function startAgain(): void
    {
        foreach (['orders', 'order_details', 'order_details_rewards', 'loyalty_point_transactions', 'order_status_histories', 'order_transactions'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => 0]);
    }

    private function pointsCredited(): float
    {
        return (float) DB::table('loyalty_point_transactions')->sum('credit');
    }

    private function buildLoyaltyLedger(): void
    {
        if (Schema::hasTable('loyalty_point_transactions')) {
            return;
        }

        Schema::create('loyalty_point_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->uuid('transaction_id');
            $table->decimal('credit', 24, 3)->default(0);
            $table->decimal('debit', 24, 3)->default(0);
            $table->decimal('balance', 24, 3)->default(0);
            $table->string('reference', 191)->nullable();
            $table->string('transaction_type', 191)->nullable();
            $table->timestamps();
        });
    }
}
