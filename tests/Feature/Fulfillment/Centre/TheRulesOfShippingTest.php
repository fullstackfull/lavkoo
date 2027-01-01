<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierRole;
use App\Models\BusinessSetting;
use App\Models\WhoShipsDraft;
use App\Models\WhoShipsVersion;
use App\Services\Fulfillment\Centre\LogisticsRights;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\Rules\RuleInWords;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/** The owner's rules on their pages: a draft ships nothing, what is in force is a version, and an order is tried without asking any company. */
class TheRulesOfShippingTest extends WhoShipsTestCase
{
    private AccountOfACompany $cairo;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2027_09_10_110000_keep_who_ships_for_whom', '2027_09_10_120000_keep_the_decision_with_the_parcel', '2027_09_15_100000_keep_the_draft_of_who_ships_for_whom'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $this->cairo = $this->carrierAccount('bosta', 'Bosta Cairo');
        $this->opensRoad($this->cairo, 'EG', 'EG', cash: true);
    }

    public function test_a_rule_is_read_in_words_before_it_is_kept(): void
    {
        $read = $this->post($this->rules('.read', 0), $this->typed());

        $read->assertOk()->assertSee('Inside Egypt')->assertSee('Bosta Cairo');
        $this->assertNull(WhoShipsDraft::query()->first());
        $this->assertSame(0, WhoShipsVersion::count());
    }

    public function test_a_rule_that_is_not_whole_goes_back_to_its_page_with_what_was_typed(): void
    {
        $this->post($this->rules('.read', 0), ['companies' => []] + $this->typed())->assertRedirect($this->rules('.edit', 0));

        $this->get($this->rules('.edit', 0))->assertOk()->assertSee('Inside Egypt');
    }

    public function test_a_kept_rule_waits_in_the_draft_and_is_in_force_only_when_it_is_put_there(): void
    {
        $this->keep($this->typed());

        $this->assertSame(0, WhoShipsVersion::count());
        $this->get($this->rules(''))->assertOk()->assertSee('Inside Egypt')->assertSee(translate('a_draft_waits'));

        $this->post($this->rules('.force'), ['note' => 'The first one'])->assertRedirect($this->rules(''));

        $version = app(OwnersRules::class)->current();
        $this->assertSame([1, 'Inside Egypt'], [$version->number, $version->rules[0]->title]);
        $this->assertGreaterThan(0, $version->rules[0]->id);
        $this->assertNull(WhoShipsDraft::query()->first());
        $this->assertSame('The first one', WhoShipsVersion::query()->value('note'));
    }

    public function test_two_new_rules_are_two_and_a_changed_one_stays_one(): void
    {
        $this->keep($this->typed());
        $this->keep(['title' => 'Everything else', 'priority' => 200] + $this->typed());
        $this->assertSame([-1, -2], array_column(WhoShipsDraft::query()->first()->rules, 'id'));

        $this->keep(['title' => 'Inside Egypt by weight'] + $this->typed(), -1);

        $this->assertSame(['Inside Egypt by weight', 'Everything else'], array_column(WhoShipsDraft::query()->first()->rules, 'title'));
    }

    public function test_a_rule_is_taken_out_and_the_draft_is_thrown_away(): void
    {
        $this->keep($this->typed());
        $this->post($this->rules('.force'));
        $kept = app(OwnersRules::class)->current()->rules[0]->id;

        $this->post($this->rules('.take-out', $kept));
        $this->assertSame([], WhoShipsDraft::query()->first()->rules);
        $this->get($this->rules(''))->assertSee(translate('taken_out_in_the_draft'));

        $this->post($this->rules('.throw-away'));
        $this->assertNull(WhoShipsDraft::query()->first());
        $this->assertCount(1, app(OwnersRules::class)->current()->rules);
    }

    public function test_an_older_version_is_looked_at_and_taken_back_as_a_new_one(): void
    {
        $this->keep($this->typed());
        $this->post($this->rules('.force'));
        $this->keep(['title' => 'Another name'] + $this->typed(), app(OwnersRules::class)->current()->rules[0]->id);
        $this->post($this->rules('.force'));

        $this->get($this->rules('', ['version' => 1]))->assertOk()->assertSee('Inside Egypt')->assertDontSee('Another name');
        $this->get($this->rules('', ['version' => 9]))->assertNotFound();
        $this->post($this->rules('.back', 1), ['based_on' => 2])->assertRedirect($this->rules(''));

        $now = app(OwnersRules::class)->current();
        $this->assertSame([3, 'Inside Egypt'], [$now->number, $now->rules[0]->title]);
    }

    public function test_a_draft_begun_before_another_version_does_not_overwrite_it(): void
    {
        $this->keep($this->typed());
        $meanwhile = app(OwnersRules::class)->save(rules: [], basedOn: 0, by: 5);

        $this->post($this->rules('.force'));

        $this->assertSame($meanwhile->number, app(OwnersRules::class)->current()->number);
        $this->assertNotNull(WhoShipsDraft::query()->first());
    }

    public function test_rules_in_force_choose_nobody_until_they_are_switched_on_and_stop_when_they_are_switched_off(): void
    {
        $this->keep($this->typed());
        $this->post($this->rules('.force'));
        $this->get($this->rules(''))->assertSee(translate('the_rules_are_switched_off'));
        $this->assertFalse(OwnersRules::areOn());

        $this->post($this->rules('.turn'), ['is_on' => 1]);
        $this->assertTrue(OwnersRules::areOn());
        $this->get($this->rules(''))->assertSee(translate('the_rules_choose_the_company'));

        $this->post($this->rules('.turn'), ['is_on' => 0]);
        $this->assertFalse(OwnersRules::areOn());
        $this->assertSame(1, app(OwnersRules::class)->current()->number);
    }

    public function test_writing_and_putting_into_force_are_two_rights(): void
    {
        BusinessSetting::query()->updateOrInsert(['type' => LogisticsRights::SETTING], ['value' => 1]);
        $this->asAnEmployeeWith('business_settings', 'logistics_policy_write');
        $this->keep($this->typed());
        $this->assertNotNull(WhoShipsDraft::query()->first());

        $this->post($this->rules('.force'));
        $this->assertSame(0, WhoShipsVersion::count());

        $this->asAnEmployeeWith('business_settings', 'logistics_policy_approve');
        $this->keep(['title' => 'Not theirs to write'] + $this->typed());
        $this->assertSame(['Inside Egypt'], array_column(WhoShipsDraft::query()->first()->rules, 'title'));
    }

    public function test_an_order_is_tried_and_nothing_is_kept_or_asked(): void
    {
        foreach ([CarrierRole::DeliveryInside, CarrierRole::CashAtTheDoor] as $role) {
            app(WhatAnAccountMayDo::class)->giveRole($this->cairo, $role, true);
        }
        $this->keep($this->typed());
        $this->post($this->rules('.force'));
        $asked = ['job' => 'deliver', 'market' => 'EG', 'from' => 'EG', 'to' => 'EG', 'currency' => 'EGP', 'weight' => 500, 'value' => 300, 'paid' => 'paid', 'customer_pays' => 60];

        $this->try($asked)->assertOk()->assertSee('Bosta Cairo')->assertSee('60.00 EGP');
        $this->try(['to' => 'SA'] + $asked)->assertOk()->assertSee(translate('who_ships_as_before'));

        $this->assertSame(0, Schema::hasTable('who_ships_decisions') ? DB::table('who_ships_decisions')->count() : 0);
        $this->assertSame([], $this->bosta->asked ?? []);
    }

    public function test_a_return_that_no_rule_names_goes_back_with_the_company_that_delivered_it(): void
    {
        app(WhatAnAccountMayDo::class)->giveRole($this->cairo, CarrierRole::DeliveryInside, true);
        $this->keep($this->typed());
        $this->post($this->rules('.force'));
        $asked = ['job' => 'bring_back', 'market' => 'EG', 'from' => 'EG', 'to' => 'EG'];

        $this->try($asked)->assertOk()->assertSee(translate('it_is_not_known_who_brought_this_parcel'));
        $this->try(['brought_by' => $this->cairo->key() . '|'] + $asked)->assertOk()->assertDontSee(translate('it_is_not_known_who_brought_this_parcel'));
    }

    public function test_before_the_tables_are_there_the_pages_say_so(): void
    {
        Schema::drop('who_ships_drafts');
        app(TablesOfTheShop::class)->forget();

        $this->get($this->rules(''))->assertStatus(503)->assertSee('2027_09_15_100000_keep_the_draft_of_who_ships_for_whom');
    }

    public function test_the_choices_of_a_fact_come_by_their_names(): void
    {
        $find = fn (string $fact, string $asked): array => $this->getJson(route('admin.fulfillment-providers.who-ships.rules.choices', ['fact' => $fact, 'q' => $asked]))->assertOk()->json();

        $this->assertSame([['id' => 'EG', 'name' => 'Egypt']], $find('to_country', 'egyp'));
        $this->assertContains(['id' => $this->cairo->key(), 'name' => 'Bosta Cairo'], $find('held_by', 'cairo'));
        $this->assertSame([], $find('customer', 'a name'));
        $this->getJson(route('admin.fulfillment-providers.who-ships.rules.choices', ['fact' => 'nothing']))->assertNotFound();
    }

    public function test_what_the_shop_does_not_record_is_shown_and_cannot_be_asked_for(): void
    {
        $page = $this->get(route('admin.fulfillment-providers.who-ships.rules.edit', 0))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-k-adds="branch"[^>]*disabled/', $page);
        $this->assertDoesNotMatchRegularExpression('/data-k-adds="longest_side"[^>]*disabled/', $page);
        $this->assertStringContainsString(translate('the_shop_does_not_record_this_yet'), $page);
        $this->get(route('admin.fulfillment-providers.who-ships.rules'))->assertOk()->assertSee(RuleInWords::ofReturnsWithoutARule());
    }

    /** @param array<string, mixed> $typed */
    private function keep(array $typed, int $id = 0): void
    {
        $read = $this->post($this->rules('.read', $id), $typed);
        if ($read->status() === 200) {
            $this->post($this->rules('.put', $id), ['rule' => json_encode($read->viewData('said'))]);
        }
    }

    private function try(array $asked): TestResponse
    {
        return $this->get(route('admin.fulfillment-providers.who-ships.try', $asked));
    }

    private function rules(string $step, mixed $with = []): string
    {
        return route('admin.fulfillment-providers.who-ships.rules' . $step, $with);
    }

    /** @return array<string, mixed> */
    private function typed(): array
    {
        return [
            'title' => 'Inside Egypt', 'kind' => 'assign', 'on' => 1, 'priority' => 10, 'jobs' => ['deliver'], 'ranks' => 'own_places',
            'conditions' => ['to_country' => ['asked' => 1, 'in' => ['EG']], 'weight' => ['asked' => 1, 'min' => '', 'max' => '5000']],
            'companies' => [['account' => $this->cairo->key() . '|', 'place' => 1, 'booking' => 'after_approval']],
        ];
    }
}
