<?php

namespace Tests\Feature\Storefront;

use App\Enums\Fulfillment\ProviderCode;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\User;
use App\Services\Shipping\CrossBorderTax;
use App\Services\Shipping\CustomsDuty;
use App\Services\Shipping\OrderCustomsQuote;
use App\Services\Shipping\OrderShippingDecision;
use App\Services\Shipping\ProductDestinationPermission;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\NamesACarrierAcrossTheBorder;
use Tests\Support\SellsWithLegalTextsAtTheCheckout;

/**
 * m:688 and h:189: ONE order that crosses a border, taken from the shelf of a seller in Saudi Arabia to a door in Kuwait through the real checkout, with everything
 * the requirement lists read off it: the shelf, the seller, the company, the carrier, the tax by its name, the duty and the permissions.
 *
 * The rule under test is that the tax NAMED is the tax CHARGED: what the page and the app say before payment, what the order keeps, and the rows the order leaves in
 * `order_taxes` are one answer. Nothing here says that a tax is the right one for a route; that is a reviewer's reading, and an entry without one confirms nothing.
 */
class AnOrderAcrossABorderNamesItsTaxTest extends ApiAddressTestCase
{
    use BuildsLegalEntityWorld;
    use BuildsTaxModuleWorld;
    use NamesACarrierAcrossTheBorder;
    use SellsWithLegalTextsAtTheCheckout;

    private const SELLER = 11;

    private const COMPANY = 'Lavkoo Saudi Company';

