<?php

namespace Tests\Feature\Address;

use App\Models\ShippingAddress;
use App\Services\Address\AddressSchema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ImportsThePlacesOfFiveMarkets;

/**
 * The four checks of an address -- its phone, its postal code, its region and its city -- through the website's own routes, in each of the five
 * markets that are not Saudi Arabia (H1-02, H1-05, A2-06).
 *
 * The rules existed and were tested where they are written. What reached them was not: the account page never handed the postal code over, and the
 * phone of an address outside Saudi Arabia was judged only when it was edited alone, so a new Kuwaiti address was saved with a Saudi mobile.
 */
class AnAddressOfEachMarketIsJudgedOnTheWebsiteTest extends StorefrontTestCase
{
    use ImportsThePlacesOfFiveMarkets;

    private function form(string $market, string $country, string $phone, string $zip, array $overrides = []): array
    {
        return $overrides + [
            'address_type' => 'home', 'is_billing' => '0', 'name' => 'Sara', 'phone' => $phone, 'zip' => $zip, 'country' => $country,
            'address' => 'Street 12', 'latitude' => '', 'longitude' => '',
        ] + array_diff_key($this->aPlaceOf($market), ['city' => true]);
    }

    private function save(array $form): TestResponse
    {
        return $this->post(route('address-store'), $form);
    }

    #[DataProvider('fiveMarkets')]
    public function test_the_account_page_judges_the_phone_the_postal_code_the_region_and_the_city(string $market, string $country, string $phone, string $zip, string $wrongZip): void
    {
        $this->signIn();
        $this->importThePlacesOf('AE', 'KW', 'QA', 'BH', 'OM');
        $this->checkThePlacesOfEveryMarket();
        $elsewhere = $this->aPlaceOf($market === 'KW' ? 'QA' : 'KW');
        $good = $this->form($market, $country, $phone, $zip);

        $this->save(['phone' => '+966551234567'] + $good)->assertSessionHasErrors('phone');
        if ($zip !== '') {
            $this->save(['zip' => $wrongZip] + $good)->assertSessionHasErrors('zip');
        }
        $this->save(['region_id' => $elsewhere['region_id']] + $good)->assertSessionHasErrors('region_id');
        $this->save(['city_id' => $elsewhere['city_id']] + $good)->assertSessionHasErrors('city_id');
        $this->assertSame(0, ShippingAddress::count(), $market . ' kept an address one of the four checks refuses');

        $this->save($good)->assertSessionHasNoErrors();
        $saved = ShippingAddress::sole();
        $place = $this->aPlaceOf($market);
        $this->assertSame([$place['region_id'], $place['city_id'], $place['city'], $country, $phone], [(int) $saved->region_id, (int) $saved->city_id, $saved->city, $saved->country, $saved->phone]);

        $this->post(route('address-update'), ['id' => $saved->id, 'phone' => '+966551234567'] + $good)->assertSessionHasErrors('phone');
        $this->post(route('address-update'), ['id' => $saved->id, 'city_id' => $elsewhere['city_id']] + $good)->assertSessionHasErrors('city_id');
        $this->assertSame([$phone, $place['city_id']], [$saved->fresh()->phone, (int) $saved->fresh()->city_id]);
    }

    #[DataProvider('fiveMarkets')]
    public function test_the_checkout_judges_the_same_four(string $market, string $country, string $phone, string $zip, string $wrongZip): void
    {
        $this->setBusinessSetting('billing_input_by_customer', 1);
        $this->signIn();
        $this->importThePlacesOf('AE', 'KW', 'QA', 'BH', 'OM');
        $this->checkThePlacesOfEveryMarket();
        $elsewhere = $this->aPlaceOf($market === 'KW' ? 'QA' : 'KW');
        $good = ['contact_person_name' => 'Sara', 'shipping_method_id' => 0] + $this->form($market, $country, $phone, $zip);
        $wrong = [translate('address_phone_invalid_for_country') => ['phone' => '+966551234567'], translate('address_region_invalid') => ['region_id' => $elsewhere['region_id']], translate('address_city_invalid') => ['city_id' => $elsewhere['city_id']]]
            + ($zip === '' ? [] : [translate('address_postal_code_invalid') => ['zip' => $wrongZip]]);

        foreach ($wrong as $refusal => $value) {
            $this->assertStringContainsString($refusal, json_encode($this->checkout($value + $good)->assertStatus(403)->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $this->assertSame(0, ShippingAddress::count(), $market . ': the checkout kept an address one of the four checks refuses');

        $this->checkout($good)->assertOk();
        $this->assertSame([$this->aPlaceOf($market)['city_id'], $phone], [(int) ShippingAddress::sole()->city_id, ShippingAddress::sole()->phone]);
    }

    private function checkout(array $shipping): TestResponse
    {
        return $this->postJson(route('customer.choose-shipping-address-other'), [
            'physical_product' => 'yes', 'shipping' => http_build_query($shipping), 'billing' => '', 'billing_addresss_same_shipping' => 'true',
        ]);
    }

    public function test_a_place_is_required_only_where_the_setting_names_the_website(): void
    {
        $this->signIn();
        $this->importThePlacesOf('KW');
        $this->checkThePlacesOfEveryMarket();
        $freeText = array_diff_key($this->form('KW', 'Kuwait', '+96551234567', '13001', ['city' => 'Kuwait City']), ['region_id' => true, 'city_id' => true]);

        $this->save($freeText)->assertSessionHasNoErrors();
        $this->assertSame(['Kuwait City', null], [ShippingAddress::sole()->city, ShippingAddress::sole()->city_id]);

        config(['address.other_markets_places_required_on' => ['web']]);
        $this->save($freeText)->assertSessionHasErrors(['region_id', 'city_id']);
        $this->save(['country' => 'Egypt', 'phone' => '+201001234567'] + $freeText)->assertSessionHasNoErrors();
        $this->save(['country' => 'Oman', 'phone' => '+96892123456', 'zip' => '113'] + $freeText)->assertSessionHasNoErrors();
        $this->assertSame(3, ShippingAddress::count(), 'a country without a list of places was asked to pick from one');
    }

    public function test_as_the_platform_ships_nothing_is_judged(): void
    {
        $this->assertSame([[], false], [config('address.other_markets_places_required_on'), config('address.other_markets_places')]);
        $this->signIn();
        $this->importThePlacesOf('KW');
        AddressSchema::setMode(AddressSchema::MODE_OFF);

        $this->save($this->form('KW', 'Kuwait', '+966551234567', 'none', ['city' => 'Kuwait City']))->assertSessionHasNoErrors();
        $this->assertSame(['Kuwait City', null, 'none'], [ShippingAddress::sole()->city, ShippingAddress::sole()->city_id, ShippingAddress::sole()->zip]);
    }

    public function test_the_form_offers_the_markets_places_only_while_they_are_checked(): void
    {
        $this->signIn();
        $this->importThePlacesOf('KW');
        AddressSchema::setMode(AddressSchema::MODE_STRICT);
        $this->assertStringNotContainsString('data-ua-markets="', $this->get(route('account-address'))->assertOk()->getContent());

        config(['address.other_markets_places' => true]);
        $html = $this->get(route('account-address'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-ua-markets="\{&quot;KW&quot;/', $html);
        $this->assertStringContainsString('data-country="KW"', $html);
        $this->assertSame(2, preg_match_all('/data-ua-saudi data-ua-place/', $html), 'the region and the city, and nothing else, are asked of another market');
    }
}
