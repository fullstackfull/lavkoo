<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\BusinessSetting;
use App\Models\CarrierParcelStep;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsReturn;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Fulfillment\Entrusted\EntrustedTestCase;
use Tests\Feature\Fulfillment\Entrusted\OpenedAccount;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensPanelPages;

/** One return is given to a company by hand, with the reason. The choice is read before the rules, and no company hears of it until the return is asked for. */
class APersonNamesWhoBringsGoodsBackTest extends EntrustedTestCase
{
    use AsksWhoShips;
    use BuildsAdminEmployees;
    use OpensPanelPages;

    private ProviderFulfillment $parcel;

    private OpenedAccount $brought;

    private OpenedAccount $other;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        (require database_path('migrations/2027_09_15_100100_keep_why_a_return_was_given_by_hand.php'))->up();
        config(['address_coverage.carriers.bosta.needs' => 'country']);
        foreach (['700007_create_warehouses_table', '700008_create_warehouse_stock_table'] as $table) {
            (require database_path("installation-tables/2026_08_09_{$table}.php"))->up();
        }
        (require database_path('migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php'))->up();
        DB::table('warehouses')->insert(['id' => 1, 'name' => 'W1', 'country_code' => 'EG', 'is_default' => 1]);
        DB::table('warehouse_stock')->insert(['warehouse_id' => 1, 'product_id' => 1, 'quantity' => 9]);
        $this->openThePanel();
        $this->brought = $this->prepared($this->bostaShipping());
        $this->other = $this->bostaShipping(key: 'sim-other-key');
        $this->parcel = $this->release($this->parcelOf($this->orderOf([1 => [3, 300.0]]), $this->brought));
        $this->bosta->move('sim-shipping-key', $this->parcel->tracking_number, ['code' => 45, 'value' => 'Delivered']);
        $this->poll();
        $this->parcel->refresh();
        $this->takesBack($this->brought);
        $this->rulesAreOn();
    }

    public function test_the_choice_is_kept_with_its_reason_comes_before_the_rule_and_asks_nobody(): void
    {
        $this->assertSame(FulfillmentStatus::Delivered, $this->parcel->status);
        $this->takesBack($this->other);
        $this->rules([$this->gives('Returns', [['account' => $this->keyOf($this->brought), 'service' => 'shipping']], more: ['jobs' => ['bring_back']])]);
        $asked = Http::recorded()->count();
        $this->get($this->page())->assertOk()->assertSee('name="why"', false);

        $this->post($this->saying(), ['kind' => 'bring_back', 'company' => $this->keyOf($this->other) . '|shipping'])->assertSessionHasErrors('why');
        $this->post($this->saying(), ['kind' => 'bring_back', 'company' => $this->keyOf($this->other) . '|shipping', 'why' => 'The first lost one'])->assertSessionHasNoErrors();

        $kept = WhoShipsReturn::query()->sole();
        $this->assertSame([$this->keyOf($this->other), 'The first lost one', null], [$kept->choice['account'], $kept->choice_why, $kept->asked_at]);
        $this->assertSame([$asked, 0], [Http::recorded()->count(), CarrierParcelStep::query()->count()]);
        $this->assertStringContainsString('The first lost one', (string) DB::table('audit_logs')->where('action', 'shipping.return_given_by_hand')->value('after'));
        $this->get($this->page())->assertSee('The first lost one');

        try {
            $this->bringBack();
            $this->fail('another company was named, so the one that brought it is not asked');
        } catch (NotDone) {
            $this->assertSame([$asked, 0], [Http::recorded()->count(), CarrierParcelStep::query()->count()]);
        }
    }

    public function test_left_to_the_rules_again_the_return_goes_as_the_rules_say(): void
    {
        $this->takesBack($this->other);
        $this->post($this->saying(), ['kind' => 'bring_back', 'company' => $this->keyOf($this->other) . '|shipping', 'why' => 'A try']);
        $this->assertNotNull(WhoShipsReturn::query()->sole()->choice);

        $this->post($this->saying(), ['kind' => 'bring_back', 'company' => ''])->assertSessionHasNoErrors();

        $row = WhoShipsReturn::query()->sole();
        $this->assertSame([null, null, null], [$row->choice, $row->choice_why, $row->chosen_by]);
        $this->assertSame(StateOfAnAsk::Done, $this->bringBack()->state);
        $this->assertNotNull($row->refresh()->asked_at);
        $this->post($this->saying(), ['kind' => 'bring_back', 'company' => $this->keyOf($this->other) . '|shipping', 'why' => 'Too late']);
        $this->assertNull($row->refresh()->choice, 'what was asked for stays as it was asked');
    }

    public function test_a_company_without_the_role_is_refused_and_nothing_is_kept(): void
    {
        $this->post($this->saying(), ['kind' => 'bring_back', 'company' => $this->keyOf($this->other) . '|shipping', 'why' => 'Anyway'])->assertRedirect();

        $this->assertSame(0, WhoShipsReturn::query()->count());
    }

    public function test_while_the_rules_are_off_or_without_the_right_nothing_is_offered(): void
    {
        $this->takesBack($this->other);
        $said = ['kind' => 'bring_back', 'company' => $this->keyOf($this->other) . '|shipping', 'why' => 'Mine'];
        $this->rulesAreOn(false);
        $this->get($this->page())->assertOk()->assertDontSee('name="why"', false);
        $this->post($this->saying(), $said);

        $this->rulesAreOn();
        BusinessSetting::query()->updateOrInsert(['type' => LogisticsRights::SETTING], ['value' => 1]);
        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Book->value]), 'admin');
        $this->get($this->page())->assertOk()->assertDontSee('name="why"', false);
        $this->post($this->saying(), $said);

        $this->assertSame(0, WhoShipsReturn::query()->count());
    }

    public function test_without_a_place_for_the_reason_the_choice_is_not_offered_and_the_return_goes_as_before(): void
    {
        $migration = require database_path('migrations/2027_09_15_100100_keep_why_a_return_was_given_by_hand.php');
        $migration->down();
        $this->get($this->page())->assertOk()->assertDontSee('name="why"', false);
        $this->assertSame(StateOfAnAsk::Done, $this->bringBack()->state);

        $migration->up();
        $migration->up();
        $this->get($this->page())->assertDontSee('name="why"', false);
        $this->assertTrue(Schema::hasColumn('who_ships_returns', 'choice_why'));
    }

    private function bringBack(): CarrierParcelStep
    {
        return app(StepsOfAParcel::class)->ask(parcel: $this->parcel, kind: StepOfAParcel::BringBack, form: bin2hex(random_bytes(4)), by: 1);
    }

    private function takesBack(OpenedAccount $account): void
    {
        app(WhatAnAccountMayDo::class)->giveRole(new AccountOfACompany(provider: $account->provider, id: $account->id), CarrierRole::Returning, isGiven: true, service: $account->service->value);
    }

    private function keyOf(OpenedAccount $account): string
    {
        return (new AccountOfACompany(provider: $account->provider, id: $account->id))->key();
    }

    private function page(): string
    {
        return route('admin.fulfillment-providers.fulfillments.show', $this->parcel->id);
    }

    private function saying(): string
    {
        return route('admin.fulfillment-providers.fulfillments.back-with', $this->parcel->id);
    }
}
