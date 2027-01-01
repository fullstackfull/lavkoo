<?php

namespace Tests\Feature\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Enums\Geography\PlaceService;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Geography\Address\DeliveryCoverage;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Data\PlaceAsked;
use App\Services\Shipping\EligibilityDecision;
use App\Services\Shipping\ShippingEligibility;
use App\Services\Shipping\ShippingRefusal;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a customer is told before paying: the carrier goes there, it does not, a person has to link the place, or nobody knows. */
class APlaceIsServedInFourAnswersTest extends PlacesTestCase
{
    private const GROUP = 'group-1';

    private const CARRIER = 'torod_point';

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('integration_settings')) {
            (require database_path('migrations/2026_11_05_100000_create_provider_fulfillment_tables.php'))->up();
        }
        foreach (['carts', 'products'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->string('fulfillment_provider')->nullable();
            $table->string('product_type')->default('physical');
            $table->unsignedInteger('weight_grams')->nullable();
            $table->timestamps();
        });
        Schema::create('carts', static function (Blueprint $table): void {
            $table->id();
            $table->string('cart_group_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->boolean('is_checked')->default(true);
            $table->timestamps();
        });
    }

    private function goodsOf(?string $carrier, int $id = 1, ?int $grams = null, int $quantity = 1, string $type = 'physical'): void
    {
        DB::table('products')->insert(['id' => $id, 'fulfillment_provider' => $carrier, 'product_type' => $type, 'weight_grams' => $grams]);
        DB::table('carts')->insert(['cart_group_id' => self::GROUP, 'product_id' => $id, 'quantity' => $quantity]);
    }

    private function carrierAnswers(PlaceService $service): void
    {
        $this->app->instance(ResolvesPlacesForCarriers::class, new class($service) implements ResolvesPlacesForCarriers {
            public function __construct(private readonly PlaceService $service)
            {
            }

            public function resolve(CarrierScope $scope, int $placeId): CarrierPlace
            {
                return new CarrierPlace(service: $this->service);
            }
        });
        $this->app->forgetInstance(DeliveryCoverage::class);
    }

    private function decide(?int $cityId, string $country = 'SA', ?string $written = null): EligibilityDecision
    {
        return app(ShippingEligibility::class)->decide(
            cartGroupIds: [self::GROUP], destination: $country, cityId: $cityId, place: new PlaceAsked(cityId: $cityId, city: $written),
        );
    }

    private function aCity(): int
    {
        return (int) DB::table('address_cities')->orderBy('id')->value('id');
    }

    public function test_switched_off_nothing_is_asked_of_any_carrier(): void
    {
        $this->goodsOf(carrier: self::CARRIER);
        $this->mock(ResolvesPlacesForCarriers::class)->shouldNotReceive('resolve');

        $this->assertFalse(ShippingEligibility::isAsked());
        $this->assertEquals(EligibilityDecision::local(), $this->decide(cityId: $this->aCity()));
        $this->assertSame(['kind' => 'local', 'allowed' => true, 'reasons' => []], $this->decide(cityId: null)->toArray());
    }

    public function test_only_a_place_that_is_served_lets_a_customer_pay(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: self::CARRIER);

        $expected = [
            [PlaceService::Served, []],
            [PlaceService::NotServed, [ShippingRefusal::NO_CARRIER_SERVES_THIS_CITY]],
            [PlaceService::NeedsLink, [ShippingRefusal::PLACE_IS_NOT_LINKED]],
            [PlaceService::Unknown, [ShippingRefusal::DELIVERY_IS_NOT_CONFIRMED]],
        ];
        foreach ($expected as [$service, $reasons]) {
            $this->carrierAnswers($service);
            $this->assertSame($reasons, $this->decide(cityId: $this->aCity())->reasons, $service->value);
        }
    }

    public function test_an_address_without_a_city_of_the_lists_is_not_taken_for_served(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: self::CARRIER);
        $this->carrierAnswers(PlaceService::Served);

        $this->assertSame([ShippingRefusal::DELIVERY_IS_NOT_CONFIRMED], $this->decide(cityId: null)->reasons);
        $this->assertSame([ShippingRefusal::DELIVERY_IS_NOT_CONFIRMED], $this->decide(cityId: null, written: 'Nowhere at all')->reasons);
        $this->assertSame([ShippingRefusal::DELIVERY_IS_NOT_CONFIRMED], $this->decide(cityId: 99999999)->reasons, 'a city that is not in the lists');
    }

    public function test_an_old_address_whose_written_city_can_only_be_one_is_still_served(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: self::CARRIER);
        $this->carrierAnswers(PlaceService::Served);

        $this->assertTrue($this->decide(cityId: null, written: 'Riyadh')->allowed);
    }

    public function test_missing_tables_are_not_an_answer_of_the_carrier(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: self::CARRIER);

        $this->mock(ProviderCityMappingService::class)->shouldReceive('available')->andReturnFalse();

        $this->assertSame([ShippingRefusal::DELIVERY_IS_NOT_CONFIRMED], $this->decide(cityId: $this->aCity())->reasons);
    }

    public function test_a_carrier_that_needs_no_link_is_not_asked_for_one(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: 'm5azn');
        $this->carrierAnswers(PlaceService::NeedsLink);

        $this->assertTrue($this->decide(cityId: $this->aCity())->allowed);
        $this->assertTrue($this->decide(cityId: null, written: 'Any town')->allowed);
        $this->assertFalse($this->decide(cityId: null)->allowed, 'it is told a city and there is none');
    }

    public function test_the_shops_own_delivery_and_goods_without_a_parcel_ask_no_carrier(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: null, id: 1);
        $this->goodsOf(carrier: self::CARRIER, id: 2, type: 'digital');

        $this->assertTrue($this->decide(cityId: null)->allowed);
    }

    public function test_a_country_the_contract_does_not_name_is_not_served(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: self::CARRIER);
        $this->carrierAnswers(PlaceService::Served);

        $this->assertSame([ShippingRefusal::NO_CARRIER_SERVES_THIS_CITY], $this->decide(cityId: $this->aCity(), country: 'KW')->reasons);
    }

    public function test_a_parcel_is_judged_by_weight_only_where_the_contract_has_a_limit(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: self::CARRIER, grams: 4000, quantity: 3);
        $this->carrierAnswers(PlaceService::Served);

        $this->assertTrue($this->decide(cityId: $this->aCity())->allowed, 'no limit was written down');

        config(['address_coverage.carriers.torod_point.max_weight_grams' => 12000]);
        $this->assertTrue($this->decide(cityId: $this->aCity())->allowed, 'exactly the limit');

        config(['address_coverage.carriers.torod_point.max_weight_grams' => 11999]);
        $this->assertSame([ShippingRefusal::PARCEL_IS_TOO_HEAVY], $this->decide(cityId: $this->aCity())->reasons);

        $this->goodsOf(carrier: self::CARRIER, id: 2);
        config(['address_coverage.carriers.torod_point.max_weight_grams' => 50000]);
        $this->assertSame([ShippingRefusal::PARCEL_IS_TOO_HEAVY], $this->decide(cityId: $this->aCity())->reasons, 'goods nobody weighed are not confirmed');
    }

    public function test_asking_ten_times_writes_nothing_and_answers_the_same(): void
    {
        $this->switchOn(AddressAbility::CoverageInFourAnswers);
        $this->goodsOf(carrier: self::CARRIER);
        $this->carrierAnswers(PlaceService::NeedsLink);
        $first = $this->decide(cityId: $this->aCity());

        DB::enableQueryLog();
        foreach (range(1, 9) as $time) {
            $this->assertEquals($first, $this->decide(cityId: $this->aCity()), "time {$time}");
        }
        $writes = array_filter(DB::getQueryLog(), static fn (array $query): bool => preg_match('/^\s*(insert|update|delete)/i', $query['query']) === 1);
        $this->assertSame([], $writes);
    }
}
