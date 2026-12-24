<?php

namespace Tests\Feature\SalesChannels;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\ChannelOrderDispatch;
use App\Models\ExternalOrderMapping;
use App\Models\IntegrationSetting;
use App\Models\ProviderFulfillmentItem;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\SalesChannels\Dispatch\DispatchOutcome;
use App\Services\Shipping\OrderShippingDecision;
use App\Services\Storefront\StorefrontCatalog;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMarketplaceOrdersOfAMarket;

/**
 * A marketplace order becomes an order OF ONE MARKET, the one its channel account sells in, with the company that sells there and the money of that
 * market, or it is not made (M2-13, A1-13, D1-06).
 *
 * A marketplace order has no cart of ours, no storefront request and no customer, so the only thing on it that knows a market is the account: a
 * Trendyol storefront, a noon country, an Amazon marketplace. All of it is behind `gcc.sales_channels.dispatch.stamp_market`, which ships off, and
 * the first two tests hold what off means.
 *
 * With the switch on, everything that could make the row say something untrue is a refusal: the account names no market, the delivery is where no
 * route is open to from there, the order is in another currency than its market's own or that currency is not in force here, companies are registered
 * and none sells there, the goods are another market's, or the buyer cannot be reached where the parcel goes. All but the last two are known before
 * anything about the buyer is read. A Saudi account hears of its own refusals in the words it always did.
 */
class ChannelOrderLandsInItsMarketTest extends DispatchTestCase
{
    use BuildsMarketplaceOrdersOfAMarket;

    private const SAYS_NOTHING = ['market' => null, 'currency' => null, 'rate' => null, 'company' => null];

    /** What lets a line say its carrier account, and each account keep its own list of products. */
    private const A_CARRIERS_ACCOUNTS = [
        '2026_12_23_100000_add_country_to_provider_credentials_and_cities',
        '2027_01_02_100000_add_market_and_account_to_provider_fulfillment_items',
        '2027_02_22_100000_record_the_account_a_shipment_is_sent_under',
        '2027_02_22_100100_keep_each_accounts_lists_apart',
    ];

    private const TO_SAUDI_ARABIA = ['city' => 'Riyadh', 'country' => 'SA'];

    private const TO_KUWAIT = ['city' => 'Salmiya', 'country' => 'KW'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->ordersHaveColumnsForWhoSoldThem();
        $this->marketsTradeInTheirOwnMoney();
        $this->turnLegalEntitiesOn();
        $this->registerEntity('SA');
        $this->marketplaceOrdersSayWhoSoldThem();
    }

    public function test_with_the_switch_off_a_saudi_order_is_made_and_says_nothing_about_who_sold_it(): void
    {
        $this->marketplaceOrdersSayWhoSoldThem(false);

        $orderId = $this->orderMadeOf($this->placed());

        $this->assertSame(self::SAYS_NOTHING, $this->whatTheOrderSays($orderId));
        $this->assertSame([[null, null]], $this->moneyOfTheLines($orderId));
        $this->assertSame([200.0, 200.0, 100.0], $this->amountsOf($orderId));
    }

    public function test_with_the_switch_off_an_order_of_another_country_and_currency_is_refused_as_it_always_was(): void
    {
        $this->registerEntity('KW');
        $mapping = $this->placedInKuwait();
        $this->marketplaceOrdersSayWhoSoldThem(false);

        $this->assertRefusedUnread(['destination_not_supported', 'currency_not_supported'], $mapping);
    }

    public function test_a_kuwaiti_order_carries_the_market_the_company_and_the_money_of_its_account(): void
    {
        $this->registerEntity('KW');

        $orderId = $this->orderMadeOf($this->placedInKuwait());

        $this->assertSame(['market' => 'KW', 'currency' => 'KWD', 'rate' => 1.0, 'company' => 'Lavkoo KW'], $this->whatTheOrderSays($orderId));
        $this->assertSame(
            ['sold_in_market' => 'KW', 'sold_in_currency' => 'KWD', 'selling_company' => 'Lavkoo KW'],
            $this->howTheOrderIsRead($orderId),
            'and it is read as no other company\'s',
        );
        $this->assertSame([12.345, 12.345, 12.345], $this->amountsOf($orderId), 'the figures are the ones the buyer paid, to the fils');
        $this->assertSame([['KWD', 1.0]], $this->moneyOfTheLines($orderId), 'a line that says no currency is counted in the platform\'s');
        $this->assertSame(['KW', self::KUWAITI_NUMBER], $this->countryAndPhoneOf($orderId));
    }

