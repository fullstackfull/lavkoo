<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\CapabilityState;
use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooConflict;
use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooHeard;
use App\Models\Odoo\OdooLink;
use App\Models\Odoo\OdooPolicy;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooStop;
use App\Models\Odoo\OdooTrailLine;
use App\Models\Odoo\OdooWriteRow;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ProposesTies;
use App\Services\Odoo\Contracts\WeighsChanges;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\Capabilities;
use App\Services\Odoo\Engine\Connections;
use App\Services\Odoo\Engine\Discovery;
use App\Services\Odoo\Engine\Gate;
use App\Services\Odoo\Engine\Health;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\Notices;
use App\Services\Odoo\Engine\PreviewRun;
use App\Services\Odoo\Engine\ScopeSettings;
use App\Services\Odoo\Engine\Stops;
use App\Services\Odoo\Engine\Ties;
use App\Services\Odoo\Engine\WaitingRoom;
use InvalidArgumentException;
use Tests\Support\Odoo\HearsAlone;

/** What a person sets, stops, ties and decides, and what the engine makes of it. */
class TheWordOfAPersonTest extends OdooEngineTestCase
{
    use HearsAlone;

    private const DECIDED = ['direction' => 'from_odoo', 'starts_on' => '2027-07-01', 'batch_size' => 50, 'every_minutes' => 10, 'decides' => 'ask', 'fields' => [], 'operations' => []];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-10 08:00:00 UTC');
        $this->app->instance('test.hearer', new class implements HearsOdoo {
            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function model(): string
            {
                return 'res.partner';
            }

            public function fields(OdooScope $scope): array
            {
                return ['name', 'email'];
            }

            public function where(OdooScope $scope): array
            {
                return [];
            }

            public function alsoChangesWith(): array
            {
                return ['res.partner.bank:partner_id'];
            }

            public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                return InboundResult::Created;
            }

            public function take(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                return app(LinkBook::class)->localOf($scope, $record->ref, 'customer') === null ? InboundResult::NeedsTying : InboundResult::Updated;
            }
        });
        $this->onlyHears('test.hearer');
        $this->app->instance('test.ties', new class implements ProposesTies {
            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function type(): string
            {
                return 'customer';
            }

            public function model(): string
            {
                return 'res.partner';
            }

            public function untied(OdooScope $scope, string $search, int $limit): array
            {
                return [];
            }

            public function mayTie(OdooScope $scope, string $localId, string $localLine): bool
            {
                return $localId !== '99';
            }
        });
        $this->app->tag(['test.ties'], Ties::TAG);
    }

    /** @return array<string, array{0: CapabilityState, 1: string|null}> */
    private function capabilities(OdooScope $scope): array
    {
        $found = [];
        foreach (app(Capabilities::class)->of($scope) as $capability) {
            $found[$capability->of] = [$capability->state, $capability->reason];
        }

        return $found;
    }

    private function hear(bool $evenIfNotDue = false): array
    {
        return app(HearingRun::class)->run(evenIfNotDue: $evenIfNotDue);
    }

    public function test_nothing_is_said_to_work_that_was_not_seen_to(): void
    {
        $scope = $this->scope();
        $this->assertSame([CapabilityState::NotLookedAt, null], $this->capabilities($scope)['res.partner']);

        $this->odoo->forbidden = ['res.partner.write'];
        $connection = app(Discovery::class)->look($scope->accountId);
        $this->assertSame([1, 2], array_column($connection->found['companies'], 'id'));
        $this->assertSame([], $connection->found['warehouses'], 'a server without stock');
        $seen = $this->capabilities($scope);
        $this->assertSame([CapabilityState::ReadingProved, null], $seen['res.partner']);
        $this->assertSame([CapabilityState::SignedIn, 'never_written'], $seen['partners.create']);
        $this->assertSame([CapabilityState::NotAvailable, 'odoo_refused_the_right'], $seen['partners.change']);

        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo);
        app(WritesToOdoo::class)->perform($scope, $this->partnerWrite());
        $this->assertSame(CapabilityState::WritingTried, $this->capabilities($scope)['partners.create'][0]);

        config(['odoo.external_writes_enabled' => false]);
        $this->assertSame([CapabilityState::WaitingForApproval, 'host_does_not_write'], $this->capabilities($scope)['partners.create']);
    }

    public function test_a_second_connection_is_kept_apart_from_the_books(): void
    {
        $books = $this->odooEngineConnection();
        $connections = app(Connections::class);
        $second = $connections->add('Shops', ['base_url' => self::ODOO_HOST . '/', 'database' => '', 'login' => null], 'a-key-of-its-own', adminId: 4);

        $this->assertSame([$books->id], app(OdooConnections::class)->all()->modelKeys());
        $this->assertSame([$books->id, $second->id], $connections->all()->modelKeys());
        $this->assertFalse((bool) $second->write_enabled);
        app(Discovery::class)->look($second->id);
        $row = app(ScopeSettings::class)->add($second->id, companyId: 2, legalEntityId: null, country: '', channel: '', adminId: 4);
        $this->assertFalse($row->is_open);
        $this->assertStoppedBecause('scope_exists', fn () => app(ScopeSettings::class)->add($second->id, 2, null, '', '', 4));
        $this->assertStoppedBecause('company_not_found_there', fn () => app(ScopeSettings::class)->add($second->id, 77, null, '', '', 4));
        $this->assertFalse($connections->remove($second, 4), 'a scope was made for it');
        $this->assertFalse($connections->remove($books, 4), 'the books are not ours to remove');

        $connections->letWrite($second, true, 4, 'tried it');
        $this->assertTrue((bool) $second->fresh()->write_enabled);
        $connections->letWrite($books, false, 4, 'not yet');
        $this->assertTrue((bool) $books->fresh()->write_enabled, 'whether the books are posted is not decided here');

        $connections->change($second, 'Shops', ['base_url' => 'https://elsewhere.example.com'], 'another-key', 4);
        $this->assertStringNotContainsString('another-key', OdooTrailLine::query()->get()->toJson());
        $this->assertSame(['connection_added', 'scope_added', 'connection_may_write', 'connection_may_not_write', 'connection_changed'], OdooTrailLine::query()->orderBy('id')->pluck('what')->all());
    }

    public function test_a_policy_is_decided_once_for_what_was_shown_and_previewed_before_it_begins(): void
    {
        $scope = $this->scope();
        $settings = app(ScopeSettings::class);
        $this->odoo->put('res.partner', ['name' => 'A', 'company_id' => 1]);
        $decide = fn (array $changes, int $version): bool => $settings->decide($scope, OdooDomain::Partners, $changes + self::DECIDED, $version, adminId: 4);

        $this->assertTrue($decide(['operations' => ['partners.confirm', 'partners.create', 'nothing']], 0));
        $this->assertSame(['partners.confirm'], OdooPolicy::query()->first()->operations, 'only what has a switch of its own');
        $this->assertFalse($decide(['batch_size' => 7], 0), 'somebody decided meanwhile');
        $this->assertSame([], $this->hear());
        $this->assertFalse(app(PreviewRun::class)->accept($scope, OdooDomain::Partners, 4), 'nobody saw a preview');

        app(PreviewRun::class)->run($scope, OdooDomain::Partners);
        $this->assertTrue($decide(['decides' => 'odoo'], 1));
        $this->assertFalse(app(PreviewRun::class)->accept($scope, OdooDomain::Partners, 4), 'the preview was of something else');
        app(PreviewRun::class)->run($scope, OdooDomain::Partners);
        $this->assertTrue(app(PreviewRun::class)->accept($scope, OdooDomain::Partners, 4));
        $this->assertSame(['needs_tying' => 1], $this->hear());

        $this->assertTrue($decide(['decides' => 'odoo', 'batch_size' => 7], 2));
        $this->assertNotNull(OdooPolicy::query()->first()->previewed_at, 'how many at once changes nothing of what is taken in');
        $lines = OdooTrailLine::query()->count();
        $this->assertTrue($decide(['decides' => 'odoo', 'batch_size' => 7], 3));
        $this->assertSame($lines, OdooTrailLine::query()->count());
    }

    public function test_a_stop_holds_at_once_and_is_lifted_with_a_trail(): void
    {
        $scope = $this->scope();
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::Both);
        $stops = app(Stops::class);
        $levels = [[Gate::EVERYTHING, 'x'], [Gate::ACCOUNT, (string) $scope->accountId], [Gate::COMPANY, Gate::companyKey($scope)], [Gate::SCOPE, (string) $scope->id], [Gate::DOMAIN, 'partners'], [Gate::DIRECTION, 'to_odoo']];
        foreach ($levels as [$level, $of]) {
            $stops->stop($level, $of, 4, 'wait');
            $stops->stop($level, $of, 5, 'wait');
            $this->assertSame('stopped_' . $level, app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->reason);
            $this->assertSame($level === Gate::DIRECTION ? null : 'stopped_' . $level, app(Health::class)->of($scope)['partners']['reason']);
            $stops->lift(OdooStop::query()->sole()->id, 4, 'go on');
        }
        $this->assertSame(2 * count($levels), OdooTrailLine::query()->count());
        $this->assertTrue(app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->isDone());
        $this->expectException(InvalidArgumentException::class);
        $stops->stop(Gate::DOMAIN, 'everything', 4, 'wait');
    }

    public function test_a_notice_of_odoo_is_only_a_hint_to_read_earlier(): void
    {
        $scope = $this->scope();
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::FromOdoo);
        $this->hear();
        $key = app(Notices::class)->open($scope->accountId, 4);
        $id = $this->odoo->put('res.partner', ['name' => 'New', 'company_id' => 1]);
        $this->assertSame([], $this->hear(), 'not due yet');

        $send = fn (string $with, array $body) => $this->postJson('/api/odoo-notices/' . $with, $body);
        $send('not-the-key', ['_model' => 'res.partner'])->assertNotFound();
        $send($key, ['_model' => 'sale.order'])->assertNoContent();
        $this->assertSame([], $this->hear());
        $send($key, ['_model' => 'res.partner.bank', '_id' => 999, 'name' => 'Whatever it says'])->assertNoContent();
        $this->assertSame(['needs_tying' => 1], $this->hear());
        $this->assertSame([$id], OdooHeard::query()->pluck('remote_id')->all());
        $this->assertSame([], $this->hear(), 'one hint is one reading');

        app(Notices::class)->close($scope->accountId, 4);
        $send($key, ['_model' => 'res.partner'])->assertNotFound();
        app(Notices::class)->open($scope->accountId, 4);
        app(Installation::class)->rowOrNew()->update(['is_on' => false]);
        $send($key, ['_model' => 'res.partner'])->assertNotFound();
    }

    public function test_a_person_ties_many_and_each_refusal_says_why(): void
    {
        $scope = $this->scope();
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::FromOdoo);
        $first = $this->odoo->put('res.partner', ['name' => 'First', 'company_id' => 1]);
        $second = $this->odoo->put('res.partner', ['name' => 'Second', 'company_id' => 1]);
        $foreign = $this->odoo->put('res.partner', ['name' => 'Foreign', 'company_id' => 2]);
        $this->hear();
        $this->assertSame(2, app(WaitingRoom::class)->counts()[WaitingRoom::HEARD]);

        $pair = static fn (string $id, int $remote): array => ['id' => $id, 'line' => '', 'remote' => $remote];
        $done = app(Ties::class)->tie($scope, app(Ties::class)->parts()['customer,res.partner'], [$pair('7', $first), $pair('8', $first), $pair('9', $foreign), $pair('99', $second), $pair('10', $second)], 4);
        $this->assertSame(['tied' => 2, 'refused' => [8 => 'already_tied', 9 => 'target_not_in_company', 99 => 'not_of_this_scope']], $done);
        $this->assertSame(['updated' => 2], array_diff_key($this->hear(), ['as_before' => 1]), 'what waited for the tie is taken now');

        $this->assertTrue(app(Ties::class)->untie(OdooLink::query()->where('local_id', '7')->value('id'), 4, 'wrong one'));
        $this->assertSame(['tied', 'tied', 'untied'], OdooTrailLine::query()->orderBy('id')->pluck('what')->all());
        $this->assertCount(3, $this->odoo->records['res.partner']);
    }

    public function test_an_approval_that_was_given_is_told_at_once_and_a_conflict_is_decided_for_the_values_that_were_shown(): void
    {
        $scope = $this->scope();
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::Both);
        $event = OdooEvent::query()->create(['scope_id' => $scope->id, 'domain' => 'partners', 'name' => 'customer.changed', 'local_type' => 'customer', 'local_id' => '7', 'state' => OdooEvent::HELD, 'due_at' => now()->addHour()]);
        $write = $this->partnerWrite(approval: 'large_amount');
        app(WritesToOdoo::class)->perform($scope, $write);
        OdooWriteRow::query()->update(['event_id' => $event->id]);
        $room = app(WaitingRoom::class);
        $this->assertTrue($room->answerApproval($room->waiting(WaitingRoom::APPROVALS)->value('id'), true, 4, null));
        $this->assertTrue($event->fresh()->due_at->lte(now()));
        $this->assertTrue(app(WritesToOdoo::class)->perform($scope, $write)->isDone());

        $remote = $this->odoo->put('res.partner', ['name' => 'There', 'company_id' => 1]);
        $this->hear();
        $weigh = fn (string $here) => app(WeighsChanges::class)->weigh($scope, OdooDomain::Partners, new LocalRef('customer', '8'), new RemoteRef('res.partner', $remote), ['name' => $here], ['name' => 'There']);
        $this->assertSame(['name'], $weigh('Here')->inConflict);
        $shown = WaitingRoom::shown(OdooConflict::query()->sole());
        $weigh('Here again');
        $id = OdooConflict::query()->sole()->id;
        $this->assertFalse($room->answerConflict($id, 'shop', $shown, 4), 'the person saw another value');
        $this->assertTrue($room->answerConflict($id, 'shop', WaitingRoom::shown(OdooConflict::query()->sole()), 4));
        $this->assertSame(['name' => 'Here again'], $weigh('Here again')->tell);
        $this->assertSame(['needs_tying' => 1], array_diff_key($this->hear(), ['as_before' => 1]), 'it is read again without waiting for its turn');
    }

    public function test_a_person_cannot_leave_out_what_may_stand_in_odoo(): void
    {
        $scope = $this->scope();
        $event = OdooEvent::query()->create(['domain' => 'partners', 'name' => 'customer.changed', 'local_type' => 'customer', 'local_id' => '7', 'state' => OdooEvent::NEEDS_PERSON, 'reason' => 'more_than_one_scope']);
        $room = app(WaitingRoom::class);
        $this->assertFalse($room->putInScope($event->id, 999, 4));
        $this->assertTrue($room->putInScope($event->id, $scope->id, 4));
        OdooEvent::query()->update(['state' => OdooEvent::NEEDS_PERSON]);
        $this->assertFalse($room->putInScope($event->id, $scope->id, 4), 'it is settled');

        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo);
        $this->odoo->nextWrites = ['lost_before'];
        app(WritesToOdoo::class)->perform($scope, $this->partnerWrite());
        OdooWriteRow::query()->update(['event_id' => $event->id]);
        $this->assertFalse($room->leaveOut($event->id, 4, 'not needed'));
        OdooWriteRow::query()->update(['state' => OdooWriteRow::NOT_DONE]);
        $this->assertTrue($room->leaveOut($event->id, 4, 'not needed'));
        $this->assertSame(OdooEvent::LEFT_OUT, $event->fresh()->state);
    }
}
