<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\HowItIsBooked;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\WhereABookingStands;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Models\IntegrationSetting;
use App\Models\WhoShipsVersion;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Contracts\DecidesWhoShips;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\CarrierService;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\Decision\Rules\RuleInWords;
use App\Services\Fulfillment\Decision\Trying\TryingTheRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\Fulfillment\SimulatedConnector;

/** The owner says who ships for whom. What is not allowed goes first, the owner's order after it, and nobody is ever picked because he stands first in a list. */
class WhoShipsForWhomTest extends FulfillmentTestCase
{
    use AsksWhoShips;
    use OpensCarrierAccounts;

    private WhatAnAccountMayDo $may;

    private SimulatedConnector $bosta;

    private SimulatedConnector $mylerz;

    private AccountOfACompany $one;

    private AccountOfACompany $two;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carrierAccountTables();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        config(['address_coverage.carriers.bosta.needs' => 'country', 'address_coverage.carriers.mylerz.needs' => 'country', 'address_coverage.carriers.flextock.needs' => 'country']);
        $this->bosta = SimulatedConnector::as('bosta');
        $this->mylerz = SimulatedConnector::as('mylerz');
        $this->may = app(WhatAnAccountMayDo::class);
        $this->one = $this->carrierAccount('bosta', 'First');
        $this->two = $this->carrierAccount('mylerz', 'Second');
        $this->opensRoad($this->one, 'EG', 'EG');
        $this->opensRoad($this->two, 'EG', 'EG');
        $this->rulesAreOn();
        Http::preventStrayRequests();
    }

    public function test_switched_off_no_question_goes_to_the_rules(): void
    {
        $this->rules([$this->gives('All', [$this->one])]);
        $this->rulesAreOn(false);
        getWebConfig(name: OwnersRules::SWITCH);
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips()->outcome);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_new_companies_are_given_to_nobody(): void
    {
        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips()->outcome);
        $this->rules([]);
        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips()->outcome);
    }

    public function test_two_warehouses_and_two_sellers_in_one_governorate_with_two_equal_companies(): void
    {
        $this->rules([
            $this->gives('Seller 7 from warehouse 1', [$this->one], ['seller' => ['in' => [7]], 'warehouse' => ['in' => [1]], 'governorate' => ['in' => [1]]]),
            $this->gives('Seller 8 in the governorate', [$this->one, $this->two], ['seller' => ['in' => [8]], 'governorate' => ['in' => [1]]]),
        ]);

        $this->assertTrue($this->whoShips(['seller' => ['seller_id' => 7]])->chosen->account->is($this->one));
        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips(['seller' => ['seller_id' => 7], 'warehouse_id' => 2])->outcome);
        foreach ([1, 2] as $warehouse) {
            $equal = $this->whoShips(['seller' => ['seller_id' => 8], 'warehouse_id' => $warehouse]);
            $this->assertSame(WhoShipsOutcome::Undecided, $equal->outcome);
            $this->assertNull($equal->chosen);
            $this->assertCount(2, $equal->candidates);
            $this->assertSame(['several_companies_are_equal_and_nothing_tells_them_apart'], $this->reasonKeys($equal));
            $this->assertNotNull($equal->reasons[0]->repairKey);
        }
    }

    public function test_the_places_of_the_owner_decide_and_the_second_is_taken_only_where_the_first_may_not(): void
    {
        $this->rules([$this->gives('Both', [['account' => $this->two->key(), 'place' => 1], ['account' => $this->one->key(), 'place' => 2]])]);
        $this->assertTrue($this->whoShips()->chosen->account->is($this->two));

        $this->may->chooseRoad($this->two, 'EG', 'EG', isOpen: false);
        $answer = $this->whoShips();
        $this->assertTrue($answer->chosen->account->is($this->one));
        $this->assertSame('the_owner_closed_this_road', $answer->leftOut[0]->reasons[0]->key);
    }

    public function test_rules_of_one_priority_that_name_different_companies_are_a_conflict(): void
    {
        $this->rules([
            $this->gives('One', [$this->one], more: ['priority' => 5]),
            $this->gives('Two', [$this->two], ['city' => ['in' => [11]]], ['priority' => 5]),
        ]);
        $this->assertSame(['rules_of_one_priority_name_different_companies'], $this->reasonKeys($this->whoShips()));
        $this->assertTrue($this->whoShips(['to' => ['city_id' => 12]])->chosen->account->is($this->one));

        $this->rules([$this->gives('One', [$this->one], more: ['priority' => 5]), $this->gives('Two', [$this->two], ['city' => ['in' => [11]]], ['priority' => 4])]);
        $this->assertTrue($this->whoShips()->chosen->account->is($this->two));
    }

    public function test_a_ban_stands_above_every_priority(): void
    {
        $this->rules([
            $this->gives('First of all', [$this->one], more: ['priority' => 0]),
            $this->gives('Later', [$this->two], more: ['priority' => 50]),
            $this->bans('No perfume with Bosta', ['bosta'], ['goods_kind' => ['in' => ['perfume']]]),
        ]);

        $this->assertTrue($this->whoShips(['lines' => [['goods_kinds' => ['cream']]]])->chosen->account->is($this->one));
        $banned = $this->whoShips(['lines' => [['goods_kinds' => ['perfume']]]]);
        $this->assertTrue($banned->chosen->account->is($this->two));
        $this->assertSame(['your_ban_speaks_of_this_parcel'], $this->reasonKeys($banned));
    }

    public function test_one_line_is_enough_for_a_ban_and_what_is_not_known_is_held(): void
    {
        $this->rules([$this->gives('All', [$this->one]), $this->bans('No perfume', [], ['goods_kind' => ['in' => ['perfume']]])]);

        $mixed = $this->whoShips(['lines' => [['goods_kinds' => ['cream']], ['product_id' => 6, 'quantity' => 1, 'goods_kinds' => ['perfume']]]]);
        $this->assertSame(WhoShipsOutcome::NobodyMay, $mixed->outcome);
        $unknown = $this->whoShips();
        $this->assertSame(WhoShipsOutcome::NobodyMay, $unknown->outcome);
        $this->assertContains('your_ban_may_speak_of_this_parcel_and_something_is_not_known', $this->reasonKeys($unknown));
    }

    public function test_a_rule_gives_a_parcel_only_where_every_line_agrees(): void
    {
        $this->rules([$this->gives('Brand 3', [$this->one], ['brand' => ['in' => [3]]])]);

        $this->assertTrue($this->whoShips(['lines' => [['brand_id' => 3]]])->isChosen());
        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips(['lines' => [['brand_id' => 3], ['product_id' => 6, 'brand_id' => 4]]])->outcome);
        $this->assertSame(['a_rule_may_speak_of_this_parcel_and_something_is_not_known'], $this->reasonKeys($this->whoShips()));
    }

    public function test_choices_exceptions_figures_and_the_clock(): void
    {
        $this->rules([$this->gives('Narrow', [$this->one], [
            'to_country' => ['in' => ['EG', 'SA']], 'city' => ['not_in' => [13]], 'postcode' => ['in' => ['11*']], 'weight' => ['max' => 1000],
            'value' => ['min' => 100, 'max' => 300, 'currency' => 'EGP'], 'weekday' => ['in' => [7]], 'time_of_day' => ['max' => 14 * 60],
        ])]);
        $is = ['to' => ['postcode' => '11511'], 'at' => '2027-01-03 13:59', 'clock' => 'Africa/Cairo'];

        $this->assertTrue($this->whoShips($is)->isChosen());
        foreach ([['to' => ['city_id' => 13]], ['to' => ['postcode' => '21500']], ['lines' => [['quantity' => 3]]], ['lines' => [['value' => '301']]], ['at' => '2027-01-03 14:01'], ['at' => '2027-01-04 10:00']] as $not) {
            $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips(array_replace_recursive($is, $not))->outcome, json_encode($not));
        }
        $this->assertSame(WhoShipsOutcome::Undecided, $this->whoShips(array_replace_recursive($is, ['currency' => 'SAR']))->outcome);
    }

    public function test_cheapest_only_where_the_owner_chose_it_and_every_price_is_known(): void
    {
        $companies = [['account' => $this->one->key(), 'place' => 1], ['account' => $this->two->key(), 'place' => 2]];
        $this->bosta->prices[$this->one->key()] = new KeptPrice(amount: '2.350', currency: 'OMR', days: 1);
        $this->mylerz->prices[$this->two->key()] = new KeptPrice(amount: '2.345', currency: 'OMR', days: 3);

        $this->rules([$this->gives('Own places', $companies)]);
        $this->assertTrue($this->whoShips()->chosen->account->is($this->one));
        $this->rules([$this->gives('Cheapest', $companies, more: ['ranks' => 'cheapest'])]);
        $this->assertTrue($this->whoShips()->chosen->account->is($this->two));
        $this->rules([$this->gives('Fastest', $companies, more: ['ranks' => 'fastest'])]);
        $this->assertTrue($this->whoShips()->chosen->account->is($this->one));

        $this->rules([$this->gives('Cheapest', $companies, more: ['ranks' => 'cheapest'])]);
        $this->mylerz->prices[$this->two->key()] = new KeptPrice(amount: '1', currency: 'EGP');
        $this->assertSame(['the_prices_are_in_different_currencies'], $this->reasonKeys($this->whoShips()));
        $this->mylerz->prices[$this->two->key()] = new KeptPrice(amount: '1', currency: 'OMR', until: now()->subMinute());
        $this->assertSame(['the_price_of_a_company_is_not_known'], $this->reasonKeys($this->whoShips()));
        $this->may->chooseRoad($this->two, 'EG', 'EG', isOpen: false);
        $this->assertTrue($this->whoShips()->chosen->account->is($this->one));
    }

    /** The first example of the owner: one prepares and another carries, where the store's documents allow it. */
    public function test_goods_prepared_by_one_and_carried_by_another(): void
    {
        $store = $this->store(takesAnothersWaybill: true);
        $this->rules([$this->gives('Apart', [['account' => $this->one->key(), 'prepared_by' => $store->key(), 'prepared_by_service' => 'store']], ['held_by' => ['in' => ['flextock']]])]);

        $chosen = $this->whoShips(['held_by' => $store->key()])->chosen;
        $this->assertTrue($chosen->account->is($this->one));
        $this->assertTrue($chosen->preparedBy->is($store));
        $this->assertFalse($chosen->bookedWithPreparing);
    }

    public function test_goods_do_not_leave_a_store_with_another_company_where_no_document_says_so(): void
    {
        $store = $this->store(takesAnothersWaybill: null);
        $this->rules([$this->gives('Apart', [['account' => $this->one->key(), 'prepared_by' => $store->key(), 'prepared_by_service' => 'store']])]);

        $this->assertContains('nothing_says_that_goods_leave_this_store_with_another_company', $this->reasonKeys($this->whoShips(['held_by' => $store->key()])));
    }

    /** The second example: one company prepares and delivers, and is booked once. */
    public function test_one_company_prepares_and_delivers_with_one_booking(): void
    {
        $store = $this->store(takesAnothersWaybill: null);
        $this->rules([$this->gives('Together', [['account' => $store->key(), 'service' => 'store']], ['held_by' => ['in' => [$store->key()]]])]);

        $chosen = $this->whoShips(['held_by' => $store->key()])->chosen;
        $this->assertTrue($chosen->bookedWithPreparing);
        $this->assertNull($chosen->preparedBy);
    }

    /** The third example: a company for what comes back and for nothing else. */
    public function test_a_company_for_returns_only(): void
    {
        $this->may->giveRole($this->two, CarrierRole::Returning, isGiven: true);
        $this->may->setMode($this->two, CarrierOperation::BookReturn, OperationMode::AfterApproval);
        $this->rules([$this->gives('Returns', [$this->two], more: ['jobs' => ['bring_back']])]);

        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips()->outcome);
        $back = $this->whoShips(['job' => 'bring_back'])->chosen;
        $this->assertSame(CarrierRole::Returning, $back->role);
        $this->assertSame(HowItIsBooked::AfterApproval, $back->booking);
    }

    /** The fourth example: one seller's orders inside one governorate. */
    public function test_a_company_for_one_seller_inside_one_governorate(): void
    {
        $this->rules([$this->gives('Seller 7 in 1', [$this->one], ['seller' => ['in' => [7]], 'governorate' => ['in' => [1]]])]);

        $this->assertTrue($this->whoShips(['seller' => ['seller_id' => 7]])->isChosen());
        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips(['seller' => ['seller_id' => 7], 'to' => ['governorate_id' => 2]])->outcome);
        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips()->outcome);
    }

    public function test_a_person_chooses_within_the_contract_and_the_bans(): void
    {
        $this->rules([$this->gives('All', [$this->one])]);
        $ask = fn (AccountOfACompany $account, array $said = [], ?int $role = null): ParcelAsked => new ParcelAsked(...['choice' => new ManualChoice($account, by: 1, roleOfWhoChose: $role)] + get_object_vars($this->parcel($said)));
        $decide = fn (ParcelAsked $parcel) => app(DecidesWhoShips::class)->decide($parcel);

        $this->assertTrue($decide($ask($this->two))->chosen->account->is($this->two));
        $this->assertContains('this_road_is_not_proved_on_this_account', $this->reasonKeys($decide($ask($this->two, ['to' => ['country' => 'SA']]))));
        $this->rules([$this->gives('All', [$this->one]), $this->bans('Not the second', ['mylerz'], more: ['excepted_by' => [4]])]);
        $this->assertSame(WhoShipsOutcome::NobodyMay, $decide($ask($this->two, role: 3))->outcome);
        $this->assertTrue($decide($ask($this->two, role: 4))->isChosen());
    }

    public function test_goods_of_a_supplier_are_sent_by_the_supplier_only(): void
    {
        $this->enableProvider(ProviderCode::M5azn);
        $supplier = new AccountOfACompany(provider: 'm5azn', id: IntegrationSetting::query()->value('id'));
        $this->rules([$this->gives('Everything', [$this->one])]);
        $goods = ['held_by' => $supplier->key(), 'supplied_by_holder' => true, 'seller' => ['market' => 'SA'], 'from' => 'SA', 'to' => ['country' => 'SA']];

        $this->assertSame(WhoShipsOutcome::AsBefore, $this->whoShips($goods)->outcome);
        $this->assertSame(WhoShipsOutcome::NobodyMay, $this->whoShips(['choice' => $this->one->key()] + $goods)->outcome);
        $this->may->chooseRoad($supplier, 'SA', 'SA', isOpen: false);
        $this->assertContains('the_owner_closed_this_road', $this->reasonKeys($this->whoShips($goods)));
    }

    public function test_cash_is_asked_for_by_itself(): void
    {
        $this->rules([$this->gives('All', [$this->one])]);
        $cash = ['payment' => ['how' => 'at_the_door', 'cash' => '120', 'cash_currency' => 'EGP']];
        $this->assertSame(['nobody_you_named_may_carry_this_parcel', 'this_account_collects_no_cash_on_this_road', 'the_owner_did_not_give_this_account_this_role'], $this->reasonKeys($this->whoShips($cash)));

        $this->opensRoad($this->one, 'EG', 'EG', cash: true);
        $this->may->giveRole($this->one, CarrierRole::CashAtTheDoor, isGiven: true);
        $this->assertTrue($this->whoShips($cash)->isChosen());
    }

    public function test_a_booked_parcel_is_never_given_to_another(): void
    {
        $this->rules([$this->gives('All', [$this->one])]);
        foreach ([WhereABookingStands::Booked, WhereABookingStands::Unknown] as $stands) {
            $parcel = new ParcelAsked(...['booking' => $stands] + get_object_vars($this->parcel()));
            $this->assertSame(WhoShipsOutcome::AlreadyBooked, app(DecidesWhoShips::class)->decide($parcel)->outcome);
        }
    }

    public function test_a_stopped_account_and_one_out_of_its_contract_are_left_out_with_their_reasons(): void
    {
        $this->rules([$this->gives('All', [$this->one])]);
        CarrierAccountBook::of('bosta')->save(id: $this->one->id, enabled: false);

        $answer = $this->whoShips();
        $this->assertSame(WhoShipsOutcome::NobodyMay, $answer->outcome);
        $this->assertContains('this_account_is_switched_off', $this->reasonKeys($answer));
        foreach ($answer->everyReason() as $reason) {
            $this->assertStringNotContainsString(':', $reason->text());
        }
    }

    public function test_every_saving_is_a_version_and_an_older_one_comes_back_as_a_new_one(): void
    {
        $book = app(OwnersRules::class);
        $first = $this->rules([$this->gives('First', [$this->one])], by: 3);
        $this->rules([$this->gives('Second', [$this->two])], by: 4);
        $this->assertSame(2, $book->current()->rules[0]->id);

        $back = $book->goBack(to: 1, basedOn: 2, by: 5);
        $this->assertSame(3, $back->number);
        $this->assertSame($first->rules[0]->id, $back->rules[0]->id);
        $this->assertSame([[3, 1, 5], [2, null, 4], [1, null, 3]], $book->history()->map(static fn (WhoShipsVersion $row): array => [$row->number, $row->made_from, $row->saved_by])->all());
        $this->assertSame(4, $this->rules([$this->gives('Third', [$this->one])])->number);
        $this->assertSame(3, $book->current()->rules[0]->id);

        try {
            $book->save(rules: [], basedOn: 2, by: 1);
            $this->fail('Somebody saved in the meantime.');
        } catch (NotAllowed $refusal) {
            $this->assertSame('somebody_saved_the_rules_in_the_meantime', $refusal->reasons[0]->key);
        }
        $this->expectException(LogicException::class);
        WhoShipsVersion::query()->firstOrFail()->forceFill(['note' => 'x'])->save();
    }

    public function test_a_rule_that_is_not_whole_is_not_saved(): void
    {
        $one = ['account' => $this->one->key()];
        foreach ([
            $this->gives('', [$one]), $this->gives('None', []), $this->gives('Twice', [$one, $one]), $this->gives('Gone', [['account' => 'bosta:1999999']]),
            $this->gives('Empty', [$one], ['seller' => ['in' => []]]), $this->gives('Odd', [$one], ['weather' => ['in' => ['rain']]]), $this->gives('Sum', [$one], ['value' => ['min' => 5]]),
            $this->gives('Service', [$one + ['service' => 'none']]),
        ] as $rule) {
            try {
                $this->rules([$rule]);
                $this->fail('Saved: ' . $rule['title']);
            } catch (NotAllowed $refusal) {
                $this->assertNotSame('', $refusal->getMessage());
            }
        }
        $this->assertSame(0, WhoShipsVersion::query()->count());
    }

    public function test_the_effect_is_shown_on_made_up_parcels_before_anything_is_saved(): void
    {
        $this->rules([$this->gives('All of Egypt', [$this->one], ['to_country' => ['in' => ['EG']], 'from_country' => ['in' => ['EG']]])]);
        $draft = [$this->gives('All of Egypt', [$this->two], ['to_country' => ['in' => ['EG']], 'from_country' => ['in' => ['EG']]])];

        $effects = app(TryingTheRules::class)->effectOf($draft);
        $changed = array_values(array_filter($effects, static fn ($effect): bool => $effect->isAnother()));
        $this->assertCount(1, $changed);
        $this->assertTrue($changed[0]->before->chosen->account->is($this->one));
        $this->assertTrue($changed[0]->after->chosen->account->is($this->two));
        $this->assertSame(1, app(OwnersRules::class)->current()->number);
        $this->assertSame(0, DB::table('who_ships_decisions')->count());
    }

    public function test_an_order_is_tried_with_its_money_and_nobody_is_called(): void
    {
        $this->opensRoad($this->one, 'EG', 'EG', cash: true);
        $this->may->giveRole($this->one, CarrierRole::CashAtTheDoor, isGiven: true);
        $this->bosta->prices[$this->one->key()] = new KeptPrice(amount: '45.505', currency: 'EGP');
        $this->rules([$this->gives('All', [['account' => $this->one->key()], ['account' => $this->two->key(), 'place' => 2]])]);
        $this->rulesAreOn(false);

        $tried = app(TryingTheRules::class)->tryOrder($this->parcel(['payment' => ['how' => 'at_the_door', 'cash' => '120.25', 'cash_currency' => 'EGP'], 'customer_pays' => '50']));
        $this->assertSame(['50', '45.505', '74.745'], [$tried->customerPays, $tried->carrierCost->amount, $tried->netCash]);
        $this->assertSame([], $tried->open);
        $this->assertCount(1, $tried->answer->leftOut);

        $unknown = app(TryingTheRules::class)->tryOrder($this->parcel(['choice' => $this->two->key()]));
        $this->assertNull($unknown->carrierCost);
        $this->assertCount(2, $unknown->open);
        Http::assertNothingSent();
    }

    public function test_a_rule_reads_as_a_sentence(): void
    {
        $version = $this->rules([
            $this->gives('Night', [['account' => $this->one->key(), 'most_a_day' => 20]], ['seller' => ['in' => [7], 'not_in' => [8]], 'weight' => ['max' => 1000], 'time_of_day' => ['min' => 600, 'max' => 840], 'held_by' => ['in' => ['shop']]]),
            $this->bans('Ban', ['bosta'], ['payment' => ['in' => ['at_the_door']]]),
        ]);
        foreach ($version->rules as $rule) {
            $text = implode(' ', app(RuleInWords::class)->of($rule));
            $this->assertDoesNotMatchRegularExpression('/ :[a-z]|[a-z]+_[a-z]+/', $text);
        }
        $this->assertStringContainsString('14:00', implode(' ', app(RuleInWords::class)->of($version->rules[0])));
    }

    #[TestWith(['en', 'Friday', 'Egypt'])]
    #[TestWith(['sa', 'الجمعة', 'مصر'])]
    public function test_a_day_and_a_country_are_written_by_their_names_in_every_language(string $language, string $day, string $country): void
    {
        app()->setLocale($language);
        session(['local' => $language]);
        Carbon::setLocale($language === 'sa' ? 'ar' : $language);
        $version = $this->rules([$this->gives('Friday', [['account' => $this->one->key()]], ['weekday' => ['in' => ['5']], 'to_country' => ['in' => ['EG']], 'market' => ['in' => ['EG']]])]);

        $text = implode(' ', app(RuleInWords::class)->of($version->rules[0]));

        $this->assertStringContainsString($day, $text);
        $this->assertStringContainsString($country, $text);
        $this->assertDoesNotMatchRegularExpression('/\bEG\b|[·—]/u', $text);
        $this->assertStringContainsString($language === 'sa' ? '، ' : ', ', $text);
    }

    public function test_as_many_companies_ask_the_database_as_often_as_one(): void
    {
        $count = function (array $companies): int {
            $this->rules([$this->gives('All', $companies)]);
            DB::flushQueryLog();
            $this->whoShips();

            return count(DB::getQueryLog());
        };
        getWebConfig(name: OwnersRules::SWITCH);
        DB::enableQueryLog();
        $both = [['account' => $this->one->key()], ['account' => $this->two->key(), 'place' => 2]];
        $count($both); // whether a table is there is asked once and kept for hours, so it belongs to no number of companies
        $one = $count([['account' => $this->one->key()]]);
        $two = $count($both);

        $this->assertSame($one, $two);
        $this->assertLessThanOrEqual(8, $one);
    }

    private function store(?bool $takesAnothersWaybill): AccountOfACompany
    {
        SimulatedConnector::as('flextock', services: [new CarrierService(code: 'store', labelKey: 'store', preparesAndDelivers: true, takesAWaybillOfAnother: $takesAnothersWaybill)]);
        $store = $this->carrierAccount('flextock', 'Store ' . json_encode($takesAnothersWaybill));
        $this->opensRoad($store, 'EG', 'EG', service: 'store');
        $this->may->giveRole($store, CarrierRole::Packing, isGiven: true, service: 'store');
        $this->may->setMode($store, CarrierOperation::OrderPreparing, OperationMode::ByItself, 'store');

        return $store;
    }
}
