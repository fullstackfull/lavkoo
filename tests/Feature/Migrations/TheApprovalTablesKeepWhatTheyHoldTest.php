<?php

namespace Tests\Feature\Migrations;

use App\Models\ApprovalDecision;
use App\Models\ApprovalRequest;
use App\Services\ApprovalEngine;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\BuildsSellerIssueTables;
use Tests\Support\EmptiesTheWholeDatabase;
use Tests\TestCase;

/**
 * The tables of the approvals, which no migration of this repository made before (g:297).
 *
 * An installation is in one of two places: it has neither table, or it has them already, made outside this repository, with payouts waiting in
 * them. The first is given both tables; the second keeps its own, row for row, and is given the columns a change of the panel needs. Neither
 * migration can be taken back while that would forget who agreed to what.
 */
class TheApprovalTablesKeepWhatTheyHoldTest extends TestCase
{
    use BuildsSellerIssueTables;
    use EmptiesTheWholeDatabase;

    private const TABLES = '2027_02_22_083000_create_approval_requests_and_decisions_tables.php';

    private const COLUMNS = '2027_02_22_083100_add_the_change_to_approval_requests_table.php';

    private const NEW_COLUMNS = ['permission', 'country', 'live_key', 'expires_at', 'used_at'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->emptyEveryTable();
    }

    protected function tearDown(): void
    {
        $this->emptyEveryTable();

        parent::tearDown();
    }

    public function test_an_installation_without_the_tables_is_given_both_and_running_again_changes_nothing(): void
    {
        foreach (['the first time', 'and again'] as $ignored) {
            $this->migration(self::TABLES)->up();
            $this->migration(self::COLUMNS)->up();
        }

        $this->assertTrue(Schema::hasTable('approval_requests') && Schema::hasTable('approval_decisions'));
        $this->assertTrue(Schema::hasColumns('approval_requests', self::NEW_COLUMNS));

        $request = $this->aPayoutWaits();
        $this->assertTrue(app(ApprovalEngine::class)->approve(request: $request, actorId: 1, actorType: 'admin')['ok'], 'the engine works on what the migrations made');
        $this->assertSame([ApprovalRequest::STATUS_APPROVED, 1], [$request->fresh()->status, ApprovalDecision::query()->count()]);
    }

    /** The table this shop had stays the table it had: its own column types, its own rows, and five empty columns beside them. */
    public function test_an_installation_that_has_the_table_keeps_it_and_every_row_in_it(): void
    {
        $this->createApprovalRequestsTable();
        DB::table('approval_requests')->insert(['reference' => 'APR-OLD', 'workflow' => 'payout', 'amount' => '1234.123456789', 'requested_by_type' => 'seller', 'requested_by' => 5]);
        $before = (array) DB::table('approval_requests')->sole();

        $this->migration(self::TABLES)->up();
        $this->assertSame($before, (array) DB::table('approval_requests')->sole(), 'the create migration leaves a table that exists alone');

        $this->migration(self::COLUMNS)->up();
        $this->assertSame($before + array_fill_keys(self::NEW_COLUMNS, null), (array) DB::table('approval_requests')->sole());
    }

    /** One change is asked for once at a time, and that is the table's own rule: two requests of one moment are not two rows. */
    public function test_one_change_has_one_open_request_and_a_request_without_one_is_not_counted(): void
    {
        $this->migration(self::TABLES)->up();
        $this->migration(self::COLUMNS)->up();
        $key = str_repeat('a', 64);
        $this->aPayoutWaits();
        $this->aPayoutWaits();
        ApprovalRequest::query()->first()->update(['live_key' => $key]);

        $this->expectException(QueryException::class);
        ApprovalRequest::query()->latest('id')->first()->update(['live_key' => $key]);
    }

    public function test_neither_is_taken_back_while_a_request_would_be_forgotten(): void
    {
        $this->migration(self::TABLES)->up();
        $this->migration(self::COLUMNS)->up();
        $request = $this->aPayoutWaits();

        $this->assertStringContainsString('approval_requests', $this->whyItIsNotTakenBack(self::TABLES));

        $request->update(['used_at' => now()]);
        $this->assertStringContainsString('used_at', $this->whyItIsNotTakenBack(self::COLUMNS));
        $this->assertTrue(Schema::hasColumns('approval_requests', self::NEW_COLUMNS), 'and nothing was dropped on the way to the refusal');
        $this->assertSame(1, ApprovalRequest::query()->count());

        $request->update(['used_at' => null]);
        $this->migration(self::COLUMNS)->down();
        $this->assertFalse(Schema::hasColumn('approval_requests', 'used_at'), 'a table of payouts alone needs none of the columns');
        $this->assertSame(1, ApprovalRequest::query()->count(), 'and keeps its payouts');

        DB::table('approval_requests')->delete();
        $this->migration(self::TABLES)->down();
        $this->assertFalse(Schema::hasTable('approval_requests') || Schema::hasTable('approval_decisions'));
    }

    /** The columns may be run before the tables exist, on an installation that applies them out of order: there is nothing to add them to. */
    public function test_the_columns_wait_for_their_table(): void
    {
        $this->migration(self::COLUMNS)->up();
        $this->migration(self::COLUMNS)->down();

        $this->assertFalse(Schema::hasTable('approval_requests'));
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/' . $file);
    }

    private function aPayoutWaits(): ApprovalRequest
    {
        return app(ApprovalEngine::class)->open(workflow: 'payout', amount: 5000.0, requestedBy: 5, requestedByType: 'seller');
    }

    private function whyItIsNotTakenBack(string $file): string
    {
        try {
            $this->migration($file)->down();
        } catch (RuntimeException $refusal) {
            return $refusal->getMessage();
        }

        return '';
    }
}
