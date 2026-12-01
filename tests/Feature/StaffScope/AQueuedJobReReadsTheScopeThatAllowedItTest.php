<?php

namespace Tests\Feature\StaffScope;

use App\Jobs\Concerns\RemembersTheStaffWhoDispatchedIt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The small check of G1-13: a job dispatched by staff records the actor and re-reads the scope when it RUNS, so a scope revoked while the
 * job waited is honoured. Code-completion phase, so this drives the concern itself; the real jobs and a real worker are the verification
 * phase's.
 */
class AQueuedJobReReadsTheScopeThatAllowedItTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The check reads the employee back from `admins`. Without the table there is nothing to read and the concern deliberately allows
        // the work -- an installation that has not got the table is not an installation with revoked scopes -- so the table has to exist
        // for the refusals below to be the thing being measured.
        Schema::dropIfExists('admins');
        Schema::create('admins', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_role_id')->default(2);
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('admins');

        parent::tearDown();
    }

    public function test_a_job_nobody_dispatched_is_not_refused(): void
    {
        $job = $this->aJob(actorId: null);

        $this->assertTrue($job->mayStillRun(null), 'a scheduled task or a console run has no employee to check and must behave as it does today');
        $this->assertTrue($job->mayStillRun(['SA']));
    }

    public function test_a_job_of_an_employee_who_is_gone_is_refused(): void
    {
        $this->assertFalse(
            $this->aJob(actorId: 987654)->mayStillRun(['SA']),
            'the employee who dispatched it no longer exists, and the work was theirs to ask for',
        );
    }

    public function test_the_actor_and_the_reach_at_dispatch_are_recorded_for_the_trail(): void
    {
        $job = $this->aJob(actorId: 42, label: 'Finance reader', countries: ['KW']);

        $this->assertSame(42, $job->staffActorId, 'an id is what a scope can be re-read by; a name cannot');
        $this->assertSame('Finance reader', $job->staffActorLabel, 'a deleted employee still has to be nameable in the trail');
        $this->assertSame(['KW'], $job->staffCountriesAtDispatch, 'the reach at dispatch is a record of what it WAS, never the authority');
    }

    /** @param list<string>|null $countries */
    private function aJob(?int $actorId, ?string $label = null, ?array $countries = null): object
    {
        return new class($actorId, $label, $countries) {
            use RemembersTheStaffWhoDispatchedIt;

            public function __construct(?int $actorId, ?string $label, ?array $countries)
            {
                $this->staffActorId = $actorId;
                $this->staffActorLabel = $label;
                $this->staffCountriesAtDispatch = $countries;
            }

            /** @param list<string>|null $countriesTheWorkNeeds */
            public function mayStillRun(?array $countriesTheWorkNeeds): bool
            {
                return $this->theStaffScopeStillAllowsThis($countriesTheWorkNeeds);
            }
        };
    }
}