    public function test_an_order_of_the_default_market_carries_its_own_market_company_and_money(): void
    {
        $this->registerEntity('KW');

        $orderId = $this->orderMadeOf($this->placed());

        $this->assertSame(['market' => 'SA', 'currency' => 'SAR', 'rate' => 1.0, 'company' => 'Lavkoo SA'], $this->whatTheOrderSays($orderId));
        $this->assertSame([200.0, 200.0, 100.0], $this->amountsOf($orderId));
        $this->assertSame([['SAR', 1.0]], $this->moneyOfTheLines($orderId));
        $this->assertSame(['SA', self::PHONE_NATIONAL], $this->countryAndPhoneOf($orderId));
    }

    public function test_an_order_in_riyals_through_a_kuwaiti_account_is_refused_and_nothing_is_read_or_written(): void
    {
        $this->registerEntity('KW');

        $this->assertRefusedUnread(['currency_is_not_the_markets_own'], $this->placedInKuwait(['currency' => 'SAR']));
    }

    #[DataProvider('ordersASaudiAccountMayNotSend')]
    public function test_a_saudi_account_is_refused_in_the_words_it_always_was(array $blockers, array $order): void
    {
        $mapping = $this->placed($order);
        $this->assertRefusedUnread($blockers, $mapping);

        $this->marketplaceOrdersSayWhoSoldThem(false);
        $this->assertRefusedUnread($blockers, $mapping);
    }

    public static function ordersASaudiAccountMayNotSend(): array
    {
        return [
            'to a buyer in Dubai' => [['destination_not_supported'], ['destination' => ['city' => 'Dubai', 'country' => 'AE']]],
            'in dinars' => [['currency_not_supported'], ['currency' => 'KWD']],
            'in dinars, to a buyer in Kuwait' => [
                ['destination_not_supported', 'currency_not_supported'],
                ['currency' => 'KWD', 'destination' => self::TO_KUWAIT],
            ],
        ];
    }

    public function test_a_kuwaiti_accounts_order_delivered_in_saudi_arabia_is_refused_while_no_route_is_open(): void
    {
        $this->registerEntity('KW');

        $this->assertRefusedUnread(['delivered_outside_the_accounts_market'], $this->placedInKuwait(['destination' => self::TO_SAUDI_ARABIA]));
    }

    public function test_an_order_delivered_over_a_route_open_from_its_market_is_an_order_of_that_market_and_its_buyer_is_called_where_it_goes(): void
    {
        $this->registerEntity('KW');
        $this->theShippingDecisionHasItsColumns();
        $this->theseRoutesAreOpen(['SA' => ['KW'], 'KW' => ['SA']]);

        $this->theBuyerLivesInKuwait();
        $toKuwait = $this->orderMadeOf($this->placed(['destination' => self::TO_KUWAIT]));
        $toSaudiArabia = $this->placedInKuwait(['destination' => self::TO_SAUDI_ARABIA], orderId: '10234567891', package: '3012345679');
        $this->recipientAnswers();
        $toSaudiArabia = $this->orderMadeOf($toSaudiArabia);

        $this->assertSame(['market' => 'SA', 'currency' => 'SAR', 'rate' => 1.0, 'company' => 'Lavkoo SA'], $this->whatTheOrderSays($toKuwait));
        $this->assertSame(['KW', self::KUWAITI_NUMBER], $this->countryAndPhoneOf($toKuwait));
        $this->assertSame(['market' => 'KW', 'currency' => 'KWD', 'rate' => 1.0, 'company' => 'Lavkoo KW'], $this->whatTheOrderSays($toSaudiArabia));
        $this->assertSame(['SA', self::PHONE_NATIONAL], $this->countryAndPhoneOf($toSaudiArabia));
        $kinds = DB::table('orders')->orderBy('id')->pluck('shipping_kind')->all();
        $this->assertSame(['cross_border', 'cross_border'], $kinds, 'and both are on record as parcels that cross a border');
    }

