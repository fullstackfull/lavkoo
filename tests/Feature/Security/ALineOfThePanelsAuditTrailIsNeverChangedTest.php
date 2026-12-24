<?php

namespace Tests\Feature\Security;

use App\Exceptions\AuditLineImmutableException;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\TriesEveryWayToChangeALine;
use Tests\TestCase;

/**
 * What an administrator did is written once (G1-08; the owner's security decisions of 2026-12-24). Nothing built on the model of the panel's trail, one line or a
 * query, changes or removes a line, so a trail that names somebody is not theirs to correct. The platform admin API's own trail keeps the same rule, proved by the
 * same list of ways (`AuditImmutabilityTest`), and the screen that empties tables leaves both out (`EachCountryKeepsItsRecordsForItsOwnPeriodTest`).
 */
class ALineOfThePanelsAuditTrailIsNeverChangedTest extends TestCase
{
    use BuildsAuditLogTable;
    use TriesEveryWayToChangeALine;

    private AuditLog $line;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAuditLogTable();
        DB::table('audit_logs')->delete();
        $this->line = app(AuditLogger::class)->recordOrFail(action: 'access.role_updated', subject: ['type' => 'admin_role', 'id' => 3], before: ['name' => 'Till'], after: ['name' => 'Accounts']);
        app(AuditLogger::class)->recordOrFail(action: 'settlement.approved');
    }

    /** @param Closure(AuditLog, string): mixed $change */
    #[DataProvider('waysToChangeALine')]
    public function test_nothing_changes_or_removes_a_line_through_the_model_or_a_query_built_on_it(Closure $change): void
    {
        $before = json_encode(DB::table('audit_logs')->orderBy('id')->get());

        try {
            $change($this->line, 'actor_id');
            $this->fail('A line of the trail was changed or removed.');
        } catch (AuditLineImmutableException $refusal) {
            $this->assertStringContainsString('append only', $refusal->getMessage());
        }

        $this->assertSame($before, json_encode(DB::table('audit_logs')->orderBy('id')->get()), 'the table is as it was');
    }

    public function test_a_line_is_still_written_read_back_and_found(): void
    {
        $this->assertSame(['name' => 'Accounts'], AuditLog::query()->findOrFail($this->line->getKey())->after);
        $this->assertSame(1, AuditLog::query()->forSubject('admin_role', 3)->count());
        $this->assertSame(1, AuditLog::query()->inModule('settlement')->count());

        app(AuditLogger::class)->recordOrFail(action: 'settlement.paid');

        $this->assertSame(2, AuditLog::query()->inModule('settlement')->count());
    }
}
