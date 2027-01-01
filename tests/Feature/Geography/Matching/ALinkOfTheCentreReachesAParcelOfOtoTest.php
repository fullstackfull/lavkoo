<?php

namespace Tests\Feature\Geography\Matching;

use App\Models\CarrierPlaceScope;
use App\Models\Order;
use App\Models\OtoAccount;
use App\Models\OtoChoiceRule;
use App\Models\OtoPickupPlace;
use App\Models\ShippingAddress;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use App\Services\Fulfillment\Providers\Oto\OtoParcelRequest;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use App\Services\Fulfillment\Providers\Oto\OtoPickupPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoRefusal;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Geography\Matching\Decider;
use App\Services\Geography\Matching\PlaceDecisions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fulfillment\OtoSimulator;

/** What a person links in the centre is what stands on the parcel, whatever the customer wrote. OTO is played by the simulator. */
class ALinkOfTheCentreReachesAParcelOfOtoTest extends CarrierPlacesTestCase
{
    private OtoSimulator $oto;

    private OtoAccount $account;

    private CarrierPlaceScope $link;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (glob(database_path('migrations/2027_09_04_*.php')) as $file) {
            (require $file)->up();
        }
        OtoSchema::flush();
        $this->oto = OtoSimulator::start();
        $this->account = $this->accountThatSends();
        $this->link = $this->scope(accountId: $this->account->id, carrier: 'oto', environment: OtoEnvironment::Test->value);
        $this->read($this->link);
    }

    public function test_the_city_a_person_linked_goes_to_oto_and_not_the_words_of_the_address(): void
    {
        $this->linkTo('Al Kharj');
        $order = $this->orderTo(['city' => 'A name OTO does not know', 'city_id' => $this->ids['riyadh']]);

        $shipment = app(OtoParcels::class)->make(new OtoParcelRequest(order: $order, accountId: $this->account->id, pickupCode: 'RUH-1', units: [DB::table('order_details')->value('id') => 1]));
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $shipment->id, manual: true);

        $this->assertSame('Al Kharj', $this->oto->lastTo('createOrder')['customer']['city']);
    }

    public function test_a_place_of_the_directory_is_asked_for_the_city_it_stands_for(): void
    {
        $this->linkTo('Al Kharj');
        foreach (glob(database_path('migrations/2027_09_01_*.php')) as $file) {
            (require $file)->up();
        }
        $this->assertTrue(Schema::hasTable('geo_legacy_places'));
        $placeId = 5001;
        DB::table('geo_places')->insert(['id' => $placeId, 'country_code' => 'SA', 'path' => "/{$placeId}/", 'level' => 'city', 'name' => 'Riyadh', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('geo_legacy_places')->insert(['kind' => 'city', 'legacy_id' => $this->ids['riyadh'], 'place_id' => $placeId, 'found_by' => 'a_person', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('Al Kharj', $this->cityFor(['city' => 'x', 'geo_place_id' => $placeId]));
        $this->assertNull($this->cityFor(['city' => 'x', 'geo_place_id' => $placeId + 1]));
    }

    public function test_a_city_decided_as_not_served_is_not_reached_by_its_name(): void
    {
        $address = ['city' => 'Riyadh', 'city_id' => $this->ids['riyadh']];
        $this->assertSame('Riyadh', $this->cityFor($address));
        $decisions = app(PlaceDecisions::class);
        $decisions->notServed(scope: $this->link, placeId: $this->ids['riyadh'], mark: $decisions->mark($this->link, $this->ids['riyadh']), by: new Decider(1), replaces: true);

        $this->assertNull($this->cityFor($address));
        $this->expectException(OtoRefusal::class);
        app(OtoParcels::class)->make(new OtoParcelRequest(order: $this->orderTo($address), accountId: $this->account->id, pickupCode: 'RUH-1', units: [DB::table('order_details')->value('id') => 1]));
    }

    private function cityFor(array $address): ?string
    {
        return app(OtoPlaces::class)->destinationOf(app(OtoAccounts::class)->configOf($this->account), $address, 'SA')?->cityWord;
    }

    private function linkTo(string $name): void
    {
        $decisions = app(PlaceDecisions::class);
        $listed = DB::table('provider_cities')->where('provider', $this->link->listKey())->where('name_en', $name)->value('external_id');
        $decisions->approve(scope: $this->link, placeId: $this->ids['riyadh'], externalId: $listed, mark: $decisions->mark($this->link, $this->ids['riyadh']), by: new Decider(1), replaces: true);
    }

    /** @param array<string, mixed> $address */
    private function orderTo(array $address): Order
    {
        $kept = AddressSnapshot::build(new ShippingAddress($address + ['contact_person_name' => 'Example Person', 'phone' => '0551234567', 'address' => 'Example Road 1', 'country' => 'SA']));
        $order = $this->makeOrder(100, ['shipping_address_data' => json_encode($kept)]);
        $this->makeProduct(1);
        $line = $this->addLine(100, 1);
        DB::table('order_details')->where('id', $line)->update(['product_details' => json_encode(['id' => 1, 'name' => 'Example', 'code' => 'SKU1', 'weight_grams' => 500])]);

        return $order;
    }

    private function accountThatSends(): OtoAccount
    {
        $this->oto->account(refreshToken: 'sim-one', facts: ['pickup_locations' => [['code' => 'RUH-1', 'name' => 'Main warehouse', 'city' => 'Riyadh', 'country' => 'SA', 'type' => 'warehouse']]]);
        $accounts = app(OtoAccounts::class);
        $account = $accounts->save(
            id: $accounts->open(name: 'Simulated account', environment: OtoEnvironment::Test, country: 'SA')->id,
            enabled: true,
            settings: ['switches' => array_fill_keys(OtoSwitch::values(), true), 'dry_run' => false],
            secrets: [OtoAccounts::REFRESH_TOKEN => 'sim-one'],
        );
        app(OtoPlaces::class)->read($accounts->configOf($account), 'SA');
        app(OtoPickupPlaces::class)->read($accounts->configOf($account));
        OtoPickupPlace::query()->update(['is_used' => true]);
        OtoChoiceRule::create(['oto_account_id' => $account->id, 'title' => 'Everywhere', 'rank_by' => OtoChoiceRule::CHEAPEST, 'carriers' => ['smsa']]);

        return $account;
    }
}
