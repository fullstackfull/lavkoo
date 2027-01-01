<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Models\EntrustedGood;
use App\Models\EntrustedPickup;
use App\Models\EntrustedPlace;
use App\Models\EntrustedStock;
use App\Services\Fulfillment\Centre\LogisticsRight;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fulfillment\Entrusted\EntrustedTestCase;
use Tests\Feature\Fulfillment\Entrusted\OpenedAccount;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\OpensPanelPages;

/** Places, goods, stock and the courier of Bosta and Flextock, by the buttons of one page over their simulators. */
class WhatACompanyKeepsForTheShopTest extends EntrustedTestCase
{
    use BuildsAdminEmployees;
    use OpensPanelPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePanel();
    }

    public function test_to_open_the_page_asks_nobody_and_a_closed_operation_says_why(): void
    {
        $account = $this->bostaWarehouse(open: []);
        $asked = Http::recorded()->count();

        $this->get($this->at($account))->assertOk()->assertSee(translate('what_it_told_us'))->assertDontSee('"' . $this->at($account, '.goods') . '"', false)->assertSee('k-kept__why', false);
        $this->post($this->at($account, '.goods'))->assertRedirect();
        $this->post($this->at($account, '.stock'))->assertRedirect();

        $this->assertSame($asked, Http::recorded()->count());
        $this->assertSame([0, 0], [EntrustedGood::count(), EntrustedStock::count()]);
    }

    public function test_places_goods_and_stock_are_read_and_a_person_says_what_is_the_same(): void
    {
        $account = $this->bostaWarehouse(stock: ['SKU1' => 10, 'SKU2' => 4, 'THEIRS' => 7]);
        foreach ([1, 2, 3] as $id) {
            $this->makeProduct($id);
            DB::table('products')->where('id', $id)->update(['code' => 'SKU' . $id, 'added_by' => 'admin', 'product_type' => 'physical']);
        }

        $this->post($this->at($account, '.places'), ['for' => 'fulfilment'])->assertRedirect();
        $this->assertGreaterThan(0, EntrustedPlace::where('carrier_account_id', $account->id)->count());
        $this->post($this->at($account, '.goods'))->assertRedirect();
        $this->assertSame(['SKU1', 'SKU2'], EntrustedGood::where('state', 'proposed')->orderBy('company_sku')->pluck('company_sku')->all());

        [$one, $two] = EntrustedGood::orderBy('company_sku')->get()->all();
        $this->post($this->at($account, '.goods.decide', [$one->id]), ['same' => 1])->assertRedirect();
        $this->post($this->at($account, '.goods.decide', [$two->id]), ['same' => 0])->assertRedirect();
        $this->post($this->at($account, '.goods.pair'), ['thing' => 'SKU3', 'its_sku' => 'THEIRS'])->assertRedirect();
        $this->assertSame(['agreed', 'refused'], [$one->refresh()->state, $two->refresh()->state]);
        $this->assertSame(1, (int) $one->decided_by);
        $this->assertSame(3, (int) EntrustedGood::where('company_sku', 'THEIRS')->where('state', 'agreed')->sole()->product_id);

        $this->post($this->at($account, '.stock'))->assertRedirect();
        $this->assertSame(2, EntrustedStock::where('carrier_account_id', $account->id)->distinct()->count('company_sku'));
        $this->get($this->at($account, with: ['show' => 'agreed']))->assertOk()->assertSee('SKU1')->assertSee('THEIRS')->assertDontSee('SKU2');
    }

    public function test_a_match_of_another_account_cannot_be_decided_here(): void
    {
        $mine = $this->bostaWarehouse();
        $other = $this->bostaWarehouse(key: 'sim-other-key');
        $good = EntrustedGood::create(['carrier_account_id' => $other->id, 'product_id' => 1, 'variant_key' => '', 'company_sku' => 'SKU1', 'state' => EntrustedGood::PROPOSED]);

        $this->post($this->at($mine, '.goods.decide', [$good->id]), ['same' => 1])->assertNotFound();
        $this->assertSame(EntrustedGood::PROPOSED, $good->refresh()->state);
    }

    public function test_the_places_of_flextock_come_in_a_file_and_none_is_left_lying_about(): void
    {
        $account = $this->flextock();
        $before = glob(sys_get_temp_dir() . '/*.csv');
        $list = UploadedFile::fake()->createWithContent('places.csv', "country,city,area\nEgypt,Cairo,Heliopolis\nEgypt,Giza,Dokki\n");

        $this->post($this->at($account, '.places'), ['for' => 'fulfilment'])->assertSessionHasErrors('list');
        $this->post($this->at($account, '.places'), ['for' => 'fulfilment', 'list' => $list])->assertRedirect();

        $this->assertSame(2, EntrustedPlace::where('carrier_account_id', $account->id)->count());
        $this->assertSame($before, glob(sys_get_temp_dir() . '/*.csv'));
        $this->get($this->at($account))->assertOk()->assertDontSee(translate('the_courier_comes'));
    }

    public function test_the_courier_is_asked_once_for_a_place_and_a_day_and_can_be_called_off(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $this->release($this->parcelOf($this->cashOrder(400.0), $account, leavesFrom: 'loc-1'));
        $day = now()->addDays(2)->toDateString();
        $visit = ['leaves_from' => 'loc-1', 'day' => $day, 'contact' => 'Made up', 'phone' => '+201000000000'];

        $this->post($this->at($account, '.pickup-places'))->assertRedirect();
        $this->get($this->at($account))->assertOk()->assertSee('Main warehouse');
        $this->post($this->at($account, '.courier'), $visit)->assertRedirect();
        $this->post($this->at($account, '.courier'), $visit)->assertRedirect();
        $this->assertSame([EntrustedPickup::MADE, 1], [EntrustedPickup::sole()->state, (int) EntrustedPickup::sole()->made_by]);

        $this->post($this->at($account, '.courier.look', [EntrustedPickup::sole()->id]))->assertRedirect();
        $this->get($this->at($account))->assertOk()->assertSee(translate('pickup_state_made'));
        $this->post($this->at($account, '.courier.call-off', [EntrustedPickup::sole()->id]))->assertRedirect();
        $this->assertSame(EntrustedPickup::CANCELLED, EntrustedPickup::sole()->state);
    }

    public function test_each_button_takes_its_own_right(): void
    {
        $account = $this->bostaWarehouse();
        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Book->value]), 'admin');

        $this->get($this->at($account))->assertOk()->assertDontSee('"' . $this->at($account, '.goods') . '"', false);
        $this->post($this->at($account, '.goods'))->assertRedirect(route('admin.fulfillment-providers.index'));
        $this->assertSame(0, EntrustedGood::count());

        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Accounts->value]), 'admin');
        $this->post($this->at($account, '.courier'), [])->assertRedirect(route('admin.fulfillment-providers.index'));
    }

    public function test_a_company_that_keeps_nothing_has_no_such_page(): void
    {
        $account = $this->carrierAccount('mylerz', 'Made up');

        $this->get(route('admin.fulfillment-providers.who-ships.kept', ['mylerz', $account->id]))->assertNotFound();
    }

    /** @param list<int> $more @param array<string, string> $with */
    private function at(OpenedAccount $account, string $step = '', array $more = [], array $with = []): string
    {
        return route('admin.fulfillment-providers.who-ships.kept' . $step, [$account->provider, $account->id, ...$more] + $with);
    }
}