    #[DataProvider('waysNoRouteIsOpenToKuwait')]
    public function test_a_saudi_accounts_order_delivered_in_kuwait_is_refused_where_that_route_is_not_open(string $blocker, array $shipping): void
    {
        config(array_combine(array_map(static fn (string $key): string => 'gcc.shipping.cross_border.' . $key, array_keys($shipping)), $shipping));

        $this->assertRefusedUnread([$blocker], $this->placed(['destination' => self::TO_KUWAIT]));
    }

    public static function waysNoRouteIsOpenToKuwait(): array
    {
        return [
            'the platform sells across no border' => ['destination_not_supported', ['enabled' => false, 'pairs' => ['SA' => ['KW']]]],
            'no route is open from Saudi Arabia' => ['destination_not_supported', ['enabled' => true, 'pairs' => ['KW' => ['SA']]]],
            'every border is closed' => ['destination_not_supported', ['enabled' => true, 'closed' => true, 'pairs' => ['SA' => ['KW']]]],
            'only the route to Bahrain is open' => ['delivered_outside_the_accounts_market', ['enabled' => true, 'pairs' => ['SA' => ['BH']]]],
        ];
    }

    public function test_a_buyer_whose_number_is_not_of_the_country_the_parcel_goes_to_is_refused(): void
    {
        $this->theseRoutesAreOpen(['SA' => ['KW']]);
        $this->theBuyerLivesInKuwait(phone: '+966500000000');

        $outcome = $this->dispatcher()->dispatch($this->placed(['destination' => self::TO_KUWAIT]));

        $this->assertSame([DispatchOutcome::BLOCKED, ['recipient_incomplete:phone_not_of_the_market']], [$outcome->state, $outcome->blockers]);
        $this->assertNoOrderWasMade();
    }

    public function test_an_account_that_names_no_market_is_refused_rather_than_read_as_the_default_one(): void
    {
        $mapping = $this->placed();
        $this->theAccountSellsIn(null);

        $this->assertRefusedUnread(['account_names_no_market'], $mapping->refresh());
    }

    #[DataProvider('waysTheMoneyOfAMarketIsNotInForce')]
    public function test_an_order_whose_market_cannot_say_its_own_money_here_is_refused(Closure $theMoneyIsNotInForce): void
    {
        $this->registerEntity('KW');
        $mapping = $this->placedInKuwait();
        $theMoneyIsNotInForce();
        $this->forgetTheSettingsReadSoFar();

        $this->assertRefusedUnread(['market_currency_not_in_force'], $mapping);
    }

    public static function waysTheMoneyOfAMarketIsNotInForce(): array
    {
        return [
            'the markets do not trade in their own money' => [static fn () => config(['gcc.storefronts.currency.enabled' => false])],
            'the dinar is switched off' => [static fn () => DB::table('currencies')->where('code', 'KWD')->update(['status' => 0])],
            'an order has no column to say it in' => [
                static fn () => Schema::table('orders', static fn (Blueprint $table) => $table->dropColumn('currency_code')),
            ],
        ];
    }

    public function test_an_order_of_a_market_no_registered_company_sells_in_waits_until_one_does(): void
    {
        $mapping = $this->placedInKuwait();

        $this->assertRefusedUnread(['market_has_no_selling_company'], $mapping);

        $this->registerEntity('KW');
        $this->assertSame('Lavkoo KW', $this->whatTheOrderSays($this->orderMadeOf($mapping->refresh()))['company']);
    }

    public function test_where_no_company_is_registered_at_all_a_kuwaiti_order_is_made_without_one(): void
    {
        config(['gcc.storefronts.legal_entities.enabled' => false]);

        $orderId = $this->orderMadeOf($this->placedInKuwait());

        $this->assertSame(
            ['market' => 'KW', 'currency' => 'KWD', 'rate' => 1.0, 'company' => null],
            $this->whatTheOrderSays($orderId),
            'as no order of any market says one',
        );
    }

