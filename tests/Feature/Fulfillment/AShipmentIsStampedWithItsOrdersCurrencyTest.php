<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Models\ProviderProductMapping;
use App\Services\Address\AddressSchema;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;

/**
 * "The currency stamped on a provider fulfillment is the order's storefront currency." (C-15, first criterion.)
 *
 * Every word of it is taken from what the platform WROTE. The order is a cash order placed through the checkout route a shopper posts to, on
 * each of the six storefronts; the currency is the one that checkout recorded on the order; and the fulfillment is the row the scheduled
 * sweep made of it. Nothing here writes a currency on an order, on a line or on a shipment.
 *
 * The figures are held beside the stamp, because a stamp over another currency's figure is worse than none: the cash and the total are the
 * order's own amounts, to the smallest coin of its currency, and the shipment is free to go because the account of its own country settles
 * in that currency.
 *
 * The rule that answers this ships switched off, so the last case holds what an installation does until it is switched on.
 */
class AShipmentIsStampedWithItsOrdersCurrencyTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;

    /** What the fulfillment tables have gained, oldest first. */
    private const FULFILLMENT_MIGRATIONS = [
        '2026_11_05_100000_create_provider_fulfillment_tables.php',
        '2026_11_05_100100_add_fulfillment_provider_to_products_table.php',
        '2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php',
        '2026_12_23_100000_add_country_to_provider_credentials_and_cities.php',
        '2027_01_02_100000_add_market_and_account_to_provider_fulfillment_items.php',
        '2027_02_22_100000_record_the_account_a_shipment_is_sent_under.php',
        '2027_02_22_100100_keep_each_accounts_lists_apart.php',
    ];

    /** The product each storefront sells, as the shared world seeds them. */
    private const PRODUCT_OF = ['SA' => 1, 'AE' => 2, 'KW' => 3, 'QA' => 4, 'BH' => 5, 'OM' => 6];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->setAddressMode(AddressSchema::MODE_SOFT);
        foreach (self::FULFILLMENT_MIGRATIONS as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        FulfillmentSchema::flush();
        app()->forgetInstance(OrderStorefrontSnapshot::class);
        app()->forgetInstance(ProviderConnectionManager::class);

        config([
            'fulfillment.enabled' => true,
            'fulfillment.currency' => 'SAR',
            'fulfillment.settlement_currency' => WhatACourierIsPaidIn::THE_ORDERS_MARKET,
            // A worker would do the sending; what is measured here ends with the row that waits for it.
            'queue.default' => 'database',
        ]);
        Queue::fake();
    }

    /** @return array<string, array{0: string, 1: string, 2: ProviderCode, 3: string, 4: string}> market, its currency, the carrier of its goods, a price with the smallest coin in it, and that price as its currency writes it */
    public static function theSixMarkets(): array
    {
        return [
            'Saudi Arabia' => ['SA', 'SAR', ProviderCode::TorodPoint, '100.25', '100.25'],
            'the Emirates' => ['AE', 'AED', ProviderCode::M5azn, '250.75', '250.75'],
            'Kuwait' => ['KW', 'KWD', ProviderCode::TorodPoint, '30.125', '30.125'],
            'Qatar' => ['QA', 'QAR', ProviderCode::M5azn, '45.5', '45.50'],
            'Bahrain' => ['BH', 'BHD', ProviderCode::TorodPoint, '12.505', '12.505'],
            'Oman' => ['OM', 'OMR', ProviderCode::M5azn, '14.005', '14.005'],
        ];
    }

    #[DataProvider('theSixMarkets')]
    public function test_the_currency_stamped_on_a_provider_fulfillment_is_the_orders_storefront_currency(string $market, string $currency, ProviderCode $carrier, string $price, string $asWritten): void
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();
        $this->itsGoodsAreShippedBy($carrier, $market, $price);
        $this->anAccountOfItsOwn($carrier, $market, $currency);

        $order = $this->aCashOrderOf($market);
        $shipment = $this->theShipmentMadeOf($order);

        $this->assertSame([$market, $currency], [$order->storefront_country, CurrencyCode::canonical($order->currency_code)], 'what the checkout recorded');
        $this->assertSame($currency, $shipment->currency);
        $this->assertSame(['cash' => $asWritten, 'total' => $asWritten], ['cash' => $shipment->cod_amount, 'total' => $shipment->total_amount]);
        $this->assertSame($asWritten, ProviderFulfillmentItem::sole()->line_total, 'and its one line is that amount too');
        $this->assertSame([FulfillmentStatus::Pending, null], [$shipment->status, $shipment->hold_reason], 'and it may go: its own account settles in it');
    }

    /** An account that settles in riyals alone never gets the dinars: the stamp still says whose money it is, and the shipment waits. */
    public function test_a_kuwaiti_shipment_waits_while_no_account_settles_in_its_currency(): void
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();
        $this->itsGoodsAreShippedBy(ProviderCode::TorodPoint, 'KW', '30.125');
        $this->saveTheAccount(ProviderCode::TorodPoint, null, []);

        $shipment = $this->theShipmentMadeOf($this->aCashOrderOf('KW'));

        $this->assertSame(['KWD', '30.125'], [$shipment->currency, $shipment->cod_amount]);
        $this->assertSame([FulfillmentStatus::Held, 'hold_currency_unconvertible'], [$shipment->status, $shipment->hold_reason]);
    }

    /**
     * As it ships: one currency for every carrier, the one the configuration names, whatever market the order was sold in. The checkout of a
     * market with its own money cannot state its line in that currency, so the shipment waits: thirty dinars never leave as thirty riyals.
     */
    public function test_until_the_rule_is_switched_a_shipment_is_stamped_with_the_configured_currency(): void
    {
        $this->skipInStrictModeUntilTheCouponCountIsFixed();
        config(['fulfillment.settlement_currency' => WhatACourierIsPaidIn::AS_CONFIGURED_TODAY]);
        $this->itsGoodsAreShippedBy(ProviderCode::TorodPoint, 'KW', '30');
        $this->saveTheAccount(ProviderCode::TorodPoint, null, []);

        $shipment = $this->theShipmentMadeOf($this->aCashOrderOf('KW'));

        $this->assertSame('SAR', $shipment->currency);
        $this->assertSame([FulfillmentStatus::Held, 'hold_currency_unconvertible'], [$shipment->status, $shipment->hold_reason]);
    }

    /** The product this market sells, now shipped by the carrier and matched in the list of the account that will serve it. */
    private function itsGoodsAreShippedBy(ProviderCode $carrier, string $market, string $price): void
    {
        DB::table('products')->where('id', self::PRODUCT_OF[$market])->update(['fulfillment_provider' => $carrier->value, 'unit_price' => $price]);
        ProviderProductMapping::create([
            'provider' => $carrier->value, 'product_id' => self::PRODUCT_OF[$market], 'variant_key' => '', 'external_id' => 'X-' . $market,
            'external_variant_id' => '', 'external_sku' => 'XS-' . $market, 'status' => MappingStatus::Approved, 'country' => $market,
        ]);
    }

    private function anAccountOfItsOwn(ProviderCode $carrier, string $market, string $currency): void
    {
        $this->saveTheAccount($carrier, $market, [WhatACourierIsPaidIn::SETTLEMENT_CURRENCIES => [$currency]]);
    }

    /** @param array<string, mixed> $settings */
    private function saveTheAccount(ProviderCode $carrier, ?string $country, array $settings): void
    {
        app(ProviderConnectionManager::class)->save(
            provider: $carrier,
            enabled: true,
            baseUrl: null,
            settings: $settings + ['dispatch_enabled' => true, 'auto_dispatch' => true, 'dry_run' => false],
            secrets: [],
            country: $country,
        );
    }

    /** One cash order of that market's product, placed the way a shopper places it, and then confirmed by the shop. */
    private function aCashOrderOf(string $market): object
    {
        $customer = $this->makeCustomer();
        $address = $this->makeStructuredAddress($this->ids, $customer->id);
        $this->fillTheCartFrom(customer: $customer, country: $market, productId: self::PRODUCT_OF[$market]);
        DB::table('cart_shippings')->update(['shipping_cost' => 0]);

        $this->actingAs($customer, 'customer')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-Storefront' => $market])
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'])
            ->assertOk()->assertJsonPath('status', 1);

        DB::table('orders')->update(['order_status' => 'confirmed']);

        return DB::table('orders')->sole();
    }

    /** What the scheduled sweep, which serves no storefront, makes of it, with nothing sent yet. */
    private function theShipmentMadeOf(object $order): ProviderFulfillment
    {
        app()->forgetInstance(StorefrontContext::class);
        $this->artisan('fulfillment:recover')->assertSuccessful();

        return ProviderFulfillment::where('order_id', $order->id)->sole();
    }
}
