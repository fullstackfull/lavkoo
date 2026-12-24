<?php

namespace Tests\Feature\PlatformAdmin;

use App\Exceptions\PlatformAdminAuditImmutableException;
use App\Models\PlatformAdminAuditLog;
use App\Services\PlatformAdmin\PlatformAdminAudit;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TriesEveryWayToChangeALine;

/**
 * A line of the trail is written once. Nothing built on the model, one line or a query, changes or removes one; a line leaves only by the console command
 * that prunes, which works on the table itself.
 */
class AuditImmutabilityTest extends PlatformAdminTestCase
{
    use TriesEveryWayToChangeALine;

    private PlatformAdminAuditLog $line;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-17 10:00:00');
        $this->line = app(PlatformAdminAudit::class)->record(action: 'grant.created', adminId: 7, context: ['source' => 'console']);
        app(PlatformAdminAudit::class)->record(action: 'grant.updated', adminId: 7);
    }

    public function test_a_line_can_be_written_and_read_back(): void
    {
        $fresh = PlatformAdminAuditLog::query()->findOrFail($this->line->getKey());

        $this->assertSame('grant.created', $fresh->action);
        $this->assertSame(['source' => 'console'], $fresh->context);
        $this->assertSame(2, PlatformAdminAuditLog::query()->count());
    }

    /** @param Closure(PlatformAdminAuditLog, string): mixed $change */
    #[DataProvider('waysToChangeALine')]
    public function test_nothing_changes_or_removes_a_line_through_the_model_or_a_query_built_on_it(Closure $change): void
    {
        $before = json_encode(DB::table('platform_admin_audit_logs')->orderBy('id')->get());

        try {
            $change($this->line, 'token_id');
            $this->fail('A line of the trail was changed or removed.');
        } catch (PlatformAdminAuditImmutableException $refusal) {
            $this->assertStringContainsString('append only', $refusal->getMessage());
            $this->assertStringContainsString('audit:prune', $refusal->getMessage());
        }

        $this->assertSame($before, json_encode(DB::table('platform_admin_audit_logs')->orderBy('id')->get()), 'the table is as it was');
    }

    public function test_a_line_can_still_be_added_through_the_query_of_the_model_and_the_table_itself_is_not_the_model(): void
    {
        PlatformAdminAuditLog::query()->insert(['action' => 'inserted', 'created_at' => '2026-11-17 10:00:00']);

        $this->assertSame(3, DB::table('platform_admin_audit_logs')->count());
        $this->assertSame(1, DB::table('platform_admin_audit_logs')->where('action', 'inserted')->delete(), 'what the prune command uses');
    }
}