    #[DataProvider('goodsThatAreNotTheKuwaitiCompanys')]
    public function test_goods_of_another_market_or_another_company_are_not_sold_as_the_kuwaiti_companys(array $product): void
    {
        $this->registerEntity('KW');
        Schema::table('products', static fn (Blueprint $table) => $table->unsignedBigInteger(StorefrontCatalog::ENTITY_COLUMN)->nullable());
        $mapping = $this->placedInKuwait();
        DB::table('products')->where('id', 10)->update($product);

        $outcome = $this->dispatcher()->dispatch($mapping);

        $this->assertSame([DispatchOutcome::BLOCKED, ['order_mixes_selling_companies']], [$outcome->state, $outcome->blockers]);
        $this->assertNoOrderWasMade();
    }

    public static function goodsThatAreNotTheKuwaitiCompanys(): array
    {
        return [
            'goods of the Saudi catalogue' => [[StorefrontCatalog::COLUMN => 'SA']],
            'Kuwaiti goods of another company' => [[StorefrontCatalog::ENTITY_COLUMN => 999]],
        ];
    }

    public function test_a_buyer_whose_number_is_not_of_the_market_is_refused_and_no_order_is_made(): void
    {
        $this->registerEntity('KW');
        $mapping = $this->placedInKuwait();
        $this->theBuyerLivesInKuwait(phone: '+966500000000');

        $outcome = $this->dispatcher()->dispatch($mapping);

        $this->assertSame([DispatchOutcome::BLOCKED, ['recipient_incomplete:phone_not_of_the_market']], [$outcome->state, $outcome->blockers]);
        $this->assertNoOrderWasMade();
    }

    /**
     * The courier here is paid in riyals: a dinar figure handed over as one would be charged at a twelfth of its worth, so the line says it was not
     * converted and its shipment waits.
     */
    public function test_what_a_kuwaiti_line_is_worth_is_never_stated_to_a_courier_in_riyals(): void
    {
        $this->registerEntity('KW');

        $orderId = $this->orderMadeOf($this->placedInKuwait());

        $line = ProviderFulfillmentItem::where('order_id', $orderId)->sole();
        $this->assertFalse($line->snapshot['currency_converted']);
        $this->assertSame(0.0, (float) $line->line_total);
    }

