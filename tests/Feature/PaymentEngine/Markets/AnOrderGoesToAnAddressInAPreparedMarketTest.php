<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Enums\Markets\CustomerEmail;
use App\Enums\Markets\UnitOfTheCurrency;
use App\Models\AddressCity;
use App\Models\User;
use App\Services\Address\AddressSchema;
use App\Services\Markets\CustomerEmailRule;
use App\Services\Markets\UnitsOfTheCurrency;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontSellingGate;
use Database\Seeders\TestWorld\MarketProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\BuildsWhatANewMarketNeeds;
use Tests\Support\LaysMarketDrafts;

/**
 * Two markets laid from drafts, given what each needs, opened by a person and ordered from with an address of their own: one whose postal codes have seven digits
 * and whose customers are asked for an e-mail, and one that has no postal code and whose currency counts in two units under one code.
 */
class AnOrderGoesToAnAddressInAPreparedMarketTest extends ApiAddressTestCase
{
    use BuildsLegalEntityWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use BuildsWhatANewMarketNeeds;
    use LaysMarketDrafts;

    private const PRODUCT_OF = ['EG' => 11, 'SY' => 12];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->buildTheRegisterOfMarkets();
        $this->buildThemeWorld();
        $this->buildStorefrontLegalDocumentsTable();
        $this->createTaxModuleTables();
        $this->runLegalEntityMigrations();
        $this->turnLegalEntitiesOn();
        $this->buildTheShelvesTheMethodsAndTheProducts();
        (require database_path('migrations/2026_11_28_100000_create_payment_gateway_accounts_table.php'))->up();
        (require database_path('migrations/2026_12_22_100000_add_storefront_country_to_shipping_methods.php'))->up();
        config(['gcc.storefronts.themes.enabled' => true, 'gcc.storefronts.lifecycle.opens_a_market' => true, 'gcc.storefronts.postal_code.enforced' => true]);
        $this->registerEntity('SA');
        $this->giveThePlatformATheme();
        $this->setSetting('cash_on_delivery', '{"status":"1"}');
        $this->setSetting('digital_payment', '{"status":"0"}');
        $this->thisShopPrepares([
            [...$this->draftOfEgypt(), 'postal_code_pattern' => '/^\d{7}$/', 'customer_email' => 'always'],
            $this->draftOfSyria(),
        ]);
        $this->drafts()->lay(by: self::PERSON);
        AddressSchema::setMode(AddressSchema::MODE_STRICT);
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function draftOfSyria(): array
    {
        return [
            'code' => 'SY', 'country' => 'SY', 'path' => 'sy', 'currency' => 'SYP', 'currency_has_two_units' => true, 'decimals' => 2, 'name' => 'Syria', 'names' => ['en' => 'Syria', 'sa' => 'سوريا'],
            'timezone' => 'Asia/Damascus', 'default_language' => 'sa', 'languages' => ['sa', 'en'], 'phone' => ['country_code' => '963', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => '/^9\d{8}$/'],
            'postal_code_pattern' => null, 'address_places' => 'free_text',
        ];
    }

    private function prepare(string $code): void
    {
        $this->giveItsCurrency($code === 'EG' ? 'EGP' : 'SYP');
        $this->giveItsCompany($code);
        $this->giveItsTax($code);
        $this->giveItsLegalTexts($code);
        $this->giveItsLegalReview($code);
        $this->giveItsCashOnDelivery($code);
        $this->giveItsShipping($code);
        $this->giveItsShelf($code);
        DB::table('products')->insert(self::IN_HOUSE_PRODUCT_COLUMNS + [
            'id' => self::PRODUCT_OF[$code], 'name' => "Product of {$code}", 'slug' => 'product-of-' . strtolower($code), 'product_type' => 'physical', 'status' => 1, 'request_status' => 1,
            'unit_price' => 200, 'current_stock' => 10, 'storefront_country' => $code,
        ]);
        $this->forgetWhatThePlatformRemembers();
    }

