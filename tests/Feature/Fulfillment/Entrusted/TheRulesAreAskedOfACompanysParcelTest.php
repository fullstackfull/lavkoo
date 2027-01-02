<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Models\CarrierPlace;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\TellsTheUnitsOfAParcel;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\OwnGoods\ShipmentsOfTheDecisions;
use App\Services\Fulfillment\Providers\Bosta\BostaPickups;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fulfillment\AsksWhoShips;

/** A parcel made for a company reached directly is asked about like any other before it is booked. */
class TheRulesAreAskedOfACompanysParcelTest extends EntrustedTestCase
{
    use AsksWhoShips;

    public function test_every_company_that_carries_the_shops_goods_says_which_units_are_in_a_parcel(): void
    {
        foreach (array_filter((array) config('fulfillment.providers'), static fn (array $one): bool => isset($one['money_of_own_goods'])) as $code => $entry) {
            $this->assertInstanceOf(TellsTheUnitsOfAParcel::class, app($entry['units_of_own_goods'] ?? ''), $code);
        }
    }

    public function test_a_new_company_books_only_where_a_rule_gives_it_the_parcel(): void
    {
        config(['address_coverage.carriers.bosta.needs' => 'country']);
        $this->goodsLieInEgypt();
        $account = $this->prepared($this->bostaShipping());
        $shipment = $this->parcelOf($this->orderOf([1 => [2, 200.0]]), $account);
        $this->rulesAreOn();

        $this->assertSame(HoldReason::WHO_SHIPS, $this->release($shipment)->hold_reason);

        $this->rules([$this->gives('Bosta', [['account' => (new AccountOfACompany('bosta', $account->id))->key(), 'service' => $account->service->value]])]);

        $this->release($shipment);
        $kept = app(KeptDecisions::class)->ofShipment($shipment->id);
        $this->assertSame(FulfillmentStatus::Submitted, $shipment->status, $shipment->hold_reason . ' ' . json_encode($kept?->decision));
        $this->assertNotNull($kept->booked_at);
        $this->assertSame([2], array_column($kept->goods['lines'], 'units'));
    }

    public function test_a_decided_parcel_gets_its_shipment_from_the_place_the_company_knows_by_its_own_number(): void
    {
        config(['address_coverage.carriers.bosta.needs' => 'country']);
        $this->goodsLieInEgypt();
        $account = $this->prepared($this->bostaShipping());
        $order = $this->orderOf([1 => [2, 200.0]]);
        $this->rulesAreOn();
        $this->rules([$this->gives('Bosta', [['account' => (new AccountOfACompany('bosta', $account->id))->key(), 'service' => $account->service->value]])]);
        app(WhoShipsAnOrder::class)->ask($order->id);
        $make = static fn (): array => app(ShipmentsOfTheDecisions::class)->makeFor($order->id);

        $this->assertSame([translate('entrusted_pickup_place_is_missing')], array_values($make()['waiting']), 'no place is guessed');

        app(BostaPickups::class)->keepLocations($account->id);
        $this->assertSame(['loc-1' => 'Main warehouse'], app(CarrierDesks::class)->parcels('bosta')->placesOf((string) $account->id));
        CarrierPlace::create(['provider' => 'bosta', 'account_key' => (string) $account->id, 'place_code' => 'loc-1', 'name' => 'Main warehouse', 'pattern' => PatternOfAPlace::OwnWarehouse, 'warehouse_id' => 1, 'is_active' => true]);
        $made = $make();

        $this->assertSame([], $made['waiting']);
        $shipment = $this->release(ProviderFulfillment::sole());
        $this->assertSame([FulfillmentStatus::Submitted, 'loc-1'], [$shipment->status, $this->factsOf($shipment)->leaves_from]);
        $this->assertSame('loc-1', $this->bosta->lastTo('createDelivery')['body']['businessLocationId']);
    }

    private function goodsLieInEgypt(): void
    {
        foreach (['700007_create_warehouses_table', '700008_create_warehouse_stock_table'] as $table) {
            (require database_path("installation-tables/2026_08_09_{$table}.php"))->up();
        }
        if (!Schema::hasColumn('warehouses', 'country_code')) {
            (require database_path('migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php'))->up();
        }
        DB::table('warehouses')->insert(['id' => 1, 'name' => 'Cairo', 'country_code' => 'EG', 'is_default' => true]);
        DB::table('warehouse_stock')->insert(['warehouse_id' => 1, 'product_id' => 1, 'quantity' => 9]);
    }
}
