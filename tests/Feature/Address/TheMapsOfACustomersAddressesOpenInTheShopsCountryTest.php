<?php

namespace Tests\Feature\Address;

use Illuminate\Support\Facades\View;

/**
 * A shop that chose no place on its map had Sydney stored as its place, and every order whose customer moved no pin was sent there (DEF-PORT-157). The map of the checkout
 * opens in the shop's country and the form posts a zero, as it always did for a shop that had stored nothing.
 */
class TheMapsOfACustomersAddressesOpenInTheShopsCountryTest extends StorefrontTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createCheckoutPageTables();
        View::share('web_config', ['guest_checkout_status' => 1]);
        $this->setBusinessSetting('billing_input_by_customer', 1);
        $this->setBusinessSetting('guest_checkout', 1);
    }

    public function test_a_place_nobody_chose_is_not_posted_with_the_address(): void
    {
        $this->setBusinessSetting('default_location', ['lat' => '-33.8688', 'lng' => '151.2195']);
        $customer = $this->signIn();
        $this->putOneProductInTheCart($customer->id);

        $page = $this->get(route('checkout-details'))->assertOk()->getContent();

        $this->assertSame(4, preg_match_all('/<input type="hidden"[^>]*name="(billing_)?(latitude|longitude)"[^>]*value="0"/', $page));
        $this->assertStringContainsString('id="default-latitude-address" data-value="24.7136"', $page);
        $this->assertStringContainsString('id="default-longitude-address" data-value="46.6753"', $page);
        $this->assertStringNotContainsString('151.2195', $page);
    }

    public function test_the_maps_of_the_address_book_open_at_the_address_or_in_the_country_of_the_shop(): void
    {
        $customer = $this->signIn();
        $this->setBusinessSetting('map_api_status', 1);
        $opensAt = function (string $page): array {
            preg_match('/lat: ([-\d.]+),\s+lng: ([-\d.]+)/', $this->get($page)->assertOk()->getContent(), $place);

            return array_slice($place, 1);
        };
        $placeOf = fn (?string $latitude, ?string $longitude): array => $opensAt(route('address-edit', [
            'id' => $this->makeLegacyAddress($customer->id, overrides: ['latitude' => $latitude, 'longitude' => $longitude])->id,
        ]));

        $this->assertSame(['24.7136', '46.6753'], $opensAt(route('account-address')));
        $this->assertSame(['24.7136', '46.6753'], $placeOf(null, null));
        $this->assertSame(['24.7136', '46.6753'], $placeOf('0', '0'));
        $this->assertSame(['24.7136', '46.6753'], $placeOf('-33.8688', '151.2195'));
        $this->assertSame(['21.5', '39.2'], $placeOf('21.5', '39.2'));
    }
}
