<?php

namespace Tests\Feature\StaffScope;

use App\Jobs\RebuildProductSearchIndex;
use App\Services\Search\ProductSearchIndexer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/**
 * The verification G1-13's card deferred: a REAL job, put on a REAL queue and taken off it by the worker, after the scope that allowed it
 * was revoked while it waited.
 *
 * {@see AQueuedJobReReadsTheScopeThatAllowedItTest} drives the concern's decision directly. This drives the whole path the requirement
 * describes: an employee dispatches the rebuild from a request, the payload is written to the `jobs` table and serialized as a queue
 * serializes it, an operator then narrows that employee, and `queue:work --once` -- the worker's own code, not a hand-rolled call to
 * handle() -- takes the job and runs it. The index is a spy, so what is measured is whether the work HAPPENED, not whether a flag was set.
 *
 * The rebuild walks every market's products, so it belongs to no single market: an employee who is unrestricted may have it done and an
 * employee restricted to one market may not. Both directions are driven, because a worker that refused everything would pass the first.
 */
class ARealWorkerHonoursARevokedScopeTest extends TestCase
{
    use BuildsStaffScopeWorld;

    private const STAFF = 73;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffAdminTables();
        // Scopes are only ENFORCED where there is something to narrow by -- the scope table and the products' market column -- so the
        // catalogue tables are built here, or the worker below would read every employee as unrestricted and prove nothing.
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        $this->buildTheQueueTable();

        DB::table('admin_roles')->insert(['id' => 53, 'name' => 'Catalogue', 'module_access' => json_encode(['product']), 'status' => 1]);
        DB::table('admins')->insert(['id' => self::STAFF, 'name' => 'Catalogue', 'email' => 'catalogue@example.test', 'admin_role_id' => 53]);

        config(['queue.default' => 'database', 'cache.default' => 'array']);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('jobs');

        parent::tearDown();
    }

    private function buildTheQueueTable(): void
    {
        Schema::dropIfExists('jobs');
        Schema::create('jobs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    /** The index the job would rebuild, counting the rebuilds nobody can see from a flag. */
    private function spyOnTheIndex(): object
    {
        $spy = new class extends ProductSearchIndexer {
            public int $rebuilds = 0;

            public function __construct() {}

            public function available(): bool
            {
                return true;
            }

            public function rebuild(?callable $progress = null, int $chunkSize = 200): int
            {
                $this->rebuilds++;

                return 0;
            }
        };

        $this->app->instance(ProductSearchIndexer::class, $spy);

        return $spy;
    }

    private function dispatchAsTheEmployee(): void
    {
        $this->signInAsStaff(self::STAFF);
        RebuildProductSearchIndex::dispatch('catalogue@example.test');

        $this->assertSame(1, DB::table('jobs')->count(), 'the job did not reach the queue, so nothing the worker does below means anything');
    }

    private function workOneJob(): void
    {
        Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);
    }

    public function test_the_worker_refuses_the_rebuild_when_the_employee_was_narrowed_while_it_waited(): void
    {
        $spy = $this->spyOnTheIndex();
        $this->dispatchAsTheEmployee();

        $this->giveCountries(self::STAFF, ['KW']);
        auth('admin')->logout();

        $this->workOneJob();

        $this->assertSame(0, $spy->rebuilds, 'the index was rebuilt for an employee who may no longer reach every market');
        $this->assertSame(0, DB::table('jobs')->count(), 'a refusal is not a failure to be retried: the job left the queue');
    }

    public function test_the_worker_does_the_rebuild_when_the_scope_is_untouched(): void
    {
        $spy = $this->spyOnTheIndex();
        $this->dispatchAsTheEmployee();

        auth('admin')->logout();

        $this->workOneJob();

        $this->assertSame(1, $spy->rebuilds, 'an employee who is still unrestricted asked for this and the worker did not do it');
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_the_worker_refuses_the_rebuild_of_an_employee_whose_role_was_switched_off_while_it_waited(): void
    {
        $spy = $this->spyOnTheIndex();
        $this->dispatchAsTheEmployee();

        DB::table('admin_roles')->where('id', 53)->update(['status' => 0]);
        auth('admin')->logout();

        $this->workOneJob();

        $this->assertSame(0, $spy->rebuilds, 'the role an operator switched off still had its queued work done');
    }
}
