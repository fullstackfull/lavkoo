<?php

namespace Tests\Feature\Address;

use App\Traits\CommonTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A shop that delivers to some countries alone asks every address which country it is in. The website writes the country in English, the telephone picker of the released apps in the
 * country's own language, an older client as a code: it is one country, so it gets one answer. DEF-PORT-60: an order to «الكويت» was refused by a shop that delivers to Kuwait.
 */
class ADeliveryCountryIsKnownHoweverItIsWrittenTest extends ApiAddressTestCase
{
    private const ADD = '/api/v1/customer/address/add';

    private const ORDER = '/api/v1/customer/order/place';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        DB::table('business_settings')->insert(['type' => 'delivery_country_restriction', 'value' => '1']);
        clearWebConfigCacheKeys();
        $this->deliversOnlyTo('KW', 'LB', 'EG', 'PS', 'TR');
    }

    private function deliversOnlyTo(string ...$codes): void
    {
        DB::table('delivery_country_codes')->delete();
        DB::table('delivery_country_codes')->insert(array_map(static fn (string $code): array => ['country_code' => $code], $codes));
    }

    /** @return array<string, array{string}> */
    public static function countriesTheShopDeliversTo(): array
    {
        return [
            'the app, in Arabic' => ['الكويت'],
            'the website, in English' => ['Kuwait'],
            'a code' => ['KW'],
            'a code in small letters' => ['kw'],
            'a country that is no market, in Arabic' => ['لبنان'],
            'the same one in English' => ['Lebanon'],
            'as the picker writes it, with a mark that is not seen' => ["مصر\u{200E}"],
            'a name the language data does not have' => ['فلسطين'],
            'a country in its own language' => ['Türkiye'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function countriesItDoesNotDeliverTo(): array
    {
        return ['in English' => ['Germany'], 'in Arabic' => ['ألمانيا'], 'in its own language' => ['Deutschland'], 'a code' => ['DE'], 'no country at all' => ['Atlantis']];
    }

    private function sendAddressIn(string $country): TestResponse
    {
        return $this->postJson(self::ADD, [
            'guest_id' => 7001, 'contact_person_name' => 'Sara', 'address_type' => 'home', 'address' => 'Street 12', 'city' => 'Hawally', 'zip' => '32001', 'country' => $country,
            'phone' => '0551234567', 'latitude' => '29.3', 'longitude' => '48.0',
        ]);
    }

    #[DataProvider('countriesTheShopDeliversTo')]
    public function test_an_address_in_a_country_the_shop_delivers_to_is_taken(string $country): void
    {
        $this->sendAddressIn(country: $country)->assertOk();

        $this->assertSame(1, DB::table('shipping_addresses')->count());
    }

    #[DataProvider('countriesItDoesNotDeliverTo')]
    public function test_an_address_anywhere_else_is_refused(string $country): void
    {
        $this->sendAddressIn(country: $country)->assertStatus(403)->assertJsonPath('message', translate('Delivery_unavailable_for_this_country'));

        $this->assertSame(0, DB::table('shipping_addresses')->count());
    }

    /** An address may have been kept before the shop chose its countries, so the order asks again. */
    public function test_an_order_is_taken_with_an_address_the_app_wrote_in_arabic_and_refused_with_one_of_another_country(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $order = self::ORDER . '?' . http_build_query(['address_id' => $address->id, 'billing_address_id' => $address->id]);

        DB::table('shipping_addresses')->update(['country' => 'ألمانيا']);
        $this->asCustomer($customer)->getJson($order)->assertStatus(403)->assertJsonPath('message', translate('Delivery_unavailable_for_this_country'));
        $this->assertSame(0, DB::table('orders')->count());

        DB::table('shipping_addresses')->update(['country' => 'الكويت']);
        $this->asCustomer($customer)->getJson($order)->assertOk();
        $this->assertSame(1, DB::table('orders')->count());
    }

    /** What the website sends is a name of this list, and each of them was taken before. */
    public function test_every_country_of_the_list_is_taken_by_the_name_the_list_gives_it(): void
    {
        $shop = new class {
            use CommonTrait;
        };

        foreach (COUNTRIES as $country) {
            $this->deliversOnlyTo($country['code']);

            $this->assertTrue($shop->delivery_country_exist_check($country['name']), $country['name']);
        }
    }
}