    private const CONFIRMED = ['SA:KW' => ['rates' => [15], 'reviewed_by' => 'The tax adviser', 'reviewed_on' => '2026-12-01']];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));
        View::share('web_config', ['guest_checkout_status' => 1, 'business_pages' => collect()]);

        $this->buildACheckoutWithLegalTexts();
        $this->offerOneGateway();
        $this->setSetting('company_web_logo', '{"image_name":"logo.png","storage":"public"}');
        $this->createTaxModuleTables();
        $this->seedTheTaxRates();
        $this->runLegalEntityMigrations();
        $this->turnLegalEntitiesOn();
        $this->registerEntity('SA', ['legal_name' => self::COMPANY]);
        foreach ([
            '2026_12_20_100000_create_product_destination_permissions_table',
            '2026_12_20_100200_add_shipping_decision_to_orders_table',
            '2026_12_20_100400_add_customs_quote_to_orders_table',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        DB::table('sellers')->insert(['id' => self::SELLER, 'f_name' => 'Seller', 'status' => 'approved']);
        DB::table('shops')->insert(['seller_id' => self::SELLER, 'author_type' => 'vendor', 'name' => 'The shop']);
        $this->setSetting('shipping_method', 'sellerwise_shipping');
        DB::table('shipping_types')->insert(['seller_id' => self::SELLER, 'shipping_type' => 'order_wise']);
        DB::table('shipping_methods')->insert(['creator_id' => self::SELLER, 'creator_type' => 'seller', 'title' => 'Express', 'cost' => 25, 'status' => 1]);
        DB::table('products')->where('id', 1)->update(['added_by' => 'seller', 'user_id' => self::SELLER]);
        DB::table('product_destination_permissions')->insert([
            'product_id' => 1, 'destination_country' => 'KW', 'may_ship' => 1, 'may_export' => 1, 'may_import' => 1, 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->aCarrierTakesTheGoodsTo('KW');
        config([
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.legal.explicit_acceptance' => [],
            'gcc.shipping.cross_border.enabled' => true,
            'gcc.shipping.cross_border.pairs' => ['SA' => ['KW']],
            'gcc.shipping.duty.mode' => CustomsDuty::MODE_DECLARE,
            'gcc.shipping.duty.routes' => ['SA:KW' => ['percentage' => 5, 'payer' => 'buyer_on_delivery']],
            'gcc.shipping.tax.mode' => CrossBorderTax::MODE_DECLARE,
        ]);
        $this->forgetWhatWasReadOnce();
        $this->openTheTaxSetup(taxIds: [self::VAT]);
    }

    protected function tearDown(): void
    {
        $this->forgetWhatWasReadOnce();
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    private function forgetWhatWasReadOnce(): void
    {
        ProductDestinationPermission::forget();
        OrderCustomsQuote::forget();
        OrderShippingDecision::forget();
    }

    /** @return array{User, int} the customer with the Saudi product in the basket, and the address it goes to */
    private function aBasketFor(string $country): array
    {
        $customer = $this->aCustomerWithABasketOf('SA');
        $address = $this->makeLegacyAddress($customer->id, overrides: ['country' => $country]);

        return [$customer, (int) $address->id];
    }

    /** @return array<string, mixed>|null what the app is told of the tax before payment */
    private function whatTheAppIsTold(User $customer, int $address): ?array
    {
        return $this->asTheApp($customer, 'SA')->getJson("/api/v1/cart/customs-duty?address_id={$address}")->assertOk()->json('order_tax');
    }

    private function onTheWebsite(User $customer, int $address): static
    {
        $this->flushHeaders();

        return $this->actingAs(User::query()->findOrFail($customer->id), 'customer')
            ->withHeader('X-Storefront', 'SA')
            ->withSession(['address_id' => $address, 'billing_address_id' => $address]);
    }

    private function thePaymentPage(User $customer, int $address): string
    {
        return (string) $this->onTheWebsite($customer, $address)->get(route('checkout-payment'))->assertOk()->getContent();
    }

    private function theNoticeIn(string $page): ?string
    {
        return preg_match('/data-order-tax-notice[^>]*>(.*?)<\/div>\s*<\/div>/s', $page, $found) === 1
            ? trim((string) preg_replace('/\s+/', ' ', strip_tags($found[1]))) : null;
    }

    /** @return list<array{name: string, rate: float}> the taxes the order was really charged */
    private function theTaxesChargedOn(int $orderId): array
    {
        return DB::table('order_taxes')->where('order_id', $orderId)->orderBy('id')->get()
            ->map(static fn (object $row): array => ['name' => $row->tax_name, 'rate' => (float) $row->tax_rate])->unique()->values()->all();
    }

    public function test_one_order_across_a_border_carries_its_seller_company_carrier_tax_duty_and_permission(): void
    {
        [$customer, $address] = $this->aBasketFor('Kuwait');

        $told = $this->whatTheAppIsTold($customer, $address);
        $this->asTheApp($customer, 'SA')->getJson("/api/v1/customer/order/place?address_id={$address}")->assertOk();

        $order = DB::table('orders')->sole();
        $this->assertSame([self::SELLER, 'seller'], [(int) $order->seller_id, $order->seller_is]);
        $this->assertSame('SA', $order->storefront_country);
        $this->assertSame(self::COMPANY, json_decode((string) $order->entity_snapshot, true)['legal_name'] ?? null);
        $this->assertSame(9, $this->stockOf('SA'), 'the shelf of the seller is what gave the goods');
        $this->assertSame(ProviderCode::TorodPoint->value, DB::table('provider_fulfillment_items')->where('order_id', $order->id)->value('provider'));
        $this->assertSame(['cross_border', true], array_values(array_intersect_key((array) OrderShippingDecision::of($order->id), ['kind' => 0, 'allowed' => 0])));
        $this->assertSame([5.0, 'buyer_on_delivery'], [OrderCustomsQuote::of($order->id)?->amount, OrderCustomsQuote::of($order->id)?->payer]);

        $this->assertEquals(15, $order->total_tax_amount);
        $this->assertSame([['name' => 'VAT', 'rate' => 15.0]], $this->theTaxesChargedOn((int) $order->id));
        $kept = OrderCustomsQuote::taxOf($order->id);
        $this->assertSame(['SA', self::COMPANY, false, false, 'SA:KW'], [$kept?->country, $kept?->company, $kept?->included, $kept?->confirmed, $kept?->route]);
        $this->assertSame($this->theTaxesChargedOn((int) $order->id), $kept?->rates, 'the tax named is the tax charged');
        $this->assertEquals($kept?->toArray(), array_intersect_key((array) $told, $kept?->toArray() ?? []), 'and it is what the customer was told before paying');
        $this->assertSame(
            ['VAT 15%', translate('this_tax_is_added_to_the_prices'), translate('sold_from') . ': Saudi Arabia (' . self::COMPANY . ')', translate('the_tax_of_a_delivery_to_this_country_has_not_been_confirmed')],
            [$told['rates_in_words'], $told['standing'], $told['sold_from'], $told['notice']],
        );
    }

    public function test_the_payment_page_says_the_tax_by_name_and_the_order_paid_from_it_keeps_that_tax(): void
    {
        [$customer, $address] = $this->aBasketFor('Kuwait');

        $notice = $this->theNoticeIn($this->thePaymentPage($customer, $address));
        $this->onTheWebsite($customer, $address)->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'])->assertRedirect();

        $this->assertStringContainsString('VAT 15% ' . translate('this_tax_is_added_to_the_prices'), (string) $notice);
        $this->assertStringContainsString('Saudi Arabia (' . self::COMPANY . ')', (string) $notice);
        $this->assertStringContainsString(translate('the_tax_of_a_delivery_to_this_country_has_not_been_confirmed'), (string) $notice);
        $order = DB::table('orders')->sole();
        $this->assertSame('VAT 15%', OrderCustomsQuote::taxOf($order->id)?->ratesInWords());
        $this->assertEquals(15, $order->total_tax_amount);
    }

    /** A price that already holds the tax says so, and a setup by product names the taxes of the products bought and no other. */
    public function test_the_words_follow_the_setup_that_is_in_force(): void
    {
        [$customer, $address] = $this->aBasketFor('Kuwait');
        DB::table('system_tax_setups')->delete();
        $this->openTheTaxSetup(taxIds: [self::VAT, self::MUNICIPALITY_FEE], included: true);
        $told = $this->whatTheAppIsTold($customer, $address);
        $this->assertSame([true, translate('this_tax_is_included_in_the_prices')], [$told['included'], $told['standing']]);
        $this->assertSame(['VAT', 'Municipality fee'], array_column($told['rates'], 'name'));

        DB::table('system_tax_setups')->delete();
        $this->openTheTaxSetup(type: 'product_wise', taxIds: []);
        DB::table('taxables')->insert(['taxable_type' => 'App\Models\Product', 'taxable_id' => 1, 'tax_id' => self::MUNICIPALITY_FEE, 'system_tax_setup_id' => (int) DB::table('system_tax_setups')->value('id'), 'tax_for' => 'tax_for_orders']);
        $this->assertSame(['Municipality fee'], array_column($this->whatTheAppIsTold($customer, $address)['rates'], 'name'));

        DB::table('taxables')->delete();
        $told = $this->whatTheAppIsTold($customer, $address);
        $this->assertSame([[], translate('no_tax_is_charged_on_this_order')], [$told['rates'], $told['standing']]);
    }

    public function test_strict_refuses_a_route_whose_tax_nobody_confirmed_before_anything_is_taken(): void
    {
        config(['gcc.shipping.tax.mode' => CrossBorderTax::MODE_STRICT]);
        [$customer, $address] = $this->aBasketFor('Kuwait');

        $this->asTheApp($customer, 'SA')->getJson("/api/v1/customer/order/place?address_id={$address}")
            ->assertStatus(403)->assertJsonPath('message', translate('shipping_tax_of_this_route_is_not_confirmed'));
        $this->onTheWebsite($customer, $address)->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'])->assertRedirect();

        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(10, $this->stockOf('SA'));
    }

    public function test_strict_takes_the_order_once_a_named_reviewer_confirmed_the_rate_that_is_charged(): void
    {
        config(['gcc.shipping.tax.mode' => CrossBorderTax::MODE_STRICT, 'gcc.shipping.tax.routes' => self::CONFIRMED]);
        [$customer, $address] = $this->aBasketFor('Kuwait');

        $this->assertNull($this->whatTheAppIsTold($customer, $address)['notice']);
        $this->asTheApp($customer, 'SA')->getJson("/api/v1/customer/order/place?address_id={$address}")->assertOk();

        $this->assertTrue(OrderCustomsQuote::taxOf(DB::table('orders')->value('id'))?->confirmed);
    }

    /** An entry confirms what is charged or it confirms nothing: it can change neither the tax nor its name. */
    public function test_an_entry_that_says_something_else_than_the_charge_or_names_no_reviewer_confirms_nothing(): void
    {
        [$customer, $address] = $this->aBasketFor('Kuwait');
        $entry = self::CONFIRMED['SA:KW'];

        foreach ([
            'no tax on an export' => ['SA:KW' => ['rates' => []] + $entry],
            'another rate' => ['SA:KW' => ['rates' => [5]] + $entry],
            'no reviewer' => ['SA:KW' => ['reviewed_by' => ' '] + $entry],
            'no date' => ['SA:KW' => ['reviewed_on' => 'soon'] + $entry],
            'a date to come' => ['SA:KW' => ['reviewed_on' => '2037-01-01'] + $entry],
            'a wildcard' => ['SA:*' => $entry],
            'the way back' => ['KW:SA' => $entry],
        ] as $case => $routes) {
            config(['gcc.shipping.tax.routes' => $routes]);
            $told = $this->whatTheAppIsTold($customer, $address);

            $this->assertFalse($told['confirmed'], $case);
            $this->assertEquals([['name' => 'VAT', 'rate' => 15]], $told['rates'], $case);
        }
    }

    /** What ships, and every order that stays in its country: the page, the app and the order say what they always said. */
    public function test_an_order_at_home_and_a_platform_that_has_not_switched_it_on_name_nothing(): void
    {
        [$customer, $home] = $this->aBasketFor('Saudi Arabia');
        $this->assertNull($this->whatTheAppIsTold($customer, $home));
        $this->assertNull($this->theNoticeIn($this->thePaymentPage($customer, $home)));

        $abroad = (int) $this->makeLegacyAddress($customer->id, overrides: ['country' => 'Kuwait'])->id;
        config(['gcc.shipping.tax.mode' => (require config_path('gcc.php'))['shipping']['tax']['mode']]);
        $this->assertNull($this->whatTheAppIsTold($customer, $abroad));
        $this->assertNull($this->theNoticeIn($this->thePaymentPage($customer, $abroad)));
        $this->asTheApp($customer, 'SA')->getJson("/api/v1/customer/order/place?address_id={$abroad}")->assertOk();

        $id = DB::table('orders')->value('id');
        $this->assertNull(OrderCustomsQuote::taxOf($id));
        $this->assertArrayNotHasKey('tax', json_decode((string) DB::table('orders')->value('customs_quote'), true), 'the duty is kept as it was kept before');
    }

    /** The name an order keeps is the one its customer was shown, whatever the setup says a year later. */
    public function test_a_later_change_of_the_tax_setup_does_not_rename_the_tax_of_an_order(): void
    {
        [$customer, $address] = $this->aBasketFor('Kuwait');
        $this->asTheApp($customer, 'SA')->getJson("/api/v1/customer/order/place?address_id={$address}")->assertOk();
        $id = DB::table('orders')->value('id');

        DB::table('taxes')->update(['name' => 'Another tax', 'tax_rate' => 1]);
        Cache::flush();
        OrderCustomsQuote::record($id);

        $this->assertSame('VAT 15%', OrderCustomsQuote::taxOf($id)?->ratesInWords());
    }
}
