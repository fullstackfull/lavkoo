<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Admin;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooStop;
use App\Models\Odoo\OdooWriteRow;
use App\Services\Odoo\Contracts\AsksAgain;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\WaitsForAChoice;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\Outbox;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** An event is kept with the change itself, told once and in its order, and not lost to a stop, a cut or a failure. */
class TellingOdooTest extends OdooEngineTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->tellBy(fn (OdooScope $scope, ShopEvent $event): iterable => [$this->partnerWrite($event->of->id, version: $event->of->version)]);
    }

    private function event(string $id = '7', string $orderedBy = '', string $version = '', string $country = 'SA', string $channel = '', array $facts = []): ShopEvent
    {
        return new ShopEvent(domain: OdooDomain::Partners, name: 'customer.changed', of: new LocalRef('customer', $id, version: $version), orderedBy: $orderedBy, storefrontCountry: $country, channel: $channel, facts: $facts);
    }

    private function open(): OdooScope
    {
        $scope = $this->scope();
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo);

        return $scope;
    }

    private function record(ShopEvent ...$events): void
    {
        array_map(app(ShopOutbox::class)->record(...), $events);
    }

    public function test_a_shop_that_never_opened_it_keeps_no_row_and_calls_nobody(): void
    {
        $scope = $this->open();
        $calls = count($this->odoo->calls);
        $closed = [
            'the switch of the host' => fn () => config(['odoo.enabled' => false]),
            'the switch of the engine' => fn () => app(Installation::class)->rowOrNew()->update(['is_on' => false]),
            'the scope' => fn () => OdooScopeRow::query()->update(['is_open' => false]),
            'the domain' => fn () => $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::Off),
            'the direction' => fn () => $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::FromOdoo),
            'the first day' => fn () => $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo, ['starts_on' => null]),
            'a first day to come' => fn () => $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo, ['starts_on' => now()->addDay()->toDateString()]),
        ];
        foreach ($closed as $which => $close) {
            $close();
            $this->record($this->event());
            $this->assertSame(0, OdooEvent::query()->count(), $which);
            $this->assertSame([], app(TellingRun::class)->run(), $which);
            config(['odoo.enabled' => true]);
            app(Installation::class)->rowOrNew()->update(['is_on' => true]);
            OdooScopeRow::query()->update(['is_open' => true]);
        }
        $this->assertCount($calls, $this->odoo->calls);
    }

    public function test_with_the_host_off_a_sale_pays_no_query(): void
    {
        config(['odoo.enabled' => false]);
        Installation::forget();
        DB::enableQueryLog();
        $this->record($this->event());
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_an_event_belongs_to_the_transaction_and_is_told_once(): void
    {
        $this->open();
        try {
            DB::transaction(function (): void {
                $this->record($this->event());
                throw new RuntimeException('the sale failed');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame(0, OdooEvent::query()->count());

        foreach (range(1, 10) as $time) {
            $this->record($this->event());
            app(TellingRun::class)->run();
        }
        $this->assertSame(OdooEvent::TOLD, OdooEvent::query()->sole()->state);
        $this->assertSame(1, $this->odoo->countCalls('create'));
        $this->assertSame(OdooEvent::query()->sole()->id, OdooWriteRow::query()->sole()->event_id);
    }

    public function test_the_narrowest_scope_takes_it_and_two_alike_ask_a_person(): void
    {
        $account = $this->odooEngineConnection();
        foreach ([['SA', 'amazon'], ['SA', ''], ['AE', '']] as [$country, $channel]) {
            $this->setOdooPolicy($scopes[$country . $channel] = $this->openOdooScope($account, country: $country, channel: $channel), OdooDomain::Partners, SyncDirection::ToOdoo);
        }
        $this->record($this->event('1', channel: 'amazon'), $this->event('2'), $this->event('3', country: 'AE'), $this->event('4', country: 'KW'));
        $this->assertSame([$scopes['SAamazon']->id, $scopes['SA']->id, $scopes['AE']->id], OdooEvent::query()->orderBy('id')->pluck('scope_id')->all());

        $this->setOdooPolicy($this->openOdooScope($account, companyId: 2, country: 'SA'), OdooDomain::Partners, SyncDirection::ToOdoo);
        $this->record($this->event('5'));
        $unsettled = OdooEvent::query()->latest('id')->first();
        $this->assertSame([null, OdooEvent::NEEDS_PERSON, 'more_than_one_scope'], [$unsettled->scope_id, $unsettled->state, $unsettled->reason]);
    }

    public function test_a_stop_loses_nothing(): void
    {
        $this->open();
        $stop = OdooStop::query()->create(['level' => 'everything', 'of' => '']);
        $this->record($this->event());
        $this->assertSame([OdooEvent::HELD => 1], app(TellingRun::class)->run());
        $this->assertSame([], app(TellingRun::class)->run());
        $stop->delete();
        $this->travel(11)->minutes();
        $this->assertSame([OdooEvent::TOLD => 1], app(TellingRun::class)->run());
        $this->assertSame(0, OdooEvent::query()->sole()->attempts);
    }

    public function test_a_stop_on_a_country_holds_what_a_stream_of_every_market_tells_of_it(): void
    {
        $this->open();
        $stop = OdooStop::query()->create(['level' => 'country', 'of' => 'SA']);
        $this->record($this->event('1'), $this->event('2', country: 'AE'));
        $this->assertSame([OdooEvent::HELD => 1, OdooEvent::TOLD => 1], app(TellingRun::class)->run());
        $this->assertSame('stopped_country', OdooEvent::query()->where('local_id', '1')->value('reason'));
        $this->assertSame(['Customer 2'], array_column($this->odoo->records['res.partner'], 'name'));

        // Stopped between two steps of one event, the second is not sent.
        $stop->delete();
        $this->travel(11)->minutes();
        $this->tellBy(function (): iterable {
            yield $this->partnerWrite('3');
            OdooStop::query()->create(['level' => 'country', 'of' => 'SA']);
            yield $this->partnerWrite('4');
        });
        $this->assertSame([OdooEvent::HELD => 1], app(TellingRun::class)->run());
        $this->assertSame(['Customer 2', 'Customer 3'], array_values(array_column($this->odoo->records['res.partner'], 'name')));
    }

    public function test_later_events_of_one_order_wait_for_the_earlier_and_others_do_not(): void
    {
        $this->open();
        $this->odoo->nextWrites = ['refused'];
        $this->record($this->event('1', orderedBy: 'order:1'), $this->event('2', orderedBy: 'order:1'), $this->event('3', orderedBy: 'order:3'));

        $this->assertSame([OdooEvent::WAITING => 1, OdooEvent::TOLD => 1], app(TellingRun::class)->run());
        $this->assertSame(['waiting', 'waiting', 'told'], OdooEvent::query()->orderBy('id')->pluck('state')->all());
        $this->travel(5)->minutes();
        $this->assertSame([OdooEvent::TOLD => 2], app(TellingRun::class)->run());
        $this->assertSame(['Customer 3', 'Customer 1', 'Customer 2'], array_column($this->odoo->records['res.partner'], 'name'));
    }

    public function test_the_steps_after_a_lost_answer_are_not_tried_and_a_done_one_is_not_repeated(): void
    {
        $this->open();
        $this->tellBy(fn (): iterable => [$this->partnerWrite('1'), $this->partnerWrite('2'), $this->partnerWrite('3')]);
        $this->odoo->nextWrites = ['', 'lost_before'];
        $this->record($this->event());

        $this->assertSame([OdooEvent::NEEDS_PERSON => 1], app(TellingRun::class)->run());
        $this->assertSame(['done', 'unknown'], OdooWriteRow::query()->orderBy('id')->pluck('state')->all());
        $this->travel(1)->days();
        $this->assertSame([], app(TellingRun::class)->run());
        $this->assertSame(2, $this->odoo->countCalls('create'));
    }

    public function test_a_run_that_died_is_taken_up_after_its_claim_and_makes_no_second_record(): void
    {
        $this->open();
        $this->record($this->event());
        // It died after Odoo acted and before the answer was written down.
        OdooEvent::query()->update(['claimed_by' => 'dead', 'claimed_at' => now()]);
        OdooWriteRow::query()->create(['scope_id' => 1, 'name' => 'partners.create', 'domain' => 'partners', 'model' => 'res.partner', 'method' => 'create', 'local_type' => 'customer', 'local_id' => '7', 'digest' => '', 'state' => 'sending', 'sent_at' => now()]);
        $there = $this->odoo->put('res.partner', ['name' => 'Customer 7', 'ref' => 'REF-7', 'company_id' => 1]);

        $this->assertSame([], app(TellingRun::class)->run());
        $this->travel(16)->minutes();
        $this->assertSame([OdooEvent::TOLD => 1], app(TellingRun::class)->run());
        $this->assertSame(0, $this->odoo->countCalls('create'));
        $this->assertSame($there, OdooWriteRow::query()->sole()->remote_id);
    }

    public function test_a_refusal_is_tried_a_few_times_and_then_laid_before_a_person(): void
    {
        $this->open();
        $this->odoo->nextWrites = array_fill(0, 50, 'refused');
        $this->record($this->event());
        foreach (range(1, 20) as $hour) {
            app(TellingRun::class)->run();
            $this->travel(2)->hours();
        }
        $event = OdooEvent::query()->sole();
        $this->assertSame([OdooEvent::FAILED, 8, 'odoo_refused_the_values'], [$event->state, $event->attempts, $event->reason]);
        $this->assertSame(8, $this->odoo->countCalls('create'));
    }

    public function test_a_server_that_does_not_answer_is_given_a_rest(): void
    {
        $scope = $this->open();
        $this->record(...array_map(fn (int $id): ShopEvent => $this->event((string) $id), range(1, 12)));
        $this->odoo->beforeAnswer = static fn () => throw new ConnectionException('cURL error 7: Failed to connect');
        $before = count($this->odoo->calls);
        app(TellingRun::class)->run();

        $this->assertLessThanOrEqual(5 * config('odoo.retries') + 5, count($this->odoo->calls) - $before);
        $this->assertSame(0, OdooEvent::query()->where('attempts', '>', 1)->count());
        $this->odoo->beforeAnswer = null;
        $this->travel(20)->minutes();
        app(TellingRun::class)->run();
        $this->assertSame(12, OdooEvent::query()->where('state', OdooEvent::TOLD)->count());
        $this->assertCount(12, $this->odoo->records['res.partner']);
    }

    public function test_an_act_of_an_employee_who_lost_the_right_is_not_carried_out(): void
    {
        $this->open();
        DB::table('admins')->where('id', 4)->update(['status' => 1]);
        $this->actingAs(Admin::query()->findOrFail(4), 'admin');
        $this->record($this->event('1', facts: [TellingRun::NEEDS_RIGHT => 'sales_channels']), $this->event('2', facts: [TellingRun::NEEDS_RIGHT => 'sales_channels']));
        app(TellingRun::class)->run(limit: 1);
        DB::table('admin_roles')->where('id', 4)->update(['module_access' => json_encode([])]);
        app(TellingRun::class)->run();

        $this->assertSame([OdooEvent::TOLD, OdooEvent::NEEDS_PERSON], OdooEvent::query()->orderBy('id')->pluck('state')->all());
        $this->assertSame(1, $this->odoo->countCalls('create'));
    }

    public function test_what_waits_for_a_choice_is_told_when_the_choice_is_made_and_keeps_only_its_own_domain_waiting(): void
    {
        $scope = $this->open();
        $this->setOdooPolicy($scope, OdooDomain::Invoicing, SyncDirection::ToOdoo);
        $isChosen = false;
        $this->tellBy(function (OdooScope $scope, ShopEvent $event) use (&$isChosen): iterable {
            if ($event->of->id === '1' && !$isChosen) {
                throw new WaitsForAChoice(choice: 'partners.group', reason: 'no_group_chosen');
            }
            yield $this->partnerWrite($event->of->id);
        });
        $invoices = $this->createStub(TellsOdoo::class);
        $invoices->method('domain')->willReturn(OdooDomain::Invoicing);
        $invoices->method('hears')->willReturn(['order.paid']);
        $invoices->method('steps')->willReturn([]);
        $this->app->instance('test.invoices', $invoices);
        $this->app->tag(['test.invoices'], Outbox::TELLERS);
        $this->record($this->event('1', orderedBy: 'order:1'), $this->event('2', orderedBy: 'order:1'), $this->event('3'),
            new ShopEvent(domain: OdooDomain::Invoicing, name: 'order.paid', of: new LocalRef('order', '1'), orderedBy: 'order:1', storefrontCountry: 'SA'));
        $states = static fn (): array => OdooEvent::query()->orderBy('id')->pluck('state')->all();

        $this->assertSame(['held' => 1, 'told' => 2], app(TellingRun::class)->run());
        $this->assertSame(['held', 'waiting', 'told', 'told'], $states());
        $held = OdooEvent::query()->orderBy('id')->first();
        $this->assertSame(['no_group_chosen', 'partners.group', 0], [$held->reason, $held->waits_for, $held->attempts]);
        $this->travel(23)->hours();
        $this->assertSame([], app(TellingRun::class)->run());

        $isChosen = true;
        $asks = app(AsksAgain::class);
        $elsewhere = $this->openOdooScope($this->odooEngineConnection(), companyId: 2);
        $this->assertSame([0, 0, 1], [$asks->choiceWasMade('partners.other'), $asks->choiceWasMade('partners.group', $elsewhere), $asks->choiceWasMade('partners.group', $scope)]);
        $this->assertSame(['told' => 2], app(TellingRun::class)->run());
        $this->assertSame(['told', 'told', 'told', 'told'], $states());
        $this->assertNull($held->refresh()->waits_for);
    }

    public function test_a_choice_nobody_named_is_asked_for_again_after_a_day_and_what_another_part_says_goes_on(): void
    {
        $this->open();
        $this->tellBy(fn (OdooScope $scope, ShopEvent $event): iterable => [$this->partnerWrite($event->of->id)], event: 'test.changed');
        $isChosen = false;
        $waiting = $this->createStub(TellsOdoo::class);
        $waiting->method('domain')->willReturn(OdooDomain::Partners);
        $waiting->method('hears')->willReturn(['test.changed']);
        $waiting->method('steps')->willReturnCallback(static function () use (&$isChosen): iterable {
            return $isChosen ? [] : throw new WaitsForAChoice(choice: 'partners.group', reason: 'no_group_chosen');
        });
        $teller = app('test.teller');
        $this->app->instance('test.teller', $waiting);
        $this->app->instance('test.second', $teller);
        $this->app->tag(['test.second'], Outbox::TELLERS);
        $this->record(new ShopEvent(domain: OdooDomain::Partners, name: 'test.changed', of: new LocalRef('customer', '7'), storefrontCountry: 'SA'));

        $this->assertSame(['held' => 1], app(TellingRun::class)->run());
        $this->assertSame(1, $this->odoo->countCalls('create'));
        $isChosen = true;
        $this->travel(25)->hours();
        $this->assertSame([['told' => 1], null], [app(TellingRun::class)->run(), OdooEvent::query()->sole()->reason]);
        $this->assertSame(1, $this->odoo->countCalls('create'));
    }
}
