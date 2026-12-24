<?php

namespace Tests\Feature\Address;

use App\Models\ShippingAddress;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ImportsThePlacesOfFiveMarkets;

/**
 * The phone, the postal code, the region and the city of an address in each of the five markets, where staff and sellers write one: the address of an
 * order and a customer added at the till, in both panels (H1-02, H1-05, A2-06).
 */
class AnAddressOfEachMarketIsJudgedInThePanelsTest extends PanelAddressTestCase
{
    use ImportsThePlacesOfFiveMarkets;

    private const ORDER_ID = 300;

    private const SELLER_ID = 5;

    /** @return array<string, array{string, string, string, string, string, string}> each market in each panel */
    public static function everyMarketInBothPanels(): array
    {
        $cases = [];
        foreach (self::fiveMarkets() as $name => $market) {
            $cases[$name . ', the admin panel'] = ['admin', ...$market];
            $cases[$name . ', the vendor panel'] = ['vendor', ...$market];
        }

        return $cases;
    }

    private function signInTo(string $panel): void
    {
        $panel === 'admin' ? $this->actingAsAdmin() : $this->actingAsVendor(self::SELLER_ID);
        $this->importThePlacesOf('AE', 'KW', 'QA', 'BH', 'OM');
        $this->checkThePlacesOfEveryMarket();
    }

    #[DataProvider('everyMarketInBothPanels')]
    public function test_the_address_of_an_order_is_judged(string $panel, string $market, string $country, string $phone, string $zip, string $wrongZip): void
    {
        $this->signInTo($panel);
        $kept = $this->legacySnapshot(['country' => $country, 'phone' => $phone, 'zip' => $zip, 'city' => 'as it was']);
        $this->insertPanelOrder(self::ORDER_ID, $kept, $kept, ['seller_id' => self::SELLER_ID, 'seller_is' => 'seller']);
        $elsewhere = $this->aPlaceOf($market === 'KW' ? 'QA' : 'KW');
        $place = $this->aPlaceOf($market);
        $good = ['order_id' => self::ORDER_ID, 'address_type' => 'shipping', 'name' => 'Huda', 'phone_number' => $phone, 'country' => $country, 'zip' => $zip,
            'region_id' => $place['region_id'], 'city_id' => $place['city_id'], 'address' => 'Street 4', 'latitude' => '1', 'longitude' => '1'];
        $wrong = [['phone_number' => '+966551234567'], ['region_id' => $elsewhere['region_id']], ['city_id' => $elsewhere['city_id']], ...($zip === '' ? [] : [['zip' => $wrongZip]])];

        foreach ($wrong as $value) {
            $this->post(route($panel . '.orders.address-update'), $value + $good);
            $this->assertSame('as it was', $this->storedCopy(self::ORDER_ID)['city'], $market . ' took ' . json_encode($value));
        }

        $this->post(route($panel . '.orders.address-update'), $good)->assertRedirect();
        $copy = $this->storedCopy(self::ORDER_ID);
        $this->assertSame([$place['region_id'], $place['city_id'], $place['city'], $country], [(int) $copy['region_id'], (int) $copy['city_id'], $copy['city'], $copy['country']]);
    }

    #[DataProvider('everyMarketInBothPanels')]
    public function test_a_customer_added_at_the_till_is_judged(string $panel, string $market, string $country, string $phone, string $zip, string $wrongZip): void
    {
        $this->signInTo($panel);
        $elsewhere = $this->aPlaceOf($market === 'KW' ? 'QA' : 'KW');
        $place = $this->aPlaceOf($market);
        $good = ['f_name' => 'Huda', 'l_name' => 'Ali', 'email' => 'huda@example.test', 'phone' => $phone, 'country' => $country, 'zip_code' => $zip,
            'region_id' => $place['region_id'], 'city_id' => $place['city_id'], 'address' => 'Street 4'];
        $wrong = [['phone' => '+966551234567'], ['region_id' => $elsewhere['region_id']], ['city_id' => $elsewhere['city_id']], ...($zip === '' ? [] : [['zip_code' => $wrongZip]])];

        foreach ($wrong as $value) {
            $this->postJson(route($panel . '.customer.add'), $value + $good);
            $this->assertSame([0, 0], [User::count(), ShippingAddress::count()], $market . ' took ' . json_encode($value));
        }

        $this->postJson(route($panel . '.customer.add'), $good)->assertOk()->assertJson(['success' => true]);
        $this->assertSame([$place['region_id'], $place['city_id']], [(int) ShippingAddress::sole()->region_id, (int) ShippingAddress::sole()->city_id]);
    }
}
