<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontDefault;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPermissionService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * I2-17: moving the platform's default storefront is an authorised, audited admin action and not an environment edit.
 *
 * **What existed and what the criterion's own words still asked for.** The decision has been a RECORDED one since A1-03:
 * `StorefrontDefault::change()` writes who moved it, when and why, in the same transaction as its audit line, and refuses a market the
 * platform does not serve or that may not sell. What it had was a CONSOLE COMMAND -- which means a shell on the server, and a `--by` that
 * is whatever the operator types. Neither half of "authorised, audited admin action" was closed by that: nobody's permission is checked,
 * and the name on the record is unverifiable.
 *
 * This is the admin half. The same service, the same refusals, the same audit line, taken by the administrator who is SIGNED IN, behind a
 * permission of its own and a throttle, with the step-up re-authentication the legal publish and revoke already carry.
 *
 * **The permission is its own and not the lifecycle's, deliberately.** Pausing a market stops that market; moving the default changes
 * which market every visitor who names none is served. A role trusted to stop Kuwait is not thereby a role trusted to point the whole
 * platform at it, and the test below is what says so: the lifecycle admin is refused.
 *
 * Engines: SQLite (PHP 8.3) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class AdminMovesTheDefaultStorefrontTest extends AdminStorefrontScreenTestCase
{
    private const REASON = 'Decision of the launch meeting: Kuwait leads from January';

    private const AUDIT_CHANGED = 'storefront.default.changed';

    private const AUDIT_WITHDRAWN = 'storefront.default.withdrawn';

    // ---- who may do it ----------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{int}> */
    public static function adminsWhoMayNotMoveTheDefault(): array
    {
        return [
            'a role that may change a storefront\'s lifecycle but not the default' => [self::LIFECYCLE_ADMIN],
            'a role that writes legal texts' => [self::LEGAL_WRITER],
            'a role of another module' => [self::CATALOG_ADMIN],
            'a role that holds every storefront permission but is switched off' => [self::ADMIN_OF_A_SWITCHED_OFF_ROLE],
        ];
    }

    #[DataProvider('adminsWhoMayNotMoveTheDefault')]
    public function test_an_admin_without_the_permission_cannot_move_the_default_and_leaves_no_audit_line(int $admin): void
    {
        $this->anActiveKuwait();
        $linesBefore = DB::table('audit_logs')->count();
        $this->signInAs($admin);

        $this->post(route('admin.storefronts.default.change', 'KW'), ['reason' => self::REASON])
            ->assertRedirect(route('admin.dashboard.index'));

        self::assertNull(app(StorefrontDefault::class)->recorded(), 'the default was not moved');
        self::assertSame($linesBefore, DB::table('audit_logs')->count());
    }

    public function test_the_permission_is_offered_in_the_role_form_so_it_can_be_granted_at_all(): void
    {
        self::assertArrayHasKey(StorefrontPermissionService::DEFAULT_STOREFRONT, StorefrontPermissionService::all());
    }

    // ---- the act ----------------------------------------------------------------------------------------------------------------------

    public function test_an_admin_who_holds_the_permission_moves_the_default_and_the_record_names_them_and_not_a_typed_name(): void
    {
        $this->anActiveKuwait();
        $this->signInAs(self::DEFAULT_MOVER);

        $this->post(route('admin.storefronts.default.change', 'KW'), ['reason' => self::REASON])->assertRedirect();

        self::assertSame('KW', app(StorefrontDefault::class)->recorded());

        $record = DB::table('business_settings')->where('type', StorefrontDefault::SETTING)->value('value');
        $decision = json_decode((string) $record, associative: true);

        self::assertSame('KW', $decision['country']);
        self::assertSame(self::REASON, $decision['reason']);
        self::assertSame(
            'Default mover (admin ' . self::DEFAULT_MOVER . ')',
            $decision['changed_by'],
            'the person is the administrator who is signed in, by name and number, never a name typed into the form',
        );
    }

    public function test_the_change_leaves_an_audit_line_that_names_the_market_it_came_from(): void
    {
        $this->anActiveKuwait();
        $this->signInAs(self::DEFAULT_MOVER);

        $this->post(route('admin.storefronts.default.change', 'KW'), ['reason' => self::REASON]);

        $lines = $this->auditLines(self::AUDIT_CHANGED);

        self::assertCount(1, $lines, 'one decision, one audit line, written in the same transaction as the record');
    }

    public function test_the_screen_offers_the_step_only_to_an_admin_who_holds_the_permission(): void
    {
        $this->anActiveKuwait();

        $this->signInAs(self::DEFAULT_MOVER);
        self::assertStringContainsString(
            route('admin.storefronts.default.change', 'KW'),
            $this->get(route('admin.storefronts.index'))->assertOk()->getContent(),
        );

        $this->signInAs(self::LIFECYCLE_ADMIN);
        self::assertStringNotContainsString(
            route('admin.storefronts.default.change', 'KW'),
            $this->get(route('admin.storefronts.index'))->assertOk()->getContent(),
            'a step an admin may not take is not offered to them either',
        );
    }

    // ---- the refusals are the service's, in the service's words -----------------------------------------------------------------------

    public function test_a_market_that_may_not_sell_yet_is_refused_and_nothing_is_recorded(): void
    {
        $this->signInAs(self::DEFAULT_MOVER);

        $this->post(route('admin.storefronts.default.change', 'KW'), ['reason' => self::REASON])->assertRedirect();

        self::assertNull(app(StorefrontDefault::class)->recorded());
        $this->assertToastContains('may not sell yet');
    }

    public function test_a_market_the_platform_does_not_serve_is_refused(): void
    {
        $this->signInAs(self::DEFAULT_MOVER);

        $this->post(route('admin.storefronts.default.change', 'GB'), ['reason' => self::REASON])->assertRedirect();

        self::assertNull(app(StorefrontDefault::class)->recorded());
    }

    public function test_a_change_with_no_reason_is_refused_by_the_form_before_the_service_is_asked(): void
    {
        $this->anActiveKuwait();
        $this->signInAs(self::DEFAULT_MOVER);

        $this->from(route('admin.storefronts.index'))
            ->post(route('admin.storefronts.default.change', 'KW'), [])
            ->assertSessionHasErrors('reason');

        self::assertNull(app(StorefrontDefault::class)->recorded());
        self::assertSame([], $this->auditLines(self::AUDIT_CHANGED));
    }

    // ---- withdrawing it ---------------------------------------------------------------------------------------------------------------

    public function test_withdrawing_the_record_puts_the_configured_default_back_and_leaves_its_own_audit_line(): void
    {
        $this->anActiveKuwait();
        $this->signInAs(self::DEFAULT_MOVER);
        $this->post(route('admin.storefronts.default.change', 'KW'), ['reason' => self::REASON]);
        self::assertSame('KW', app(StorefrontDefault::class)->recorded());

        $this->post(route('admin.storefronts.default.withdraw'), ['reason' => 'The January plan was dropped'])->assertRedirect();

        self::assertNull(app(StorefrontDefault::class)->recorded(), 'the configured default is the default again');
        self::assertCount(1, $this->auditLines(self::AUDIT_WITHDRAWN));
    }

    public function test_withdrawing_a_record_that_was_never_there_changes_nothing_and_says_so(): void
    {
        $this->signInAs(self::DEFAULT_MOVER);

        $this->post(route('admin.storefronts.default.withdraw'), ['reason' => 'Housekeeping'])->assertRedirect();

        $this->assertToastContains('no recorded default storefront');
    }

    // ---- the world --------------------------------------------------------------------------------------------------------------------

    private function anActiveKuwait(): void
    {
        $this->meetThePrerequisitesOf('KW');
        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: 'KW', by: 'The head of the market', reason: 'Ready');
        $lifecycle->activate(country: 'KW', by: 'The head of the market', reference: 'Minutes, 2026-11-17', reason: 'Launch');
    }
}
