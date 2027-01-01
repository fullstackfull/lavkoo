<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\ParcelJob;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsDecision;
use App\Models\WhoShipsReturn;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Returns\WhoBringsItBack;
use App\Services\Fulfillment\FulfillmentRouter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\Fulfillment\SimulatedConnector;

/** Returns and exchanges follow rules of their own, and without one they go back with whoever brought the goods, or wait and say why. */
class WhoBringsGoodsBackTest extends FulfillmentTestCase
{
    use AsksWhoShips;
    use OpensCarrierAccounts;

    private AccountOfACompany $one;

    private AccountOfACompany $two;

    private ProviderFulfillment $shipment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carrierAccountTables();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        config(['address_coverage.carriers.bosta.needs' => 'country', 'address_coverage.carriers.mylerz.needs' => 'country']);
        SimulatedConnector::as('bosta', country: 'SA');
        SimulatedConnector::as('mylerz', country: 'SA');
        $this->one = $this->carrierAccount('bosta', 'First', branch: 'SA');
        $this->two = $this->carrierAccount('mylerz', 'Second', branch: 'SA');
        $this->opensRoad($this->one, 'SA', 'SA');
        $this->opensRoad($this->two, 'SA', 'SA');
        $this->enableProvider(ProviderCode::TorodPoint);
        $this->shipment = $this->shipmentOfTorod();
        $this->rulesAreOn();
        Http::preventStrayRequests();
    }

    public function test_switched_off_nothing_is_asked_or_kept(): void
    {
        $this->rulesAreOn(false);
        getWebConfig(name: 'who_ships_status');
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertNull($this->back());
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_without_a_rule_an_old_company_takes_back_what_it_brought_as_before(): void
    {
        $way = $this->back();

        $this->assertSame(WhoShipsOutcome::AsBefore, $way->answer->outcome);
        $this->assertTrue($way->isByWhoBroughtIt);
        $this->assertTrue($way->mayBeAsked());
    }

    public function test_without_a_rule_a_new_company_takes_back_what_it_brought_where_it_has_the_role_and_waits_where_not(): void
    {
        $brought = ['job' => 'bring_back', 'brought_by' => $this->one->key(), 'from' => 'SA', 'to' => ['country' => 'SA'], 'seller' => ['market' => 'SA'], 'currency' => 'SAR'];

        $refused = $this->whoShips($brought);
        $this->assertSame(WhoShipsOutcome::NobodyMay, $refused->outcome);
        $this->assertContains('the_owner_did_not_give_this_account_this_role', $this->reasonKeys($refused));

        $this->takesBack($this->one);
        $this->assertTrue($this->whoShips($brought)->chosen->account->is($this->one));
        $this->assertSame(['it_is_not_known_who_brought_this_parcel'], $this->reasonKeys($this->whoShips(['brought_by' => ''] + $brought)));
    }

    public function test_a_rule_for_returns_names_another_company_and_says_nothing_of_deliveries_or_exchanges(): void
    {
        $this->takesBack($this->two);
        $this->rules([$this->gives('Returns', [$this->two], more: ['jobs' => ['bring_back']])]);

        $way = $this->back();
        $this->assertTrue($way->account->is($this->two));
        $this->assertFalse($way->isByWhoBroughtIt);
        $this->assertTrue($way->mayBeAsked());
        $this->assertSame(CarrierRole::Returning, $way->answer->chosen->role);

        $this->assertSame(WhoShipsOutcome::AsBefore, $this->back(job: ParcelJob::Exchange, reference: 'x')->answer->outcome);
        $this->assertSame(0, WhoShipsDecision::query()->count(), 'a return is no parcel of the order that goes out');
    }

    public function test_a_ban_on_who_brought_it_makes_the_return_wait_with_the_reason(): void
    {
        $this->rules([$this->bans('Not back', ['torod_point'], more: ['jobs' => ['bring_back']])]);

        $way = $this->back();

        $this->assertFalse($way->mayBeAsked());
        $this->assertContains('your_ban_speaks_of_this_parcel', array_column(array_map(static fn ($reason): array => $reason->toArray(), $way->waitsFor), 'key'));
    }

    public function test_a_company_that_waits_for_approval_is_asked_by_a_person_only(): void
    {
        $this->takesBack($this->two, OperationMode::AfterApproval);
        $this->rules([$this->gives('Returns', [$this->two], more: ['jobs' => ['bring_back']])]);

        $this->assertFalse($this->back()->mayBeAsked());
        $this->assertTrue(app(WhoBringsItBack::class)->ask($this->shipment, ParcelJob::BringBack, 'form-1', isByAPerson: true)->mayBeAsked());
    }

    public function test_only_the_chosen_units_are_judged(): void
    {
        $this->takesBack($this->two);
        $this->rules([$this->gives('One piece', [$this->two], ['quantity' => ['max' => 1]], ['jobs' => ['bring_back']])]);
        $line = (int) DB::table('order_details')->where('order_id', 100)->value('id');

        $this->assertTrue($this->back()->isByWhoBroughtIt);
        $this->assertFalse($this->back(reference: 'part', units: [$line => 1])->isByWhoBroughtIt);
    }

    public function test_once_the_company_was_asked_later_rules_and_choices_change_nothing(): void
    {
        $this->takesBack($this->one);
        $this->takesBack($this->two);
        $this->rules([$this->gives('Returns', [$this->one], more: ['jobs' => ['bring_back']])]);
        app(WhoBringsItBack::class)->noteAsked($this->back());

        $this->rules([$this->gives('Returns', [$this->two], more: ['jobs' => ['bring_back']])]);

        $this->assertTrue($this->back()->account->is($this->one));
        $this->assertSame(1, DB::table('who_ships_returns')->count());
        $this->expectException(NotAllowed::class);
        app(WhoBringsItBack::class)->choose($this->shipment, ParcelJob::BringBack, 'form-1', new ManualChoice($this->two, by: 1));
    }

    public function test_a_person_chooses_within_the_contract(): void
    {
        $choice = new ManualChoice($this->two, by: 1);
        try {
            app(WhoBringsItBack::class)->choose($this->shipment, ParcelJob::BringBack, 'form-1', $choice);
            $this->fail('the account has no role for returns');
        } catch (NotAllowed) {
            $this->assertSame(0, WhoShipsReturn::query()->count());
        }

        $this->takesBack($this->two);
        app(WhoBringsItBack::class)->choose($this->shipment, ParcelJob::BringBack, 'form-1', $choice);

        $this->assertTrue($this->back()->account->is($this->two), 'the choice is kept when it is asked again');
    }

    private function back(ParcelJob $job = ParcelJob::BringBack, string $reference = 'form-1', array $units = [])
    {
        return app(WhoBringsItBack::class)->ask($this->shipment, $job, $reference, $units);
    }

    private function takesBack(AccountOfACompany $account, OperationMode $mode = OperationMode::ByItself): void
    {
        $may = app(WhatAnAccountMayDo::class);
        $may->giveRole($account, CarrierRole::Returning, isGiven: true);
        $may->setMode($account, CarrierOperation::BookReturn, $mode);
    }

    private function shipmentOfTorod(): ProviderFulfillment
    {
        $this->makeOrder(100);
        $this->addLine(100, 7, 2, 35, ProviderCode::TorodPoint);
        $this->makeProduct(7, ProviderCode::TorodPoint);
        app(FulfillmentRouter::class)->route(100);
        $shipment = $this->fulfillmentFor(100, ProviderCode::TorodPoint);
        $shipment->forceFill(['status' => FulfillmentStatus::Delivered])->save();

        return $shipment;
    }
}
