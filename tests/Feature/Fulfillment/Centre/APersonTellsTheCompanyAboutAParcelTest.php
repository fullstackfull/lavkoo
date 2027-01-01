<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\PatternOfAPlace;
use App\Models\BusinessSetting;
use App\Models\CarrierPlace;
use App\Models\EntrustedParcel;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsDecision;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\OwnGoods\ShipmentsOfTheDecisions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fulfillment\Entrusted\EntrustedTestCase;
use Tests\Feature\Fulfillment\Entrusted\OpenedAccount;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensPanelPages;

/** The size, the opening, a word for the courier and the courier of the shop, said by a person on a page before the booking. */
class APersonTellsTheCompanyAboutAParcelTest extends EntrustedTestCase
{
    use AsksWhoShips;
    use BuildsAdminEmployees;
    use OpensPanelPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePanel();
    }

    public function test_what_is_said_goes_with_the_booking_and_asks_nobody(): void
    {
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 90.0]]), $this->prepared($this->bostaShipping()));
        $asked = Http::recorded()->count();

        $this->get($this->page($parcel))->assertOk()->assertSee('name="size_word"', false)->assertSee('name="courier_note"', false)->assertDontSee('name="may_be_opened"', false)->assertDontSee('name="own_waybill"', false);
        $this->post($this->saying($parcel), ['size_word' => 'LARGE', 'courier_note' => 'Ring twice', 'may_be_opened' => 1])->assertRedirect()->assertSessionHasNoErrors();

        $kept = EntrustedParcel::ofShipment($parcel->id);
        $this->assertSame(['LARGE', 'Ring twice', null], [$kept->size_word, $kept->courier_note, $kept->may_be_opened]);
        $this->assertSame($asked, Http::recorded()->count());

        $this->post($this->saying($parcel), ['size_word' => '', 'courier_note' => 'Ring twice'])->assertSessionHasNoErrors();
        $this->assertNull($kept->refresh()->size_word, 'an emptied field takes back what was said');
        $this->post($this->saying($parcel), ['size_word' => 'ENORMOUS'])->assertSessionHasErrors('size_word');
    }

    public function test_a_booked_parcel_hears_nothing_more(): void
    {
        $parcel = $this->release($this->parcelOf($this->orderOf([1 => [1, 90.0]]), $this->prepared($this->bostaShipping())));

        $this->get($this->page($parcel))->assertOk()->assertDontSee('name="courier_note"', false);
        $this->post($this->saying($parcel), ['courier_note' => 'Too late'])->assertNotFound();
        $this->assertNull(EntrustedParcel::ofShipment($parcel->id)->courier_note);
    }

    public function test_a_parcel_that_needs_the_waybill_of_the_shop_is_made_with_it_on_the_page_of_its_order(): void
    {
        $account = $this->prepared($this->flextock(settings: ['delivery_by' => 'shop']));
        $this->decidedFor($account);
        $this->assertSame([], app(ShipmentsOfTheDecisions::class)->makeFor(100)['made'], 'without the waybill the company takes none');
        $name = WhoShipsDecision::query()->sole()->parcel;

        $this->get(route('admin.fulfillment-providers.who-ships.orders', 100))->assertOk()->assertSee('name="own_waybill"', false)->assertSee('name="may_be_opened"', false);
        $make = route('admin.fulfillment-providers.who-ships.orders.make', 100);
        $this->post($make, ['parcel' => $name, 'own_courier_code' => 'SHOP1'])->assertSessionHasErrors('own_waybill');
        $this->post($make, ['parcel' => $name, 'own_courier_code' => 'SHOP1', 'own_waybill' => 'WB778', 'may_be_opened' => 1])->assertSessionHasNoErrors();

        $made = EntrustedParcel::query()->sole();
        $this->assertSame(['SHOP1', 'WB778', true, EntrustedParcel::NONE], [$made->own_courier_code, $made->own_waybill, $made->may_be_opened, $made->state]);
        $this->assertSame($made->provider_fulfillment_id, WhoShipsDecision::query()->sole()->provider_fulfillment_id);
        $this->get(route('admin.fulfillment-providers.who-ships.orders', 100))->assertDontSee('name="own_waybill"', false);
        $this->post($make, ['parcel' => $name, 'own_courier_code' => 'SHOP1', 'own_waybill' => 'WB779'])->assertRedirect();
        $this->assertSame(1, ProviderFulfillment::query()->count(), 'a parcel has one shipment');
    }

    public function test_who_may_not_book_is_offered_nothing_and_changes_nothing(): void
    {
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 90.0]]), $this->prepared($this->bostaShipping()));
        BusinessSetting::query()->updateOrInsert(['type' => LogisticsRights::SETTING], ['value' => 1]);
        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Accounts->value]), 'admin');

        $this->get($this->page($parcel))->assertOk()->assertDontSee('name="courier_note"', false);
        $this->post($this->saying($parcel), ['courier_note' => 'Mine'])->assertRedirect();

        $this->assertNull(EntrustedParcel::ofShipment($parcel->id)->courier_note);
    }

    private function decidedFor(OpenedAccount $account): void
    {
        foreach (['700007_create_warehouses_table', '700008_create_warehouse_stock_table'] as $table) {
            (require database_path("installation-tables/2026_08_09_{$table}.php"))->up();
        }
        (require database_path('migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php'))->up();
        config(['address_coverage.carriers.flextock.needs' => 'country']);
        DB::table('warehouses')->insert(['id' => 1, 'name' => 'W1', 'country_code' => 'EG', 'is_default' => 1]);
        DB::table('warehouse_stock')->insert(['warehouse_id' => 1, 'product_id' => 1, 'quantity' => 9]);
        $this->orderOf([1 => [1, 90.0]]);
        CarrierPlace::create(['provider' => $account->provider, 'account_key' => (string) $account->id, 'place_code' => 'FC-1', 'name' => 'Its store', 'pattern' => PatternOfAPlace::ContractedWarehouse, 'warehouse_id' => 1, 'is_active' => true]);
        $this->rulesAreOn();
        $this->rules([$this->gives('Inside the country', [['account' => (new AccountOfACompany(provider: $account->provider, id: $account->id))->key(), 'service' => 'fulfilment']])]);
        app(WhoShipsAnOrder::class)->ask(100);
    }

    private function page(ProviderFulfillment $parcel): string
    {
        return route('admin.fulfillment-providers.fulfillments.show', $parcel->id);
    }

    private function saying(ProviderFulfillment $parcel): string
    {
        return route('admin.fulfillment-providers.fulfillments.wishes', $parcel->id);
    }
}
