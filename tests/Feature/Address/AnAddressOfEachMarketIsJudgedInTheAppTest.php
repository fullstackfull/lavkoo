<?php

namespace Tests\Feature\Address;

use App\Models\ShippingAddress;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ImportsThePlacesOfFiveMarkets;

/**
 * The phone, the postal code, the region and the city of an address in each of the five markets, through the customer app's own address book
 * (H1-02, H1-05, A2-06). The website's half is {@see AnAddressOfEachMarketIsJudgedOnTheWebsiteTest}.
 */
class AnAddressOfEachMarketIsJudgedInTheAppTest extends ApiAddressTestCase
{
    use ImportsThePlacesOfFiveMarkets;

    private const ADD = '/api/v1/customer/address/add';

    private const UPDATE = '/api/v1/customer/address/update';

    private function refused(TestResponse $answer, string $field): void
    {
        $this->assertContains($field, array_column($answer->assertStatus(403)->json('errors') ?? [], 'code'), 'refused, and not for its ' . $field);
    }

    #[DataProvider('fiveMarkets')]
    public function test_the_app_is_judged_by_the_same_four(string $market, string $country, string $phone, string $zip, string $wrongZip): void
    {
        $this->asCustomer($this->makeCustomer());
        $this->importThePlacesOf('AE', 'KW', 'QA', 'BH', 'OM');
        $this->checkThePlacesOfEveryMarket();
        $elsewhere = $this->aPlaceOf($market === 'KW' ? 'QA' : 'KW');
        $place = $this->aPlaceOf($market);
        $good = ['contact_person_name' => 'Sara', 'address_type' => 'home', 'address' => 'Street 12', 'country' => $country, 'phone' => $phone, 'zip' => $zip, 'latitude' => '1', 'longitude' => '1'] + $place;

        $this->refused($this->postJson(self::ADD, ['phone' => '+966551234567'] + $good), 'phone');
        $this->refused($this->postJson(self::ADD, ['region_id' => $elsewhere['region_id']] + $good), 'region_id');
        $this->refused($this->postJson(self::ADD, ['city_id' => $elsewhere['city_id']] + $good), 'city_id');
        if ($zip !== '') {
            $this->refused($this->postJson(self::ADD, ['zip' => $wrongZip] + $good), 'zip');
        }
        $this->assertSame(0, ShippingAddress::count());

        $this->postJson(self::ADD, $good)->assertOk();
        $saved = ShippingAddress::sole();
        $this->assertSame([$place['region_id'], $place['city_id'], $place['city']], [(int) $saved->region_id, (int) $saved->city_id, $saved->city]);

        $this->refused($this->postJson(self::UPDATE, ['id' => $saved->id, 'phone' => '+966551234567']), 'phone');
        if ($zip !== '') {
            $this->refused($this->postJson(self::UPDATE, ['id' => $saved->id, 'zip' => $wrongZip]), 'zip');
        }
        $this->assertSame([$phone, $place['city_id']], [$saved->fresh()->phone, (int) $saved->fresh()->city_id]);
    }

    public function test_an_app_that_sends_free_text_is_refused_only_once_the_setting_names_the_app(): void
    {
        $this->asCustomer($this->makeCustomer());
        $this->importThePlacesOf('KW');
        $this->checkThePlacesOfEveryMarket();
        $freeText = ['contact_person_name' => 'Sara', 'address_type' => 'home', 'address' => 'Street 12', 'country' => 'Kuwait', 'phone' => '+96551234567', 'city' => 'Kuwait City', 'latitude' => '1', 'longitude' => '1'];

        config(['address.other_markets_places_required_on' => ['web', 'panel']]);
        $this->postJson(self::ADD, $freeText)->assertOk();
        config(['address.other_markets_places_required_on' => ['web', 'panel', 'api']]);
        $this->refused($this->postJson(self::ADD, $freeText), 'region_id');
        $this->assertSame(1, ShippingAddress::count());
    }
}
