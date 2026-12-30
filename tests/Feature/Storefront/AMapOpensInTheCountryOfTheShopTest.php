<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\Admin\Settings\BusinessSettingsController;
use App\Http\Controllers\Admin\ThirdParty\GoogleMapAPIController;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Seller;
use App\Models\ShippingAddress;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * Every map opened in Sydney while the shop had chosen no place, and the page of the general settings then stored Sydney as the place of the shop (DEF-PORT-157).
 */
class AMapOpensInTheCountryOfTheShopTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use OpensTheWholeShop;

    private const SYDNEY = ['lat' => '-33.8688', 'lng' => '151.2195'];

    private const NOWHERE = ['lat' => '', 'lng' => ''];

    private const CHOSEN = ['lat' => '33.51', 'lng' => '36.29'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        View::share('errors', new ViewErrorBag());
        $this->actingAs(Admin::query()->first(), 'admin');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: array{lat: string, lng: string}}> */
    public static function capitals(): array
    {
        return [
            'Riyadh' => ['SA', ['lat' => '24.7136', 'lng' => '46.6753']],
            'Baghdad' => ['IQ', ['lat' => '33.3152', 'lng' => '44.3661']],
            'Damascus' => ['SY', ['lat' => '33.5138', 'lng' => '36.2765']],
            'Kuwait' => ['KW', ['lat' => '29.3759', 'lng' => '47.9774']],
        ];
    }

    /** @param array{lat: string, lng: string} $capital */
    #[DataProvider('capitals')]
    public function test_the_maps_of_a_shop_that_chose_no_place_open_in_the_capital_of_its_country(string $country, array $capital): void
    {
        $this->becomeAShopOf($country);

        foreach ([null, ['lat' => null, 'lng' => null], self::SYDNEY] as $kept) {
            $this->theShopKeepsThePlace($kept);

            $this->assertEquals([$capital, $capital, $capital], [$this->mapOfTheKeysPage(), $this->mapOfAnOrder('admin'), $this->mapOfAnOrder('vendor')], json_encode($kept));
            [$opensAt, $posts, $page] = $this->mapOfTheGeneralSettings();
            $this->assertEquals([$capital, self::NOWHERE], [$opensAt, $posts], 'the map opens in the capital, and the form does not say that anybody chose it');
            $this->assertSame(2, preg_match_all('/data-(?:latitude|longitude)="[^"]*">' . preg_quote(translate('not_set'), '/') . '</', $page), 'and neither does the page');
        }
    }

    /** @return array<string, array{0: array<string, string>|null}> */
    public static function placesNobodyChose(): array
    {
        return ['nothing was ever stored' => [null], 'Sydney was stored with the other settings' => [self::SYDNEY]];
    }

    /** @param array<string, string>|null $kept */
    #[DataProvider('placesNobodyChose')]
    public function test_saving_the_general_settings_chooses_no_place_for_the_shop_and_none_for_its_customers(?array $kept): void
    {
        $this->becomeAShopOf('SY');
        $this->theShopKeepsThePlace($kept);

        $this->saveTheGeneralSettings($this->mapOfTheGeneralSettings()[1]);

        $this->assertSame('0933', DB::table('business_settings')->where('type', 'company_phone')->value('value'), 'the rest of the page was saved');
        $this->assertSame($kept === null ? null : json_encode($kept), DB::table('business_settings')->where('type', 'default_location')->value('value'));
        $this->assertSame(['lat' => '0', 'lng' => '0'], $this->placeANewAddressIsPostedWith(), 'what the address book posts for a customer who moved no pin');

        $this->saveTheGeneralSettings(self::CHOSEN);

        $this->assertSame(json_encode(self::CHOSEN), DB::table('business_settings')->where('type', 'default_location')->value('value'), 'a place chosen on the map is stored');
        $this->saveTheGeneralSettings($this->mapOfTheGeneralSettings()[1]);
        $this->assertSame(json_encode(self::CHOSEN), DB::table('business_settings')->where('type', 'default_location')->value('value'), 'and stays with the next save');
    }

    public function test_an_order_sent_to_a_place_nobody_chose_offers_no_map_of_it(): void
    {
        $this->becomeAShopOf('SY');
        $this->theShopKeepsThePlace(null);
        $this->actingAs(Seller::query()->find(WholeShop::SHOP_ID), 'seller');
        $order = Order::query()->findOrFail(WholeShop::CUSTOMERS_ORDER);
        $offersAMap = static fn (array $place): bool => str_contains(view('vendor-views.order.partials.details._label', [
            'order' => $order, 'billing' => null, 'physicalProduct' => true, 'totalDelivered' => 0,
            'shippingAddress' => new ShippingAddress(['contact_person_name' => 'Rima', 'address' => 'Street 1', 'latitude' => $place['lat'], 'longitude' => $place['lng']]),
        ])->render(), '#locationModal');

        $this->assertTrue($offersAMap(self::CHOSEN));
        $this->assertFalse($offersAMap(self::SYDNEY));
    }

    public function test_a_map_opens_where_the_shop_or_the_address_it_is_about_says(): void
    {
        $this->becomeAShopOf('SY');
        $this->theShopKeepsThePlace(self::CHOSEN);

        $this->assertEquals([self::CHOSEN, self::CHOSEN, self::CHOSEN], [$this->mapOfTheKeysPage(), $this->mapOfAnOrder('admin'), $this->mapOfAnOrder('vendor')]);
        $this->assertEquals([self::CHOSEN, self::CHOSEN], array_slice($this->mapOfTheGeneralSettings(), 0, 2));
        $this->assertEquals(['lat' => '36.2', 'lng' => '37.16'], $this->mapOfAnOrder('admin', new ShippingAddress(['latitude' => '36.2', 'longitude' => '37.16'])));
        $this->assertEquals(self::CHOSEN, $this->mapOfAnOrder('admin', new ShippingAddress(['latitude' => self::SYDNEY['lat'], 'longitude' => self::SYDNEY['lng']])), 'an address that was given Sydney because nobody chose a place');
    }

    public function test_the_apps_are_told_the_kept_place_and_a_place_in_the_country_in_the_stead_of_sydney(): void
    {
        $this->becomeAShopOf('IQ');
        $told = function (?array $kept): mixed {
            $this->theShopKeepsThePlace($kept);

            return $this->getJson('/api/v1/config')->assertOk()->json('default_location');
        };

        $this->assertSame(self::CHOSEN, $told(self::CHOSEN));
        $this->assertNull($told(null));
        $this->assertSame(['lat' => '33.3152', 'lng' => '44.3661'], $told(self::SYDNEY));
    }

    /** @param array<string, mixed>|null $place */
    private function theShopKeepsThePlace(?array $place): void
    {
        DB::table('business_settings')->where('type', 'default_location')->delete();
        $place === null || DB::table('business_settings')->insert(['type' => 'default_location', 'value' => json_encode($place)]);
        DB::table('business_settings')->updateOrInsert(['type' => 'map_api_status'], ['value' => '1']);
        Cache::flush();
        clearWebConfigCacheKeys();
    }

    /** @return array{lat: string, lng: string} */
    private function mapOfTheKeysPage(): array
    {
        $page = app(GoogleMapAPIController::class)->index(null)->render();

        return $this->pairIn($page, '/data-latitude="([^"]*)"/', '/data-longitude="([^"]*)"/');
    }

    /** @return array{0: array{lat: string, lng: string}, 1: array{lat: string, lng: string}, 2: string} where the map opens, the place the untouched form posts, and the page */
    private function mapOfTheGeneralSettings(): array
    {
        $page = app(BusinessSettingsController::class)->index(request())->render();

        return [
            $this->pairIn($page, '/data-latitude="([^"]*)"/', '/data-longitude="([^"]*)"/'),
            $this->pairIn($page, '/name="latitude" value="([^"]*)"/', '/name="longitude" value="([^"]*)"/'),
            $page,
        ];
    }

    /** @param array{lat: string, lng: string} $place what the two hidden fields of the map hold */
    private function saveTheGeneralSettings(array $place): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class)->post(route('admin.business-settings.web-config.update'), [
            'company_name' => 'The shop', 'country_code' => 'SY', 'shop_address' => 'Street 1', 'company_email' => 'shop@example.com', 'company_phone' => '0933',
            'pagination_limit' => 10, 'decimal_point_settings' => 0, 'sales_commission' => 0, 'company_copyright_text' => 'The shop', 'cash_on_delivery' => 1,
            'timezone' => 'Asia/Damascus', 'business_mode' => 'multi', 'currency_symbol_position' => 'left',
            'currency_id' => DB::table('business_settings')->where('type', 'system_default_currency')->value('value'),
            'latitude' => $place['lat'], 'longitude' => $place['lng'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.business-settings.web-config.index'));
        Cache::flush();
        clearWebConfigCacheKeys();
    }

    /** @return array{lat: string, lng: string} */
    private function placeANewAddressIsPostedWith(): array
    {
        $this->actingAs(User::query()->findOrFail(WholeShop::CUSTOMER_ID), 'customer');
        $page = $this->get(route('account-address'))->assertOk()->getContent();

        return $this->pairIn($page, '/name="latitude" value="([^"]*)"/', '/name="longitude" value="([^"]*)"/');
    }

    /** @return array{lat: string, lng: string} */
    private function mapOfAnOrder(string $panel, ?ShippingAddress $address = null): array
    {
        $this->actingAs(Seller::query()->find(WholeShop::SHOP_ID), 'seller');
        $order = Order::query()->findOrFail(WholeShop::CUSTOMERS_ORDER);
        $page = view("{$panel}-views.order.partials.details._texts", ['order' => $order, 'shippingAddress' => $address, 'billing' => null])->render();

        return $this->pairIn($page, '/id="shipping-latitude" data-latitude="([^"]*)"/', '/id="shipping-longitude" data-longitude="([^"]*)"/');
    }

    /** @return array{lat: string, lng: string} */
    private function pairIn(string $page, string $latitude, string $longitude): array
    {
        $this->assertSame([1, 1], [preg_match($latitude, $page, $lat), preg_match($longitude, $page, $lng)]);

        return ['lat' => $lat[1], 'lng' => $lng[1]];
    }
}