    /**
     * The carrier account of a marketplace order is its market's own (`axis-m:930`): Kuwait's once Kuwait has one, with the code that account knows the
     * product by, and the platform-wide one for the Saudi order beside it, as before.
     */
    public function test_a_marketplace_order_is_placed_under_the_carrier_account_of_its_market(): void
    {
        $this->registerEntity('KW');
        foreach (self::A_CARRIERS_ACCOUNTS as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        FulfillmentSchema::flush();
        app()->forgetInstance(ProviderConnectionManager::class);
        app(ProviderConnectionManager::class)->save(
            provider: ProviderCode::TorodPoint, enabled: true, baseUrl: 'https://m5azn.ae', settings: [], secrets: [], country: 'KW',
        );

        $order = $this->placedInKuwait();
        $refused = $this->dispatcher()->dispatch($order);
        $this->assertSame([DispatchOutcome::BLOCKED, ['provider_mapping_not_approved']], [$refused->state, $refused->blockers], 'the platform\'s list is not Kuwait\'s');

        ProviderProductMapping::where('product_id', 10)->update(['country' => 'KW', 'external_id' => 'kw-10']);
        $kuwaiti = $this->orderMadeOf($order->refresh());
        ProviderProductMapping::where('product_id', 10)->update(['country' => '', 'external_id' => 'ext-10']);
        $saudi = $this->orderMadeOf($this->placedInSaudiArabia());

        $kuwaitsAccount = IntegrationSetting::where('provider', ProviderCode::TorodPoint->value)->where('country', 'KW')->value('id');
        $this->assertSame([$kuwaitsAccount, 'kw-10'], $this->accountAndCodeOf($kuwaiti));
        $this->assertSame([IntegrationSetting::where('provider', ProviderCode::TorodPoint->value)->where('country', '')->value('id'), 'ext-10'], $this->accountAndCodeOf($saudi));
    }

    public function test_the_amounts_of_a_kuwaiti_order_are_not_converted_where_riyals_are(): void
    {
        $this->registerEntity('KW');
        $this->multiCurrencyUsdBase();
        DB::table('currencies')->insert(['id' => 4, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 0.307, 'status' => 1]);
        $this->forgetTheSettingsReadSoFar();

        $kuwaiti = $this->orderMadeOf($this->placedInKuwait());
        $this->theAccountSellsIn('SA');
        $this->theGoodsAreOfTheCatalogueOf('SA');
        $this->recipientAnswers();
        $saudi = $this->orderMadeOf($this->placed(orderId: '10234567891', package: '3012345679'));

        $this->assertSame([12.345, 12.345, 12.345], $this->amountsOf($kuwaiti));
        $this->assertSame('KWD', $this->whatTheOrderSays($kuwaiti)['currency']);
        $this->assertSame([53.333333, 53.333333, 26.666667], $this->amountsOf($saudi), 'the default market keeps the platform\'s own unit, as it always has');
        $this->assertSame(['market' => 'SA', 'currency' => null, 'rate' => null, 'company' => 'Lavkoo SA'], $this->whatTheOrderSays($saudi));
    }

    /** @param array<string, list<string>> $routes */
    private function theseRoutesAreOpen(array $routes): void
    {
        config(['gcc.shipping.cross_border.enabled' => true, 'gcc.shipping.cross_border.pairs' => $routes]);
    }

    private function theShippingDecisionHasItsColumns(): void
    {
        (require database_path('migrations/2026_12_20_100200_add_shipping_decision_to_orders_table.php'))->up();
        OrderShippingDecision::forget();
    }

    private function orderMadeOf(ExternalOrderMapping $mapping): int
    {
        $outcome = $this->dispatcher()->dispatch($mapping);
        $this->assertSame(DispatchOutcome::MATERIALIZED, $outcome->state, implode(', ', $outcome->blockers));

        return (int) $outcome->internalOrderId;
    }

    /** @param list<string> $blockers */
    private function assertRefusedUnread(array $blockers, ExternalOrderMapping $mapping): void
    {
        $outcome = $this->dispatcher()->dispatch($mapping);

        $this->assertSame([DispatchOutcome::BLOCKED, $blockers], [$outcome->state, $outcome->blockers]);
        $this->assertNoOrderWasMade();
        $this->assertSame([0, 0], [$this->recipientReads(), ChannelOrderDispatch::count()], 'the buyer was not read and no attempt was spent');
    }

    private function assertNoOrderWasMade(): void
    {
        $this->assertSame([0, 0], [DB::table('orders')->count(), DB::table('order_details')->count()]);
    }

    /** @return array{0: ?int, 1: ?string} */
    private function accountAndCodeOf(int $orderId): array
    {
        $line = ProviderFulfillmentItem::where('order_id', $orderId)->sole();

        return [$line->fulfillment_account_id, $line->external_product_id];
    }

    /** @return array{0: float, 1: float, 2: float} what the order is worth, what was paid of it, and the price of one unit of its line */
    private function amountsOf(int $orderId): array
    {
        $order = DB::table('orders')->where('id', $orderId)->first(['order_amount', 'paid_amount']);
        $unitPrice = DB::table('order_details')->where('order_id', $orderId)->value('price');

        return [round((float) $order->order_amount, 6), round((float) $order->paid_amount, 6), round((float) $unitPrice, 6)];
    }

    /** @return list<array{0: ?string, 1: ?float}> the currency and the rate of each line of the order */
    private function moneyOfTheLines(int $orderId): array
    {
        return DB::table('order_details')->where('order_id', $orderId)->orderBy('id')->get(['currency_code', 'currency_rate'])
            ->map(static fn (object $line): array => [$line->currency_code, $line->currency_rate === null ? null : (float) $line->currency_rate])->all();
    }

    /** @return array{0: string, 1: string} */
    private function countryAndPhoneOf(int $orderId): array
    {
        $address = json_decode((string) DB::table('orders')->where('id', $orderId)->value('shipping_address_data'), true);

        return [$address['country'], $address['phone']];
    }
}