    private function open(string $code): void
    {
        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: $code, by: self::REGISTRAR, reason: 'Everything is there');
        $lifecycle->activate(country: $code, by: self::REGISTRAR, reference: 'Minutes 9', reason: 'The launch');
        $this->forgetWhatThePlatformRemembers();
    }

    private function say(?UnitOfTheCurrency $ofThePrices, ?UnitOfTheCurrency $ofTheCourier): void
    {
        $units = app(UnitsOfTheCurrency::class);
        $units->decide(storefront: 'SY', ofThePrices: $ofThePrices, partners: array_fill_keys(array_keys($units->ofEachPartner('SY')), $ofTheCourier?->value), by: self::PERSON);
        $this->forgetWhatThePlatformRemembers();
    }

    /** @param array<string, mixed> $changed */
    private function writeAnAddress(User $customer, string $market, array $changed = []): TestResponse
    {
        $profile = MarketProfile::of($market);
        $place = $profile->address(number: 7);

        return $this->asTheApp(customer: $customer, country: $market)->postJson('/api/v1/customer/address/add', $changed + [
            'contact_person_name' => 'Mona', 'address_type' => 'home', 'address' => $place['address'], 'city' => $place['city'], 'zip' => $place['zip'],
            'country' => $profile->countryOfAnAddress(), 'phone' => $profile->mobile(line: 7), 'latitude' => '0', 'longitude' => '0', 'is_billing' => 0,
        ]);
    }

    public function test_an_address_with_its_city_and_the_seven_digits_of_its_country_is_kept_and_ordered_to(): void
    {
        $this->prepare('EG');
        $this->open('EG');
        $customer = $this->makeCustomer(['email' => '']);

        $city = AddressCity::query()->where('name_ar', 'مدينة نصر')->firstOrFail();
        $picked = ['region_id' => $city->region_id, 'city_id' => $city->id];

        $this->writeAnAddress($customer, 'EG', $picked + ['zip' => '11511'])->assertForbidden()->assertJsonPath('errors.0.code', 'zip');
        $this->assertSame(0, DB::table('shipping_addresses')->count());
        $this->writeAnAddress($customer, 'EG', $picked)->assertOk();
        $address = DB::table('shipping_addresses')->first();
        $this->assertMatchesRegularExpression('/^\d{7}$/', (string) $address->zip);
        $this->assertSame(['مدينة نصر', 'Egypt', $city->id, $city->region_id], [$address->city, $address->country, (int) $address->city_id, (int) $address->region_id]);

        $this->fillTheCartFrom(customer: $customer, country: 'EG', productId: self::PRODUCT_OF['EG']);
        $order = fn (array $sent): TestResponse => $this->asTheApp(customer: $customer, country: 'EG')->postJson('/api/v1/customer/order/place', $sent + ['address_id' => $address->id, 'billing_address_id' => $address->id]);
        $this->assertSame(CustomerEmail::ALWAYS, app(CustomerEmailRule::class)->of('EG'));
        $order([])->assertForbidden()->assertJsonPath('errors.0.code', 'customer_email');
        $order(['customer_email' => 'mona@example.test'])->assertOk();

        $sold = DB::table('orders')->first();
        $sentTo = json_decode((string) $sold->shipping_address_data, true);
        $this->assertSame(['EG', 'EGP', $address->city, $address->zip, 'mona@example.test'], [$sold->storefront_country, $sold->currency_code, $sentTo['city'], $sentTo['zip'], $sentTo['email']]);
    }

    public function test_an_address_without_a_postal_code_is_kept_and_ordered_to_where_the_country_has_none(): void
    {
        $this->prepare('SY');
        $this->say(UnitOfTheCurrency::NEW, UnitOfTheCurrency::NEW);
        $this->open('SY');
        $customer = $this->makeCustomer();

        $this->writeAnAddress($customer, 'SY')->assertOk();
        $address = DB::table('shipping_addresses')->first();
        $this->assertSame([MarketProfile::of('SY')->address(7)['city'], null], [$address->city, $address->zip]);

        $this->fillTheCartFrom(customer: $customer, country: 'SY', productId: self::PRODUCT_OF['SY']);
        $this->asTheApp(customer: $customer, country: 'SY')->postJson('/api/v1/customer/order/place', ['address_id' => $address->id, 'billing_address_id' => $address->id])->assertOk();

        $sold = DB::table('orders')->first();
        $this->assertSame(['SY', 'SYP', $address->city], [$sold->storefront_country, $sold->currency_code, json_decode((string) $sold->shipping_address_data, true)['city']]);
        $this->assertEquals(228, $sold->order_amount, 'the price as it was typed and its tax: nothing was converted');
    }

    public function test_a_market_whose_currency_has_two_units_is_ready_only_once_everybody_counts_in_the_same(): void
    {
        $this->prepare('SY');
        $units = app(UnitsOfTheCurrency::class);
        $this->assertNull($units->ofThePrices('SY'), 'a market is born without an answer');
        $this->assertSame([StorefrontPreflight::CURRENCY], $this->whatIsMissingIn('SY'));

        foreach ([[UnitOfTheCurrency::NEW, null], [null, UnitOfTheCurrency::NEW], [UnitOfTheCurrency::NEW, UnitOfTheCurrency::OLD]] as [$prices, $courier]) {
            $this->say($prices, $courier);
            $this->assertSame([StorefrontPreflight::CURRENCY], $this->whatIsMissingIn('SY'));
        }

        foreach (UnitOfTheCurrency::cases() as $unit) {
            $this->say($unit, $unit);
            $this->assertSame([], $this->whatIsMissingIn('SY'));
        }
    }

    public function test_an_open_market_stops_selling_when_somebody_new_has_not_said_which_unit_it_counts_in(): void
    {
        $this->prepare('SY');
        $this->say(UnitOfTheCurrency::NEW, UnitOfTheCurrency::NEW);
        $this->open('SY');
        $maySell = static fn (): bool => app(StorefrontSellingGate::class)->maySell(country: 'SY', currencyCode: 'SYP');
        $this->assertTrue($maySell());

        DB::table('shipping_methods')->insert(['creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Another courier', 'cost' => 1, 'status' => 1, 'storefront_country' => 'SY']);
        $this->assertFalse($maySell());

        $this->say(UnitOfTheCurrency::NEW, UnitOfTheCurrency::NEW);
        $this->assertTrue($maySell());
    }

    public function test_no_other_market_is_asked_for_a_unit(): void
    {
        $this->prepare('EG');
        $units = app(UnitsOfTheCurrency::class);

        foreach (['EG', 'SA', 'KW'] as $market) {
            $this->assertSame([false, true], [$units->areTwoIn($market), $units->agreeIn($market)], $market);
        }
        $this->assertSame([], $this->whatIsMissingIn('EG'));
        $this->expectException(InvalidArgumentException::class);
        $units->decide(storefront: 'EG', ofThePrices: UnitOfTheCurrency::NEW, partners: [], by: self::PERSON);
    }
}
