<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\RuleFact;
use App\Models\CarrierGoodsClearance;
use App\Models\Order;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Parcels\FactsTheShopHolds;
use App\Services\Fulfillment\Decision\Parcels\ParcelsOfAnOrder;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use App\Services\Fulfillment\OwnGoods\MoneyOfOwnGoods;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\Fulfillment\SimulatedConnector;

/** A rule may ask for what the shop wrote down somewhere, and for nothing it did not. */
class TheFactsOfARuleAreReadFromTheShopTest extends FulfillmentTestCase
{
    use AsksWhoShips;
    use OpensCarrierAccounts;

    private AccountOfACompany $one;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carrierAccountTables();
        config(['address_coverage.carriers.bosta.needs' => 'country']);
        SimulatedConnector::as('bosta', country: 'SA');
        $this->one = $this->carrierAccount('bosta', 'First', branch: 'SA');
        $this->opensRoad($this->one, 'SA', 'SA');
        $this->rulesAreOn();
        $this->makeOrder(100);
        $this->addLine(100, 7, 2, 35, ProviderCode::TorodPoint);
        $this->makeProduct(7, ProviderCode::TorodPoint);
    }

    protected function tearDown(): void
    {
        CarrierParcelSchema::flush();
        OtoSchema::flush();
        parent::tearDown();
    }

    public function test_what_nobody_wrote_down_is_not_known_and_is_never_taken_for_none(): void
    {
        $parcel = $this->parcelOfTheOrder();

        $this->assertNull($parcel->lines[0]->sizeMillimetres);
        $this->assertNull($parcel->lines[0]->goodsKinds);
        $this->assertNull($parcel->to->areas);
        $this->assertSame(0, $parcel->seller->influencerShopId, 'a shop without links sold it through nobody');
    }

    public function test_the_sides_of_a_piece_and_its_kind_are_read(): void
    {
        $this->places();
        DB::table('products')->where('id', 7)->update(['category_ids' => json_encode([['id' => '4', 'position' => 1]])]);
        $carton = ['product_id' => 7, 'length_cm' => 90, 'width_cm' => 60, 'height_cm' => 50];
        DB::table('packing_units')->insert($carton + ['name' => 'Carton', 'units' => 12]);

        $this->assertNull($this->parcelOfTheOrder()->lines[0]->sizeMillimetres, 'the sides of a carton are not those of a piece');

        DB::table('packing_units')->insert(['length_cm' => 20.5] + $carton + ['name' => 'Piece', 'units' => 1]);
        DB::table('oto_goods_kinds')->insert([['category_id' => 4, 'kind' => 'perfume'], ['category_id' => 5, 'kind' => 'liquid']]);

        $line = $this->parcelOfTheOrder()->lines[0];
        $this->assertSame([205, 600, 500], $line->sizeMillimetres);
        $this->assertSame(['perfume'], $line->goodsKinds);
    }

    public function test_an_address_lies_in_every_zone_that_serves_it_and_one_that_says_too_little_in_none_that_is_known(): void
    {
        (require database_path('installation-tables/2026_08_09_700010_create_shipping_zones_table.php'))->up();
        $facts = app(FactsTheShopHolds::class);
        $this->assertNull($facts->areasOf('SA', 'Riyadh'), 'the shop has no zones');

        $zone = ['base_cost' => 1, 'per_kg_cost' => 0, 'priority' => 1, 'status' => 'active'];
        DB::table('shipping_zones')->insert([
            ['id' => 1, 'name' => 'Kingdom', 'countries' => json_encode(['SA']), 'regions' => null] + $zone,
            ['id' => 2, 'name' => 'Capital', 'countries' => json_encode(['SA']), 'regions' => json_encode(['Riyadh'])] + $zone,
        ]);

        $this->assertSame(['1', '2'], $facts->areasOf('SA', 'riyadh'));
        $this->assertSame(['1'], $facts->areasOf('SA', 'Jeddah'));
        $this->assertNull($facts->areasOf('SA', null), 'it may lie in the capital');
        $this->assertSame([], $facts->areasOf('KW', null));
    }

    public function test_the_person_who_brought_an_order_is_read(): void
    {
        Schema::create('profile_order_credits', static function ($table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('profile_id');
            $table->dateTime('touched_at')->nullable();
        });
        DB::table('profile_order_credits')->insert([
            ['order_id' => 100, 'profile_id' => 31, 'touched_at' => '2027-01-02 10:00:00'], ['order_id' => 100, 'profile_id' => 30, 'touched_at' => '2027-01-01 10:00:00'],
        ]);

        $this->assertSame(31, $this->parcelOfTheOrder()->seller->influencerShopId);
    }

    public function test_a_rule_may_not_ask_for_what_the_shop_does_not_record(): void
    {
        $unrecorded = array_filter(RuleFact::cases(), static fn (RuleFact $fact): bool => !$fact->isRecorded());
        $this->assertSame([RuleFact::Branch, RuleFact::Speed, RuleFact::DeliveryPolicy], array_values($unrecorded));

        try {
            $this->rules([$this->gives('Fast ones', [$this->one], ['speed' => ['in' => ['fast']]])]);
            $this->fail('nothing in the shop says how fast an order is wanted');
        } catch (NotAllowed $refused) {
            $this->assertSame('a_rule_asks_for_what_the_shop_does_not_record', $refused->reasons[0]->key);
        }
    }

    public function test_a_company_nobody_cleared_for_perfume_is_not_chosen_for_it(): void
    {
        $this->places();
        foreach (glob(database_path('migrations/2027_09_14_*.php')) as $migration) {
            (require $migration)->up();
        }
        DB::table('oto_goods_kinds')->insert(['category_id' => 4, 'kind' => 'perfume']);
        config(['fulfillment.providers.bosta.money_of_own_goods' => MoneyOfOwnGoods::class]);
        $this->rules([$this->gives('All', [$this->one])]);
        $ask = fn (array $categories) => $this->whoShips(['from' => 'SA', 'to' => ['country' => 'SA'], 'seller' => ['market' => 'SA'], 'lines' => [['product_id' => 7, 'quantity' => 1, 'category_ids' => $categories]]]);

        $this->assertTrue($ask([5])->isChosen());
        $this->assertContains('nothing_says_that_this_company_takes_these_goods', $this->reasonKeys($ask([4])));

        CarrierGoodsClearance::query()->create(['provider' => 'bosta', 'account_key' => (string) $this->one->id, 'kind' => 'perfume', 'proof' => 'their letter', 'road' => 'SA:SA']);
        $this->assertTrue($ask([4])->isChosen());
    }

    public function test_what_may_travel_is_asked_once_for_a_parcel_however_many_companies_are_looked_at(): void
    {
        $this->places();
        foreach (glob(database_path('migrations/2027_09_14_*.php')) as $migration) {
            (require $migration)->up();
        }
        DB::table('oto_goods_kinds')->insert(['category_id' => 4, 'kind' => 'perfume']);
        config(['fulfillment.providers.bosta.money_of_own_goods' => MoneyOfOwnGoods::class]);
        $companies = [$this->one];
        foreach (range(2, 4) as $number) {
            $company = $this->carrierAccount('bosta', 'Number ' . $number, branch: 'SA');
            $this->opensRoad($company, 'SA', 'SA');
            $companies[] = $company;
        }
        $count = function (array $given): int {
            $this->rules([$this->gives('All', $given)]);
            $ask = fn () => $this->whoShips(['from' => 'SA', 'to' => ['country' => 'SA'], 'seller' => ['market' => 'SA'], 'lines' => [['product_id' => 7, 'quantity' => 1, 'category_ids' => [4]]]]);
            $this->assertCount(count($given), array_keys($this->reasonKeys($ask()), 'nothing_says_that_this_company_takes_these_goods', true));
            DB::flushQueryLog();
            $ask();

            return count(array_filter(DB::getQueryLog(), static fn (array $asked): bool => str_contains($asked['query'], 'oto_goods_kinds') || str_contains($asked['query'], 'carrier_goods_clearances')));
        };
        DB::enableQueryLog();

        $this->assertSame(2, $count([$this->one]));
        $this->assertSame(2, $count($companies));
    }

    private function parcelOfTheOrder(): ParcelAsked
    {
        return array_values(app(ParcelsOfAnOrder::class)->of(Order::query()->findOrFail(100), new Collection()))[0]->asked;
    }

    private function places(): void
    {
        foreach (['2027_09_05_100000_create_carrier_places_and_goods_tables', '2027_09_04_100100_create_the_parcels_of_oto'] as $file) {
            (require database_path("migrations/{$file}.php"))->up();
        }
    }
}
