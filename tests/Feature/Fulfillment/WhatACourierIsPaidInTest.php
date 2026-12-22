<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\FulfillmentMoney;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * C-15, finding E11-F02: which currency a courier is actually paid in for a non-Saudi order, and which shipment waits because of it.
 *
 * It was decided (docs/gcc/DECISIONS.md, financial decision 2): the currency of the order's own market, behind one setting that ships as
 * today's behaviour. So both readings are held here. Today's: the configured currency, whatever market the order was sold in, so that
 * switching the rule is a visible change and never a silent one. The chosen one: the stamp, the figures and the cash are the order's own, to
 * the smallest coin its currency has.
 *
 * And under every rule one thing never happens. A carrier's order names no currency, so the figure it is sent is read in the money its
 * account settles in; a shipment whose stamp, figures and account do not name ONE currency is held, not sent, because that figure is the cash
 * a person hands over at the door.
 *
 * That a real checkout of each of the six markets ends in a shipment of its own currency is
 * {@see AShipmentIsStampedWithItsOrdersCurrencyTest}; what each carrier is sent is {@see EachCountrysParcelsTravelOnItsOwnAccountTest}.
 */
class WhatACourierIsPaidInTest extends FulfillmentTestCase
{
    private const CONFIGURED = 'SAR';

