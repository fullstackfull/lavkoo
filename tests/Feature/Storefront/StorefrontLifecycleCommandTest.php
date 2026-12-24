<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPermissionService;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\TestCase;

/**
 * gcc:storefront:state: the read-only report of what each storefront still needs before it can sell (it exits 1 while one is blocked), and the commands that record the decision of the
 * person who makes it. The names in the tests are examples, not people.
 */
class StorefrontLifecycleCommandTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsStaffScopeWorld;
    use BuildsStorefrontLegalDocuments;

    private const PERSON = 'The head of the Kuwait market';

    private const REASON = 'Decision of the launch meeting';

    private const REFERENCE = 'Minutes of the launch meeting';

    /** The master admin of the shared staff world, who holds every permission the panel has. */
    private const MASTER = 1;

    /** A role of another module, which holds no storefront permission at all. */
    private const CATALOG_ADMIN = 2;

    /** An employee seeded here whose role holds the lifecycle permission and nothing else. */
    private const LIFECYCLE_ADMIN = 90;

    /** The same employee, suspended. */
    private const SUSPENDED_ADMIN = 91;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');
        DB::table('audit_logs')->delete();
        DB::table('business_settings')->where('type', 'like', 'storefront_lifecycle_%')->delete();
        clearWebConfigCacheKeys();

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
    }

    private function meetThePrerequisitesOfKuwait(): void
    {
        $this->publishRequiredLegalDocuments(country: 'KW', activated: false);
        $this->approveNoTaxFor('KW');
    }

    private function row(string $prerequisite, string $verdict): string
    {
        return sprintf('%-13s %s', $prerequisite, $verdict);
    }

    private function stateOf(string $country = 'KW'): string
    {
        return app(StorefrontLifecycle::class)->statusOf($country)['state'];
    }

    private function recordedRows(): int
    {
        return DB::table('business_settings')->where('type', 'like', 'storefront_lifecycle_%')->count() + DB::table('audit_logs')->count();
    }

    // ---- status -----------------------------------------------------------------------------------------------------------------------------

    public function test_status_reports_every_configured_storefront_and_exits_1_while_one_is_blocked(): void
    {
        $this->artisan('gcc:storefront:state')
            ->expectsOutputToContain('SA: active (the storefront the platform started with: active without a record)')
            ->expectsOutputToContain('KW: draft')
            ->expectsOutputToContain('QA: draft')
            ->expectsOutputToContain('record the independent review: php artisan gcc:storefront:legal-review')
            ->expectsOutputToContain('approve its tax setup, or record that it charges none: php artisan gcc:storefront:tax-approve')
            ->assertExitCode(1);
    }

    public function test_status_of_a_storefront_that_meets_what_it_needs_says_so_and_exits_0(): void
    {
        $this->meetThePrerequisitesOfKuwait();

        $this->artisan('gcc:storefront:state', ['country' => 'kw'])
            ->expectsOutputToContain('KW: draft')
            ->expectsOutputToContain($this->row('legal_texts', 'ok'))
            ->expectsOutputToContain($this->row('legal_review', 'ok'))
            ->expectsOutputToContain($this->row('currency', 'ok'))
            ->expectsOutputToContain($this->row('tax', 'ok'))
            ->assertExitCode(0);
    }

    public function test_status_names_only_the_prerequisite_that_is_not_met(): void
    {
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false, activated: false);
        $this->approveNoTaxFor('KW');

        $this->artisan('gcc:storefront:state', ['country' => 'KW'])
            ->expectsOutputToContain($this->row('legal_texts', 'ok'))
            ->expectsOutputToContain($this->row('tax', 'ok'))
            ->expectsOutputToContain('record the independent review')
            ->assertExitCode(1);
    }

    public function test_status_says_who_changed_a_storefront_last_and_why_and_what_its_customers_are_told(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);
        $lifecycle->activate(country: 'KW', by: self::PERSON, reference: self::REFERENCE, reason: self::REASON);
        $lifecycle->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: 'The catalogue import', message: 'Back on Sunday.');

        $this->artisan('gcc:storefront:state', ['country' => 'KW'])
            ->expectsOutputToContain('KW: paused (maintenance)')
            ->expectsOutputToContain('because The catalogue import (approval: ' . self::REFERENCE . ')')
            ->expectsOutputToContain('message for its customers: Back on Sunday.')
            ->assertExitCode(0);
    }

    public function test_status_changes_nothing(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $before = $this->recordedRows();

        $this->artisan('gcc:storefront:state')->assertExitCode(1);

        $this->assertSame($before, $this->recordedRows());
    }

    public function test_status_of_a_storefront_that_is_not_configured_is_an_error(): void
    {
        $this->artisan('gcc:storefront:state', ['country' => 'ZZ'])
            ->expectsOutputToContain('ZZ is not a configured storefront.')
            ->assertExitCode(1);
    }

    // ---- the decisions ----------------------------------------------------------------------------------------------------------------------

    public function test_a_storefront_goes_from_draft_to_ready_to_active_to_paused_and_back_by_the_commands(): void
    {
        $this->meetThePrerequisitesOfKuwait();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--by' => self::PERSON, '--reason' => self::REASON])
            ->expectsOutputToContain('KW is now ready.')
            ->assertExitCode(0);
        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'activate', '--by' => self::PERSON, '--reason' => self::REASON, '--reference' => self::REFERENCE])
            ->expectsOutputToContain('KW is now active.')
            ->assertExitCode(0);
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf());

        $until = now()->utc()->addDays(2)->format('Y-m-d H:i');
        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'pause', '--by' => self::PERSON, '--reason' => 'Stock count', '--mode' => 'browse_only', '--message' => 'Closed for a stock count.', '--until' => $until])
            ->expectsOutputToContain('KW is now paused (browse_only).')
            ->assertExitCode(0);
        $status = app(StorefrontLifecycle::class)->statusOf('KW');
        $this->assertSame([StorefrontLifecycle::PAUSED, StorefrontLifecycle::BROWSE_ONLY, 'Closed for a stock count.', $until], [$status['state'], $status['mode'], $status['message'], $status['until']]);

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'resume', '--by' => self::PERSON, '--reason' => 'Stock count done'])
            ->expectsOutputToContain('KW is now active.')
            ->assertExitCode(0);
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf());

        $this->assertSame(['storefront.lifecycle.ready', 'storefront.lifecycle.activated', 'storefront.lifecycle.paused', 'storefront.lifecycle.resumed'], DB::table('audit_logs')->where('action', 'like', 'storefront.lifecycle.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_a_refusal_is_printed_and_exits_1_and_nothing_is_written(): void
    {
        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--by' => self::PERSON, '--reason' => self::REASON])
            ->expectsOutputToContain('KW does not meet what it needs to sell: legal_texts, legal_review, tax.')
            ->assertExitCode(1);

        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf());
        $this->assertSame(0, $this->recordedRows());
    }

    public function test_an_activation_without_a_reference_is_refused(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--by' => self::PERSON, '--reason' => self::REASON])->assertExitCode(0);

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'activate', '--by' => self::PERSON, '--reason' => self::REASON])
            ->expectsOutputToContain('Say where the approval is written down')
            ->assertExitCode(1);

        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());
    }

    public function test_a_tool_is_refused_as_the_person_who_decides(): void
    {
        $this->meetThePrerequisitesOfKuwait();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--by' => 'Claude', '--reason' => self::REASON])
            ->expectsOutputToContain('not by a tool or an assistant')
            ->assertExitCode(1);

        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf());
    }

    public function test_a_change_names_a_storefront(): void
    {
        $this->artisan('gcc:storefront:state', ['action' => 'ready', '--by' => self::PERSON, '--reason' => self::REASON])
            ->expectsOutputToContain('Say which storefront: php artisan gcc:storefront:state KW ready')
            ->assertExitCode(1);
    }

    public function test_an_action_that_does_not_exist_is_refused(): void
    {
        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'explode'])
            ->expectsOutputToContain('Unknown action [explode]: status, ready, activate, pause or resume.')
            ->assertExitCode(1);
    }

    public function test_a_pause_without_a_mode_is_refused_with_the_choices(): void
    {
        $this->artisan('gcc:storefront:state', ['country' => 'SA', 'action' => 'pause', '--by' => self::PERSON, '--reason' => self::REASON])
            ->expectsOutputToContain('Choose a stop mode: browse_only, maintenance, redirect.')
            ->assertExitCode(1);
    }

    public function test_the_commands_work_while_storefronts_are_off_and_say_that_nothing_reads_them_yet(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        config(['gcc.storefronts.enabled' => false]);

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--by' => self::PERSON, '--reason' => self::REASON])
            ->expectsOutputToContain('KW is now ready.')
            ->expectsOutputToContain('Storefronts are off (GCC_STOREFRONTS_ENABLED): nothing reads this yet.')
            ->assertExitCode(0);
        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());
    }

    // ---- the gate on the console, which ships CLOSED (the owner's decision of 2026-12-02) -------------------------------------------------

    /**
     * The four steps of this command took a typed `--by` and asked for no role at all, while the admin panel's four routes carry
     * `storefront_lifecycle` and record the admin who is SIGNED IN. The owner was asked which reading of "every change is
     * permission-gated and audited" they meant and chose the wider one: every route, the console included.
     *
     * So the command now asks for an employee -- but only while `gcc.storefronts.lifecycle.console_requires_an_employee` is on, and it
     * ships OFF. That is not a default waiting to be tidied up: turning it on takes the step away from an operator who holds a shell and
     * nothing else, and on a platform where the shell may be the only way in during an incident that is an operational decision. The code
     * is here and tested in both states; the switch is the owner's.
     *
     * Every case below has its twin in the other state, because a refusal that only happens with the gate open says nothing about the gate
     * unless the same command succeeds with it closed.
     */
    private function theConsoleAsksForAnEmployee(): void
    {
        config(['gcc.storefronts.lifecycle.console_requires_an_employee' => true]);
    }

    /** The admin tables of the panel, with an employee whose role holds the lifecycle permission and one who is suspended. */
    private function theEmployeesOfThePanel(): void
    {
        $this->buildStaffAdminTables();

        DB::table('admin_roles')->insert([
            'id' => 70, 'name' => 'Storefront lifecycle', 'module_access' => json_encode([StorefrontPermissionService::LIFECYCLE]), 'status' => 1,
        ]);
        DB::table('admins')->insert([
            ['id' => self::LIFECYCLE_ADMIN, 'name' => 'Layla Al-Mutairi', 'email' => 'layla@example.test', 'admin_role_id' => 70, 'status' => 1],
            ['id' => self::SUSPENDED_ADMIN, 'name' => 'Suspended One', 'email' => 'suspended@example.test', 'admin_role_id' => 70, 'status' => 0],
        ]);
    }

    public function test_with_the_gate_closed_the_step_is_taken_with_a_typed_name_exactly_as_it_is_today(): void
    {
        $this->meetThePrerequisitesOfKuwait();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--by' => self::PERSON, '--reason' => self::REASON])
            ->assertExitCode(0);

        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());
        $this->assertSame(self::PERSON, app(StorefrontLifecycle::class)->statusOf('KW')['changed_by'], 'the typed name is the person recorded while the gate is closed');
    }

    public function test_with_the_gate_open_a_step_with_no_employee_is_refused_and_nothing_is_recorded(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        // Compared against what the world itself wrote rather than against zero: building the prerequisites and the panel's own tables
        // leaves lines of their own, and what this case is about is that the REFUSED step added none.
        $before = $this->recordedRows();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--by' => self::PERSON, '--reason' => self::REASON])
            ->expectsOutputToContain('Say which employee is making this change')
            ->assertExitCode(1);

        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf(), 'a market was marked ready by a name typed into a shell');
        $this->assertSame($before, $this->recordedRows(), 'and nothing was recorded, because nothing happened');
    }

    public function test_with_the_gate_open_an_employee_who_holds_the_permission_takes_the_step_and_is_the_person_recorded(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        $this->artisan('gcc:storefront:state', [
            'country' => 'KW', 'action' => 'ready', '--as' => (string) self::LIFECYCLE_ADMIN,
            '--by' => 'The owner of the company', '--reason' => self::REASON,
        ])->assertExitCode(0);

        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());
        $this->assertSame(
            'Layla Al-Mutairi (admin ' . self::LIFECYCLE_ADMIN . ')',
            app(StorefrontLifecycle::class)->statusOf('KW')['changed_by'],
            'the person recorded is the employee, and the typed --by is ignored exactly as the form\'s typed name is',
        );
    }

    public function test_an_employee_may_be_named_by_e_mail_as_well_as_by_id(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--as' => 'layla@example.test', '--reason' => self::REASON])
            ->assertExitCode(0);

        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());
    }

    public function test_an_employee_whose_role_does_not_hold_the_permission_is_refused(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        $before = $this->recordedRows();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--as' => (string) self::CATALOG_ADMIN, '--reason' => self::REASON])
            ->expectsOutputToContain('does not hold the ' . StorefrontPermissionService::LIFECYCLE . ' permission')
            ->assertExitCode(1);

        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf());
        $this->assertSame($before, $this->recordedRows());
    }

    /** The master admin holds every permission the panel has, which is the panel's own rule and not a second one written here. */
    public function test_the_master_admin_takes_the_step(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--as' => (string) self::MASTER, '--reason' => self::REASON])
            ->assertExitCode(0);

        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());
    }

    public function test_an_employee_who_does_not_exist_is_refused(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--as' => 'nobody@example.test', '--reason' => self::REASON])
            ->expectsOutputToContain('No employee [nobody@example.test]')
            ->assertExitCode(1);

        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf());
    }

    public function test_a_suspended_employee_is_refused_even_though_their_role_holds_the_permission(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        $before = $this->recordedRows();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--as' => (string) self::SUSPENDED_ADMIN, '--reason' => self::REASON])
            ->expectsOutputToContain('is not active')
            ->assertExitCode(1);

        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf());
        $this->assertSame($before, $this->recordedRows());
    }

    /** All four steps, not only the first: a gate on `ready` alone would be the hole this one was opened to close. */
    public function test_the_gate_is_on_every_one_of_the_four_steps(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();
        $as = ['--as' => (string) self::LIFECYCLE_ADMIN, '--reason' => self::REASON];

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready'] + $as)->assertExitCode(0);
        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'activate', '--reference' => self::REFERENCE] + $as)->assertExitCode(0);
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf());

        foreach (
            [
                ['action' => 'activate', '--reference' => self::REFERENCE],
                ['action' => 'pause', '--mode' => StorefrontLifecycle::BROWSE_ONLY],
                ['action' => 'resume'],
            ] as $step
        ) {
            $this->artisan('gcc:storefront:state', ['country' => 'KW', '--reason' => self::REASON] + $step)
                ->expectsOutputToContain('Say which employee is making this change')
                ->assertExitCode(1);
        }

        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf(), 'a step was taken with no employee named');
    }

    /**
     * And the AUDIT LINE names the employee rather than the system, which is what the gate buys beyond the refusal.
     *
     * `AuditLogger::resolveActor()` asks the admin guard first and falls back to `['system', null, 'System']`, so a console change used to
     * be filed as the system's with the typed name kept only as context. Signing the named employee in on that guard is what makes the
     * trail say who it was -- and it is the panel's own guard, so the line a console change leaves is the shape a panel change leaves.
     */
    public function test_with_the_gate_open_the_audit_line_names_the_employee_rather_than_the_system(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--as' => (string) self::LIFECYCLE_ADMIN, '--reason' => self::REASON])
            ->assertExitCode(0);

        $line = DB::table('audit_logs')->where('action', 'storefront.lifecycle.ready')->first();

        $this->assertNotNull($line, 'the step was taken and left no audit line');
        $this->assertSame(
            ['admin', self::LIFECYCLE_ADMIN, 'Layla Al-Mutairi'],
            [$line->actor_type, (int) $line->actor_id, $line->actor_name],
            'a console change is still filed as the system doing it, so the trail cannot say who took the step',
        );
    }

    /** With the gate CLOSED it still says the system, which is today's behaviour and is what the switch leaves alone. */
    public function test_with_the_gate_closed_the_audit_line_still_says_the_system(): void
    {
        $this->meetThePrerequisitesOfKuwait();

        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--by' => self::PERSON, '--reason' => self::REASON])
            ->assertExitCode(0);

        $line = DB::table('audit_logs')->where('action', 'storefront.lifecycle.ready')->first();

        $this->assertSame('system', $line->actor_type);
        $this->assertSame(self::PERSON, json_decode((string) $line->context, true)['by'] ?? null, 'and the typed name is kept as context');
    }

    /** And `status` is never gated, either way: it reads and writes nothing, and an operator who cannot read it cannot fix anything. */
    public function test_status_is_not_gated_even_with_the_gate_open(): void
    {
        $this->theConsoleAsksForAnEmployee();
        $this->theEmployeesOfThePanel();

        $this->artisan('gcc:storefront:state', ['country' => 'KW'])
            ->expectsOutputToContain('KW: draft')
            ->assertExitCode(1);
    }
}
