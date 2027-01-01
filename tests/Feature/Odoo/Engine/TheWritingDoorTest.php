<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\Odoo\WriteResult;
use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooStop;
use App\Models\Odoo\OdooWriteRow;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\Approvals;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\UnknownWrites;
use App\Services\Odoo\Engine\Writer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** What is written into Odoo is written once, where and when it may be, and never again after an answer nobody read. */
class TheWritingDoorTest extends OdooEngineTestCase
{
    public static function transports(): array
    {
        return ['JSON-2 of 19' => [OdooTransport::Json2], 'XML-RPC of 17 and 18' => [OdooTransport::XmlRpc]];
    }

    private function open(OdooTransport $transport = OdooTransport::Json2): OdooScope
    {
        $scope = $this->scope($transport);
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo);

        return $scope;
    }

    #[DataProvider('transports')]
    public function test_ten_times_the_same_write_makes_one_record_and_ties_it(OdooTransport $transport): void
    {
        $scope = $this->open($transport);
        $first = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['credit_limit' => '12.345']));

        $this->assertSame(WriteResult::Done, $first->result, (string) $first->reason);
        for ($again = 0; $again < 9; $again++) {
            $this->assertSame($first->ref->id, app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['credit_limit' => '12.345']))->ref->id);
        }
        $this->assertSame(1, $this->odoo->countCalls('create'));
        $this->assertSame(12.345, $this->odoo->records['res.partner'][$first->ref->id]['credit_limit']);
        $customer = new LocalRef('customer', '7');
        $this->assertEquals($first->ref, app(LinkBook::class)->remoteOf($scope, $customer, 'res.partner'));
        $this->assertSame('12.345', app(LinkBook::class)->lastAgreed($scope, $customer, 'res.partner')['credit_limit']);
    }

    #[DataProvider('transports')]
    public function test_a_lost_answer_is_looked_for_and_not_sent_again(OdooTransport $transport): void
    {
        $scope = $this->open($transport);
        $this->odoo->nextWrites = ['lost_after'];
        $answer = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite());

        $this->assertSame(WriteResult::FoundThere, $answer->result, (string) $answer->reason);
        $this->assertCount(1, $this->odoo->records['res.partner']);
        $this->assertSame(1, $this->odoo->countCalls('create'));
    }

    public function test_a_run_that_is_held_back_does_not_take_away_the_mark_of_the_run_that_is_sending(): void
    {
        $scope = $this->open();
        // While this run still looks, another begins to send the same write, and then this one is cut off.
        $this->odoo->beforeAnswer = function (string $model): void {
            if ($model === 'res.partner') {
                OdooWriteRow::query()->where('state', OdooWriteRow::WAITING)->update(['state' => OdooWriteRow::SENDING, 'sent_by' => 'the other run', 'sent_at' => now()]);
                throw new ConnectionException('cURL error 28: Operation timed out');
            }
        };
        $this->assertSame(WriteResult::HeldBack, app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->result);
        $this->assertSame([OdooWriteRow::SENDING, 'the other run'], array_values(OdooWriteRow::query()->sole()->only(['state', 'sent_by'])));

        $this->odoo->beforeAnswer = null;
        $this->assertSame('another_run_sends_it', app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->reason);
        $this->assertSame(0, $this->odoo->countCalls('create'));
    }

    public function test_what_was_lost_and_is_not_found_waits_for_a_person_whatever_is_tried(): void
    {
        $scope = $this->open();
        $this->odoo->nextWrites = ['lost_before'];

        foreach (range(1, 4) as $try) {
            $this->assertSame(WriteResult::Unknown, app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->result);
        }
        $this->assertSame(1, $this->odoo->countCalls('create'));

        $row = OdooWriteRow::query()->sole();
        $this->assertTrue(app(UnknownWrites::class)->isNotThere($row->id, adminId: 1, reason: 'looked for it'));
        $this->assertFalse(app(UnknownWrites::class)->isNotThere($row->id, adminId: 1, reason: 'twice'));
        $this->assertSame(WriteResult::Done, app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->result);
        $this->assertCount(1, $this->odoo->records['res.partner']);
    }

    public function test_a_person_says_which_record_it_is_and_only_one_of_this_company(): void
    {
        $scope = $this->open();
        $this->odoo->nextWrites = ['lost_before'];
        app(WritesToOdoo::class)->perform($scope, $this->partnerWrite());
        $row = OdooWriteRow::query()->sole();
        $ours = $this->odoo->put('res.partner', ['name' => 'By hand', 'company_id' => 1]);
        $theirs = $this->odoo->put('res.partner', ['name' => 'By hand', 'company_id' => 2]);

        $this->assertStoppedBecause('target_not_in_company', fn () => app(UnknownWrites::class)->isThisOne($row->id, $theirs, adminId: 1, reason: 'x'));
        $this->assertTrue(app(UnknownWrites::class)->isThisOne($row->id, $ours, adminId: 1, reason: 'x'));
        $this->assertSame($ours, app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->ref->id);
        $this->assertSame($ours, app(LinkBook::class)->remoteOf($scope, new LocalRef('customer', '7'), 'res.partner')->id);
    }

    #[DataProvider('transports')]
    public function test_a_refusal_proves_that_nothing_was_done_only_where_odoo_says_so(OdooTransport $transport): void
    {
        $scope = $this->open($transport);
        $this->odoo->nextWrites = ['refused'];
        $answer = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite());

        $this->assertSame($transport === OdooTransport::Json2 ? WriteResult::NotDone : WriteResult::Unknown, $answer->result);
        $this->assertSame('odoo_refused_the_values', $answer->reason);
    }

    public function test_what_odoo_holds_already_is_tied_and_what_only_carries_the_reference_is_not(): void
    {
        $scope = $this->open();
        $there = $this->odoo->put('res.partner', ['name' => 'Customer 7', 'ref' => 'REF-7', 'company_id' => 1]);
        $this->odoo->put('res.partner', ['name' => 'Somebody else', 'ref' => 'REF-8', 'company_id' => 1]);
        $this->odoo->put('res.partner', ['name' => 'Customer 9', 'ref' => 'REF-9', 'company_id' => 2]);

        $this->assertEquals([WriteResult::FoundThere, $there], [($found = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite('7')))->result, $found->ref->id]);
        $this->assertSame('found_something_else', app(WritesToOdoo::class)->perform($scope, $this->partnerWrite('8'))->reason);
        $this->assertSame(0, $this->odoo->countCalls('create'));
        // The one of the other company is not ours, and is not found.
        $this->assertSame(WriteResult::Done, app(WritesToOdoo::class)->perform($scope, $this->partnerWrite('9'))->result);
    }

    public function test_every_switch_holds_it_back_and_nothing_is_sent(): void
    {
        $scope = $this->open();
        $writes = count($this->odoo->calls);
        $held = fn (): array => [($answer = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite()))->result, $answer->reason];

        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::FromOdoo);
        $this->assertSame([WriteResult::HeldBack, 'policy_does_not_write'], $held());
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo);
        foreach ([['everything', ''], ['scope', (string) $scope->id], ['account', (string) $scope->accountId], ['company', $scope->database . ':1'], ['domain', 'partners'], ['direction', 'to_odoo']] as [$level, $of]) {
            $stop = OdooStop::query()->create(['level' => $level, 'of' => $of]);
            $this->assertSame([WriteResult::HeldBack, 'stopped_' . $level], $held());
            $stop->delete();
        }
        OdooScopeRow::query()->update(['is_open' => false]);
        $this->assertSame([WriteResult::HeldBack, 'scope_closed'], $held());
        OdooScopeRow::query()->update(['is_open' => true]);
        config(['app.url' => 'https://a-copy.example.test']);
        $this->assertSame([WriteResult::HeldBack, 'shop_address_changed'], $held());
        app(Installation::class)->settleHere(adminId: 4);
        app(Installation::class)->rowOrNew()->update(['is_on' => false]);
        $this->assertSame([WriteResult::HeldBack, 'engine_off'], $held());
        $this->assertCount($writes, $this->odoo->calls);

        app(Installation::class)->rowOrNew()->update(['is_on' => true]);
        $this->assertSame(WriteResult::Done, $held()[0]);
    }

    public function test_the_switches_of_the_host_and_of_the_connection_hold_it_back_too(): void
    {
        $scope = $this->open();
        config(['odoo.external_writes_enabled' => false]);
        $this->assertFalse(app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->isDone());
        config(['odoo.external_writes_enabled' => true]);
        DB::table('sales_channel_accounts')->update(['capability_approvals' => null]);
        $this->assertFalse(app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->isDone());
        $this->assertSame(0, $this->odoo->countCalls('create'));
        $this->assertSame([], $this->odoo->records['res.partner'] ?? []);
    }

    public function test_a_field_a_company_or_a_name_that_was_not_declared_is_refused(): void
    {
        $scope = $this->open();
        foreach ([
            'field_not_allowed' => $this->partnerWrite(values: ['write_uid' => 1]),
            'another_company' => $this->partnerWrite(values: ['company_id' => 2]),
            'operation_not_declared' => $this->partnerWrite(name: 'partners.anything'),
        ] as $reason => $write) {
            $this->assertSame($reason, app(WritesToOdoo::class)->perform($scope, $write)->reason);
        }
        $this->assertSame('field_not_allowed', app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['child_ids' => [[0, 0, ['partner_id' => 5]]]]))->reason);
        $this->assertSame(0, $this->odoo->countCalls('create'));
    }

    public function test_a_field_of_its_own_policy_is_left_out(): void
    {
        $scope = $this->open();
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::Both, ['fields' => ['email' => ['direction' => 'from_odoo']]]);
        $done = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['email' => 'a@example.test']));

        $this->assertTrue($done->isDone());
        $this->assertArrayNotHasKey('email', $this->odoo->records['res.partner'][$done->ref->id]);
    }

    public function test_a_change_goes_to_the_record_of_this_company_alone(): void
    {
        $scope = $this->open();
        $ours = $this->odoo->put('res.partner', ['name' => 'Old', 'company_id' => 1]);
        $theirs = $this->odoo->put('res.partner', ['name' => 'Old', 'company_id' => 2]);
        app(LinkBook::class)->tie($scope, new LocalRef('customer', '7'), new RemoteRef('res.partner', $ours));

        $this->assertSame('target_not_in_company', app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['name' => 'New'], version: '1', method: 'write', on: $theirs))->reason);
        $this->assertTrue(app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['name' => 'New'], version: '2', method: 'write', on: $ours))->isDone());
        $this->assertSame(['New', 'Old'], [$this->odoo->records['res.partner'][$ours]['name'], $this->odoo->records['res.partner'][$theirs]['name']]);
        $this->assertSame('New', app(LinkBook::class)->lastAgreed($scope, new LocalRef('customer', '7'), 'res.partner')['name']);
    }

    public function test_a_change_with_other_values_under_the_same_version_is_refused_and_not_called_done(): void
    {
        $scope = $this->open();
        $ours = $this->odoo->put('res.partner', ['name' => 'Old', 'company_id' => 1]);
        $change = fn (string $name, string $version = '') => app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['name' => $name], version: $version, method: 'write', on: $ours));

        $this->assertSame(WriteResult::Done, $change('New')->result);
        $this->assertSame(WriteResult::Done, $change('New')->result);
        $this->assertSame(1, $this->odoo->countCalls('write'));
        $this->assertSame([WriteResult::HeldBack, 'same_version_other_values'], [($refused = $change('Newer'))->result, $refused->reason]);
        $this->assertContains($refused->reason, Writer::FOR_A_PERSON);
        $this->assertSame('New', $this->odoo->records['res.partner'][$ours]['name']);
        $this->assertSame(WriteResult::Done, $change('Newer', version: '2')->result);
        $this->assertSame('Newer', $this->odoo->records['res.partner'][$ours]['name']);
    }

    public function test_what_was_found_as_it_should_be_is_held_to_its_values_too(): void
    {
        $scope = $this->open();
        $ours = $this->odoo->put('res.partner', ['name' => 'New', 'company_id' => 1]);
        $change = fn (string $name) => app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['name' => $name], method: 'write', on: $ours));

        $this->assertSame([WriteResult::FoundThere, WriteResult::FoundThere], [$change('New')->result, $change('New')->result]);
        $this->assertSame('same_version_other_values', $change('Newer')->reason);
    }

    public function test_a_record_is_made_once_whatever_it_would_be_made_of_later(): void
    {
        $scope = $this->open();
        $first = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite());
        $again = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['email' => 'later@example.test']));

        $this->assertSame([WriteResult::Done, $first->ref->id, 1], [$again->result, $again->ref->id, $this->odoo->countCalls('create')]);
    }

    public function test_a_step_that_looks_at_a_field_it_did_not_name_is_told_so(): void
    {
        $scope = $this->open();
        $this->odoo->shapes['res.partner']['lang'] = ['type' => 'char', 'store' => true];
        $this->odoo->put('res.partner', ['name' => 'Customer 7', 'ref' => 'REF-7', 'company_id' => 1, 'lang' => 'ar_001']);
        $this->odoo->put('res.partner', ['name' => 'Customer 8', 'ref' => 'REF-8', 'company_id' => 1, 'lang' => 'en_US']);
        $reasonOf = fn (string $id): ?string => app(WritesToOdoo::class)->perform($scope, $this->partnerWrite($id, proof: ['lang' => 'ar_001']))->reason;

        $this->assertSame(['proof_not_named', 'found_something_else'], [$reasonOf('7'), $reasonOf('8')]);
        $this->odoo->nextWrites = ['lost_after'];
        $ours = $this->odoo->put('res.partner', ['name' => 'Old', 'company_id' => 1, 'lang' => 'ar_001']);
        $lost = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(values: ['name' => 'New'], method: 'write', on: $ours, proof: ['lang' => 'ar_001']));
        $this->assertSame([WriteResult::Unknown, 'proof_not_named'], [$lost->result, $lost->reason]);

        $named = app(WritesToOdoo::class)->perform($scope, $this->partnerWrite(proof: ['lang' => 'ar_001'], alsoCompares: ['lang']));
        $this->assertSame(WriteResult::FoundThere, $named->result);
        $this->assertSame(0, $this->odoo->countCalls('create'));
        $this->assertSame('field_not_allowed', app(WritesToOdoo::class)->perform($scope, $this->partnerWrite('9', ['lang' => 'ar_001'], alsoCompares: ['lang']))->reason);
    }

    public function test_an_approval_holds_for_what_was_shown_and_for_nothing_else(): void
    {
        $scope = $this->open();
        $write = fn (string $limit) => $this->partnerWrite(values: ['credit_limit' => $limit], approval: 'partners.credit');
        $this->assertSame('needs_approval', app(WritesToOdoo::class)->perform($scope, $write('100'))->reason);
        app(WritesToOdoo::class)->perform($scope, $write('100'));
        $asked = OdooApproval::query()->sole();
        $this->assertTrue(app(Approvals::class)->decide($asked->id, isGiven: true, adminId: 1));
        $this->assertFalse(app(Approvals::class)->decide($asked->id, isGiven: false, adminId: 2));

        $this->assertSame('needs_approval', app(WritesToOdoo::class)->perform($scope, $write('100.01'))->reason);
        $this->assertSame('approval_overtaken', app(WritesToOdoo::class)->perform($scope, $write('100'))->reason);
        $this->assertSame(0, $this->odoo->countCalls('create'));

        app(Approvals::class)->decide(OdooApproval::query()->where('state', 'asked')->sole()->id, isGiven: true, adminId: 1);
        $this->assertTrue(app(WritesToOdoo::class)->perform($scope, $write('100.01'))->isDone());
    }

    public function test_a_method_with_its_own_switch_stays_closed_and_a_window_is_not_the_thing_done(): void
    {
        $scope = $this->open();
        $id = $this->odoo->put('res.partner', ['name' => 'Draft', 'company_id' => 1]);
        $window = ['type' => 'ir.actions.act_window', 'res_model' => 'a.wizard'];
        $confirm = fn (string $version) => $this->partnerWrite(values: ['force' => true], version: $version, method: 'action_confirm', on: $id);
        $this->odoo->methods['res.partner.action_confirm'] = static fn (): array => $window;

        $this->assertSame('operation_closed', app(WritesToOdoo::class)->perform($scope, $confirm('1'))->reason);
        $this->assertSame(0, $this->odoo->countCalls('action_confirm'));
        $this->setOdooPolicy($scope, OdooDomain::Partners, SyncDirection::ToOdoo, ['operations' => ['partners.confirm']]);
        $this->assertSame([WriteResult::NotDone, 'odoo_asks_back'], [($asked = app(WritesToOdoo::class)->perform($scope, $confirm('1')))->result, $asked->reason]);

        // It did the work and opened a window as well.
        $this->odoo->methods['res.partner.action_confirm'] = static function ($odoo, array $ids) use ($window): array {
            $odoo->put('res.partner', ['email' => 'confirmed'], $ids[0]);

            return $window;
        };
        $this->assertSame(WriteResult::Done, app(WritesToOdoo::class)->perform($scope, $confirm('2'))->result);
    }

    public function test_no_method_that_deletes_can_be_declared(): void
    {
        $scope = $this->open();
        $this->declareWrites(new OdooOperation(name: 'partners.create', domain: OdooDomain::Partners, model: 'res.partner', method: 'unlink'));
        $this->expectExceptionMessage("'unlink' is not a method");
        app(WritesToOdoo::class)->perform($scope, $this->partnerWrite());
    }

    public function test_another_database_behind_the_same_address_is_written_nothing(): void
    {
        $scope = $this->open();
        $this->odoo->records['ir.config_parameter'][1]['value'] = 'another-uuid';
        $this->travel(2)->hours();

        $this->assertSame('another_database', app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->reason);
        $this->assertSame('another_database', app(WritesToOdoo::class)->perform($scope, $this->partnerWrite())->reason);
        $this->assertSame(0, $this->odoo->countCalls('create'));
    }
}