    private const KUWAIT = 'KWD';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ordersCanRecordTheirMarket();
        (require database_path('migrations/2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php'))->up();
    }

    /** An order of a market whose customers pay dinars, as the writer of the snapshot records one: its own code, and the rate of an amount nobody converted. */
    private function kuwaitiOrder(array $overrides = []): Order
    {
        return $this->makeOrder(1, $overrides + ['storefront_country' => 'KW', 'currency_code' => self::KUWAIT, 'currency_rate' => 1]);
    }

    private function underRule(string $rule): void
    {
        config(['fulfillment.settlement_currency' => $rule]);
    }

    private function account(ProviderCode $provider = ProviderCode::TorodPoint): ProviderConfig
    {
        return app(ProviderConnectionManager::class)->config($provider);
    }

    private function theAccountSettlesIn(string ...$currencies): void
    {
        $this->enableProvider(ProviderCode::TorodPoint, [WhatACourierIsPaidIn::SETTLEMENT_CURRENCIES => $currencies]);
    }

    /** One line of the order that Torod Point ships, frozen in the money its market sells in, as the checkout freezes it. */
    private function aLineFrozenIn(string $currency, float $total, int $orderId = 1): void
    {
        $this->makeProduct(1, ProviderCode::TorodPoint);
        $this->addLine($orderId, 1, 1, $total, ProviderCode::TorodPoint);
        DB::table('provider_fulfillment_items')->where('order_id', $orderId)->update(['snapshot' => json_encode(['currency' => $currency, 'currency_converted' => true])]);
    }

    private function assess(Order $order): MoneyAssessment
    {
        $lines = ProviderFulfillmentItem::where('order_id', $order->id)->get();

        return app(FulfillmentMoney::class)->assess($order, ProviderCode::TorodPoint, $lines, $lines, $this->account());
    }

    /**
     * Today's answer, which is the finding: a Kuwaiti order is stamped with the configured currency and the dinars its courier collects
     * would be reconciled against riyals. Nothing has paid for this because no non-Saudi provider account has ever been enabled.
     */
    public function test_today_an_order_is_stamped_with_the_configured_currency_whatever_market_sold_it(): void
    {
        $this->assertSame(self::CONFIGURED, WhatACourierIsPaidIn::forOrder($this->kuwaitiOrder(), $this->account()));
    }

    public function test_the_rule_in_force_is_todays_behaviour_until_the_owner_chooses(): void
    {
        $this->assertSame(WhatACourierIsPaidIn::AS_CONFIGURED_TODAY, WhatACourierIsPaidIn::rule());
    }

    /** A typo in the environment cannot move money: anything the class does not recognise is read as today's behaviour. */
    public function test_an_unrecognised_rule_is_read_as_todays_behaviour(): void
    {
        $this->underRule('the_currency_of_the_moon');

        $this->assertSame(WhatACourierIsPaidIn::AS_CONFIGURED_TODAY, WhatACourierIsPaidIn::rule());
        $this->assertSame(self::CONFIGURED, WhatACourierIsPaidIn::forOrder($this->kuwaitiOrder(), $this->account()));
    }

    public function test_option_b_stamps_the_currency_the_customer_was_charged_in(): void
    {
        $this->underRule(WhatACourierIsPaidIn::THE_ORDERS_MARKET);

        $this->assertSame(self::KUWAIT, WhatACourierIsPaidIn::forOrder($this->kuwaitiOrder(), $this->account()));
    }

    /** Every order placed before the storefront snapshot existed names no currency. It keeps the configured one rather than nothing. */
    public function test_option_b_falls_back_to_the_configured_currency_for_an_order_that_names_none(): void
    {
        $this->underRule(WhatACourierIsPaidIn::THE_ORDERS_MARKET);

        $this->assertSame(self::CONFIGURED, WhatACourierIsPaidIn::forOrder($this->makeOrder(2), $this->account()));
    }

    /** The store's own spelling of a currency is never what a provider is sent: this store's riyal is stored as "KSA". */
    public function test_option_b_sends_the_iso_code_and_not_the_stores_spelling(): void
    {
        $this->underRule(WhatACourierIsPaidIn::THE_ORDERS_MARKET);
        $order = $this->makeOrder(3, ['storefront_country' => 'SA', 'currency_code' => 'KSA', 'currency_rate' => 1]);

        $this->assertSame(self::CONFIGURED, WhatACourierIsPaidIn::forOrder($order, $this->account()));
    }

    /** The stamp is only a label. The figures under it are the order's own too: nothing is converted, and the third decimal of a dinar stays. */
    public function test_option_b_states_the_figures_and_the_cash_in_the_orders_own_money(): void
    {
        $this->underRule(WhatACourierIsPaidIn::THE_ORDERS_MARKET);
        $this->theAccountSettlesIn(self::KUWAIT);
        $order = $this->kuwaitiOrder(['order_amount' => 12.345, 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']);
        $this->aLineFrozenIn(currency: self::KUWAIT, total: 10.005);

        $money = $this->assess($order);

        $this->assertNull($money->blockedReason);
        $this->assertSame(self::KUWAIT, $money->currency);
        $this->assertSame(
            ['cash' => 12.345, 'total' => 12.345, 'items' => 10.005, 'the rest' => 2.34],
            ['cash' => $money->codAmount, 'total' => $money->totalAmount, 'items' => $money->itemsTotal, 'the rest' => $money->shippingAllocation],
        );
    }

    /** The writer records one rate for an order in its own money. Nothing here knows what another would mean, so no figure is made of it. */
    public function test_option_b_refuses_an_order_recorded_at_any_other_rate(): void
    {
        $this->underRule(WhatACourierIsPaidIn::THE_ORDERS_MARKET);
        $this->theAccountSettlesIn(self::KUWAIT);

        $money = $this->assess($this->kuwaitiOrder(['currency_rate' => 0.082, 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']));

        $this->assertSame(HoldReason::CURRENCY_UNCONVERTIBLE, $money->blockedReason);
        $this->assertSame(0.0, $money->codAmount, 'and no cash is named');
    }

    /** An order that records no currency was sold in the platform's own unit, and is converted from it under this rule as under today's. */
    public function test_option_b_converts_an_order_that_records_no_currency_as_today(): void
    {
        $this->multiCurrencyUsdBase();
        $order = $this->makeOrder(4, ['order_amount' => 20, 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']);
        $this->aLineFrozenIn(currency: self::CONFIGURED, total: 75, orderId: 4);
        $today = $this->assess($order);
        $this->assertSame([self::CONFIGURED, 75.0], [$today->currency, $today->codAmount], 'twenty dollars, at 3.75');

        $this->underRule(WhatACourierIsPaidIn::THE_ORDERS_MARKET);

        $this->assertEquals($today, $this->assess($order));
    }

    public function test_option_c_stamps_the_currency_the_provider_account_settles_in(): void
    {
        $this->underRule(WhatACourierIsPaidIn::THE_PROVIDER_ACCOUNT);
        $this->theAccountSettlesIn(self::KUWAIT, 'AED');

        $order = $this->kuwaitiOrder();

        $this->assertSame(self::KUWAIT, WhatACourierIsPaidIn::forOrder($order, $this->account()), 'the first one it lists');
        $this->assertSame(self::CONFIGURED, WhatACourierIsPaidIn::forOrder($order, $this->account(ProviderCode::M5azn)), 'an account told nothing settles in the configured currency');
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: string}> the rule, what the account lists, and which of the three does not agree */
    public static function threeThatDoNotNameOneCurrency(): array
    {
        return [
            'dinars, stamped as dinars, on an account that settles in riyals' => [WhatACourierIsPaidIn::THE_ORDERS_MARKET, ['SAR'], 'the account'],
            'the same on an account that lists nothing' => [WhatACourierIsPaidIn::THE_ORDERS_MARKET, [], 'the account'],
            'riyal figures on an account that settles in dinars, under today\'s rule' => [WhatACourierIsPaidIn::AS_CONFIGURED_TODAY, [self::KUWAIT], 'the account'],
            'riyal figures under a dinar stamp' => [WhatACourierIsPaidIn::THE_PROVIDER_ACCOUNT, [self::KUWAIT], 'the stamp'],
            'riyal figures under a dinar stamp, on an account that settles in both' => [WhatACourierIsPaidIn::THE_PROVIDER_ACCOUNT, [self::KUWAIT, 'SAR'], 'the stamp'],
        ];
    }

    /**
     * The rule that protects the money, whichever setting is in force. A dinar figure read by a riyal account is collected in riyals, and a
     * riyal figure under a dinar label is reconciled as dinars. So the shipment waits -- for a reason an operator already knows.
     *
     * @param list<string> $settlesIn
     */
    #[DataProvider('threeThatDoNotNameOneCurrency')]
    public function test_a_shipment_whose_stamp_figures_and_account_do_not_name_one_currency_is_held(string $rule, array $settlesIn, string $whichDisagrees): void
    {
        $this->underRule($rule);
        $this->theAccountSettlesIn(...$settlesIn);

        $this->assertSame(HoldReason::CURRENCY_UNCONVERTIBLE, $this->assess($this->kuwaitiOrder())->blockedReason, "{$whichDisagrees} does not agree");
    }

    /** A line is frozen in the money of its moment. One frozen in riyals cannot be a part of an order that is now counted in dinars. */
    public function test_a_line_frozen_in_other_money_than_its_orders_figures_is_held(): void
    {
        $order = $this->kuwaitiOrder();
        $this->aLineFrozenIn(currency: self::CONFIGURED, total: 100);
        $this->assertNull($this->assess($order)->blockedReason, 'nothing is wrong with it while the rule it was frozen under is in force');

        $this->underRule(WhatACourierIsPaidIn::THE_ORDERS_MARKET);
        $this->theAccountSettlesIn(self::KUWAIT);

        $this->assertSame(HoldReason::CURRENCY_UNCONVERTIBLE, $this->assess($order)->blockedReason);
    }

    /** And the control: with today's rule the stamp, the figures and the account are the same currency, so nothing is ever held for this. */
    public function test_nothing_is_held_for_this_while_todays_rule_is_in_force(): void
    {
        $this->assertNull($this->assess($this->kuwaitiOrder())->blockedReason);
    }

    /** The row says whose money it is from the moment it is routed, and the hold lets go by itself once the account can settle it. */
    public function test_a_routed_shipment_keeps_its_orders_currency_while_it_waits_and_after(): void
    {
        $this->underRule(WhatACourierIsPaidIn::THE_ORDERS_MARKET);
        $this->enableProvider(ProviderCode::TorodPoint);
        $this->kuwaitiOrder(['order_amount' => 30.5]);
        $this->aLineFrozenIn(currency: self::KUWAIT, total: 30.5);

        app(FulfillmentRouter::class)->route(1);

        $shipment = ProviderFulfillment::sole();
        $this->assertSame([FulfillmentStatus::Held, HoldReason::CURRENCY_UNCONVERTIBLE], [$shipment->status, $shipment->hold_reason]);
        $this->assertSame([self::KUWAIT, '30.500'], [$shipment->currency, $shipment->total_amount]);
        $this->assertFalse(app(FulfillmentRouter::class)->reevaluateHold($shipment->id), 'nothing has changed yet');

        $this->theAccountSettlesIn(self::KUWAIT);

        $this->assertTrue(app(FulfillmentRouter::class)->reevaluateHold($shipment->id));
        $this->assertSame([FulfillmentStatus::Pending, null], [$shipment->refresh()->status, $shipment->hold_reason]);
        $this->assertSame([self::KUWAIT, '30.500'], [$shipment->currency, $shipment->total_amount]);
    }
}
