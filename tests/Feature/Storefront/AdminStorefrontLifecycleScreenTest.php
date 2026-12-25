<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * I2-11: the screen where a storefront is marked ready, activated, paused and resumed. The routes, the role check, the requests and the templates are the real ones. What is pinned: who
 * may open it and who may change a storefront (the permission of the role, and no other), that the person of every change is the admin who is signed in and never a name typed in,
 * that every step is the service's step (the same refusals in the service's words, the same audit line), and what the page shows about each storefront.
 */
class AdminStorefrontLifecycleScreenTest extends AdminStorefrontScreenTestCase
{
    private const REASON = 'Decision of the launch meeting';

    private const REFERENCE = 'Minutes of the launch meeting, 2026-11-17';

    private function lifecycle(): StorefrontLifecycle
    {
        return app(StorefrontLifecycle::class);
    }

    private function stateOf(string $country = 'KW'): string
    {
        return $this->lifecycle()->statusOf($country)['state'];
    }

    private function anActiveStorefront(string $country = 'KW'): void
    {
        $this->meetThePrerequisitesOf($country);
        $this->lifecycle()->markReady(country: $country, by: 'The head of the market', reason: self::REASON);
        $this->lifecycle()->activate(country: $country, by: 'The head of the market', reference: self::REFERENCE, reason: self::REASON);
    }

    /** @return array<string, array{int}> */
    public static function adminsWhoHoldNoStorefrontPermission(): array
    {
        return ['a role that holds another module' => [self::CATALOG_ADMIN], 'a role that holds all three but is switched off' => [self::ADMIN_OF_A_SWITCHED_OFF_ROLE]];
    }

    // ---- who may open the page and who may change a storefront ------------------------------------------------------------------------------

    #[DataProvider('adminsWhoHoldNoStorefrontPermission')]
    public function test_an_admin_without_a_storefront_permission_cannot_open_the_page_or_change_a_storefront(int $admin): void
    {
        $this->meetThePrerequisitesOf();
        $linesBefore = DB::table('audit_logs')->count();
        $this->signInAs($admin);

        $this->get(route('admin.storefronts.index'))->assertRedirect(route('admin.dashboard.index'));
        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => self::REASON])->assertRedirect(route('admin.dashboard.index'));

        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf());
        $this->assertSame($linesBefore, DB::table('audit_logs')->count());
    }

    public function test_the_master_admin_and_a_role_that_holds_the_lifecycle_permission_open_the_page_and_every_configured_storefront_is_on_it(): void
    {
        foreach ([self::MASTER, self::LIFECYCLE_ADMIN] as $admin) {
            $this->signInAs($admin);
            $html = $this->get(route('admin.storefronts.index'))->assertOk()->getContent();

            foreach (['SA', 'AE', 'KW', 'QA', 'BH', 'OM'] as $country) {
                $this->assertStringContainsString('data-storefront="' . $country . '"', $html, "{$country} is on the page of admin {$admin}");
            }
        }
    }

    public function test_a_role_that_only_writes_legal_texts_can_read_the_page_but_is_offered_no_step_and_cannot_take_one(): void
    {
        $this->meetThePrerequisitesOf();
        $this->signInAs(self::LEGAL_WRITER);

        $html = $this->get(route('admin.storefronts.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('storefronts/KW/ready', $html);
        $this->assertStringContainsString(route('admin.storefronts.legal-texts.index', 'KW'), $html, 'the way to the legal texts is there');

        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => self::REASON])->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf());
    }

    public function test_a_role_that_holds_only_the_lifecycle_permission_is_offered_the_step_and_not_the_legal_texts(): void
    {
        $this->meetThePrerequisitesOf();
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $html = $this->get(route('admin.storefronts.index'))->assertOk()->getContent();

        $this->assertStringContainsString(route('admin.storefronts.ready', 'KW'), $html);
        $this->assertStringNotContainsString(route('admin.storefronts.legal-texts.index', 'KW'), $html);
        $this->get(route('admin.storefronts.legal-texts.index', 'KW'))->assertRedirect(route('admin.dashboard.index'));
    }

    // ---- what the page shows ----------------------------------------------------------------------------------------------------------------

    public function test_a_storefront_that_is_not_ready_shows_which_prerequisite_is_unmet_and_offers_no_ready_step(): void
    {
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $html = $this->get(route('admin.storefronts.index'))->assertOk()->getContent();

        $kuwait = $this->cardOf($html, 'KW');
        $this->assertStringContainsString('data-prerequisite="legal_texts" data-met="no"', $kuwait);
        $this->assertStringContainsString('data-prerequisite="tax" data-met="no"', $kuwait);
        $this->assertStringNotContainsString(route('admin.storefronts.ready', 'KW'), $kuwait, 'a draft with something unmet is not offered the step');
    }

    public function test_a_prerequisite_the_page_does_not_know_is_shown_by_its_name_and_blocks_the_ready_step(): void
    {
        $html = view('admin-views.storefronts.partials._storefront-card', [
            'storefront' => ['country' => 'KW', 'currency' => 'KWD', 'is_default' => false, 'is_where_the_platform_started' => false, 'is_reachable' => true, 'status' => $this->lifecycle()->statusOf('KW'), 'unmet' => ['company']],
            'modes' => StorefrontLifecycle::MODES,
            'canChangeTheLifecycle' => true,
            'canOpenTheLegalTexts' => true,
        ])->render();

        $this->assertStringContainsString('data-prerequisite="company" data-met="no"', $html, 'a later pull request adds a prerequisite, and the page must say what blocks a storefront');
        $this->assertStringContainsString('data-prerequisite="legal_texts" data-met="yes"', $html);
        $this->assertStringNotContainsString(route('admin.storefronts.ready', 'KW'), $html);
    }

    public function test_a_storefront_with_everything_it_needs_is_offered_the_ready_step(): void
    {
        $this->meetThePrerequisitesOf();
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $kuwait = $this->cardOf($this->get(route('admin.storefronts.index'))->getContent(), 'KW');

        $this->assertStringContainsString('data-prerequisite="legal_texts" data-met="yes"', $kuwait);
        $this->assertStringContainsString(route('admin.storefronts.ready', 'KW'), $kuwait);
    }

    public function test_the_page_says_when_storefronts_are_switched_off_and_still_works(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        $this->meetThePrerequisitesOf();

        $this->get(route('admin.storefronts.index'))->assertOk()->assertSee('GCC_STOREFRONTS_ENABLED');
        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => self::REASON]);

        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf(), 'a storefront is prepared before it is switched on');
    }

    public function test_the_default_storefront_is_active_and_can_only_be_paused_browse_only(): void
    {
        $sa = $this->cardOf($this->get(route('admin.storefronts.index'))->getContent(), 'SA');

        $this->assertStringContainsString('data-state="active"', $sa);
        $this->assertStringContainsString('value="browse_only"', $sa);
        $this->assertStringNotContainsString('value="maintenance"', $sa);
        $this->assertStringNotContainsString('value="redirect"', $sa);

        $this->post(route('admin.storefronts.pause', 'SA'), ['mode' => 'maintenance', 'reason' => self::REASON]);

        $this->assertToastContains('would strand its own visitors');
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf('SA'));
    }

    // ---- the steps --------------------------------------------------------------------------------------------------------------------------

    public function test_every_step_of_the_lifecycle_is_taken_through_the_screen_and_audited_with_the_admin_who_is_signed_in(): void
    {
        $this->meetThePrerequisitesOf();
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => self::REASON])->assertRedirect();
        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());

        $this->post(route('admin.storefronts.activate', 'KW'), ['reason' => self::REASON, 'reference' => self::REFERENCE])->assertRedirect();
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf());

        $this->post(route('admin.storefronts.pause', 'KW'), ['mode' => 'maintenance', 'reason' => 'The stock count', 'message' => 'Back after the count.', 'until' => now('UTC')->addDay()->format('Y-m-d H:i')])->assertRedirect();
        $status = $this->lifecycle()->statusOf('KW');
        $this->assertSame([StorefrontLifecycle::PAUSED, StorefrontLifecycle::MAINTENANCE, 'Back after the count.'], [$status['state'], $status['mode'], $status['message']]);

        $page = $this->get(route('admin.storefronts.index'))->getContent();
        $this->assertStringContainsString('Back after the count.', $page);
        $this->assertStringContainsString(route('admin.storefronts.resume', 'KW'), $page);

        $this->post(route('admin.storefronts.resume', 'KW'), ['reason' => 'The count is done'])->assertRedirect();
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf());

        foreach (['ready', 'activated', 'paused', 'resumed'] as $step) {
            $lines = $this->auditLines('storefront.lifecycle.' . $step);
            $this->assertCount(1, $lines, "one audit line for {$step}");
            $this->assertSame([self::LIFECYCLE_ADMIN, 'Lifecycle admin', 'admin'], [(int) $lines[0]->actor_id, $lines[0]->actor_name, $lines[0]->actor_type], "{$step} names the admin who took it");
        }
    }

    /**
     * Pause and resume refused to a role without the permission, which no test did.
     *
     * The card's own measurement said why this had to be written: with the permission middleware taken off those two routes, all 80 tests
     * of the four screen classes stayed green and a catalog-only admin then paused and resumed a storefront. The middleware was there and
     * nothing held it there. A criterion that reads "every change is permission-gated" cannot rest on two of its four steps.
     *
     * Both steps are driven from the state that makes them REAL: pause from an active storefront, resume from a paused one. A refusal of a
     * step that could not have been taken anyway proves nothing about the permission.
     */
    #[DataProvider('adminsWhoHoldNoStorefrontPermission')]
    public function test_an_admin_without_a_storefront_permission_cannot_pause_a_storefront(int $admin): void
    {
        $this->anActiveStorefront();
        $linesBefore = DB::table('audit_logs')->count();
        $this->signInAs($admin);

        $this->post(route('admin.storefronts.pause', 'KW'), ['mode' => 'browse_only', 'reason' => 'A reason of my own'])
            ->assertRedirect(route('admin.dashboard.index'));

        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf(), 'a market was paused by an employee who may not change its state');
        $this->assertSame($linesBefore, DB::table('audit_logs')->count(), 'and nothing was audited, because nothing should have happened');
    }

    #[DataProvider('adminsWhoHoldNoStorefrontPermission')]
    public function test_an_admin_without_a_storefront_permission_cannot_resume_a_storefront(int $admin): void
    {
        $this->anActiveStorefront();
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the market', reason: self::REASON);
        $linesBefore = DB::table('audit_logs')->count();
        $this->signInAs($admin);

        $this->post(route('admin.storefronts.resume', 'KW'), ['reason' => 'A reason of my own'])
            ->assertRedirect(route('admin.dashboard.index'));

        $this->assertSame(StorefrontLifecycle::PAUSED, $this->stateOf(), 'a paused market was resumed by an employee who may not change its state');
        $this->assertSame($linesBefore, DB::table('audit_logs')->count());
    }

    /** And the twin, so the two refusals above are refusals of the EMPLOYEE and not of the route or the state. */
    public function test_the_role_that_holds_the_permission_pauses_and_resumes_the_same_storefront(): void
    {
        $this->anActiveStorefront();
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $this->post(route('admin.storefronts.pause', 'KW'), ['mode' => 'browse_only', 'reason' => 'The stock count'])->assertRedirect();
        $this->assertSame(StorefrontLifecycle::PAUSED, $this->stateOf());

        $this->post(route('admin.storefronts.resume', 'KW'), ['reason' => 'The count is done'])->assertRedirect();
        $this->assertSame(StorefrontLifecycle::ACTIVE, $this->stateOf());
    }

    /**
     * WHEN a change was made, which the criterion asks for by name ("who, when, from, to, reason") and which nothing asserted.
     *
     * Measured before it was written, the way the card measures: with either `changed_at` or the audit line's `created_at` removed, all 88
     * tests of the five lifecycle classes stayed green. A trail without a time is not a trail -- "who paused this market" is answerable
     * without it, "was it paused before or after the incident" is not.
     *
     * The clock is frozen so the assertion is an equality rather than a window: a case that asserts "within a minute of now" passes on a
     * record whose time is the request's and on one whose time is the row's last touch.
     *
     * The clock is set BEFORE the prerequisites, which is the whole of what this test got wrong when it was written and what CI 717 caught
     * on its first real-engine run. `publishRequiredLegalDocuments` dates its texts RELATIVE to the clock (`effective_from` is
     * `now()->subDay()`), and `StorefrontLegalReadiness` picks the text whose `effective_from` is `<= now()`. Written against the real
     * clock and then read at a frozen moment in the past, the texts are dated in the FUTURE of that moment, no text is effective, and the
     * ready step is refused -- so nothing was recorded and `changed_at` was null. The test said "the record does not say when the market was
     * marked ready", which was true and was not the defect. It was green for whoever ran it before 2026-12-03 09:41 UTC and red after,
     * which is the signature of a clock set after the rows it has to agree with: `Tests\Support\SeedsPlatformMarketData` travels first for
     * this reason. The step is now asserted to have been TAKEN before its time is read, so a refusal reports itself as a refusal.
     */
    public function test_a_change_records_when_it_was_made_on_the_record_and_on_the_audit_line(): void
    {
        $theMoment = CarbonImmutable::parse('2026-12-02 09:41:00', 'UTC');
        $this->travelTo($theMoment);
        $this->meetThePrerequisitesOf();
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => self::REASON])->assertRedirect();

        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf(), 'the ready step was refused, so there is no change whose time could be read: the toasts were ' . $this->toasts());

        // Compared as an INSTANT and not as text: the record writes `CarbonImmutable::now()->toIso8601String()`, which carries the
        // application's own offset (this installation runs at +06:00), so the same moment is spelt two ways. What the criterion asks for is
        // when the change was made.
        $recorded = $this->lifecycle()->statusOf('KW')['changed_at'];
        $this->assertNotNull($recorded, 'the record does not say when the market was marked ready');
        $this->assertTrue(
            CarbonImmutable::parse($recorded)->equalTo($theMoment),
            'the record says ' . $recorded . ' and the change was made at ' . $theMoment->toIso8601String(),
        );
        $line = $this->auditLines('storefront.lifecycle.ready')[0];
        $this->assertSame(
            $theMoment->format('Y-m-d H:i:s'),
            CarbonImmutable::parse($line->created_at)->utc()->format('Y-m-d H:i:s'),
            'the audit line does not say when the change was made',
        );
    }

    /**
     * FROM, TO, REASON and BY on the audit line of every one of the four steps, read at the SCREEN.
     *
     * The card's note was precise about where this stood: "the from and to of the audit line are asserted only at the service, by PR 111's
     * StorefrontLifecycleTest (40 tests, run by the same jobs, not a test of the screen), and its reason and by only on the ready line".
     * A service test cannot say what a REQUEST wrote: the screen is where the reason comes off a form and the person comes off the session,
     * and a controller that dropped either would leave the service's own tests green.
     */
    public function test_every_step_records_what_it_moved_from_and_to_with_its_reason_and_its_person(): void
    {
        $this->meetThePrerequisitesOf();
        $this->signInAs(self::LIFECYCLE_ADMIN);
        $person = 'Lifecycle admin (admin ' . self::LIFECYCLE_ADMIN . ')';

        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => 'The launch meeting decided it'])->assertRedirect();
        $this->post(route('admin.storefronts.activate', 'KW'), ['reason' => 'The board approved it', 'reference' => self::REFERENCE])->assertRedirect();
        $this->post(route('admin.storefronts.pause', 'KW'), ['mode' => 'browse_only', 'reason' => 'The stock count'])->assertRedirect();
        $this->post(route('admin.storefronts.resume', 'KW'), ['reason' => 'The count is done'])->assertRedirect();

        $expected = [
            'ready' => [StorefrontLifecycle::DRAFT, StorefrontLifecycle::READY, 'The launch meeting decided it'],
            'activated' => [StorefrontLifecycle::READY, StorefrontLifecycle::ACTIVE, 'The board approved it'],
            'paused' => [StorefrontLifecycle::ACTIVE, StorefrontLifecycle::PAUSED, 'The stock count'],
            'resumed' => [StorefrontLifecycle::PAUSED, StorefrontLifecycle::ACTIVE, 'The count is done'],
        ];

        foreach ($expected as $step => [$from, $to, $reason]) {
            $context = json_decode((string) $this->auditLines('storefront.lifecycle.' . $step)[0]->context, true);

            $this->assertSame(
                ['from' => $from, 'to' => $to, 'reason' => $reason, 'by' => $person],
                [
                    'from' => $context['from'] ?? null,
                    'to' => $context['to'] ?? null,
                    'reason' => $context['reason'] ?? null,
                    'by' => $context['by'] ?? null,
                ],
                'the ' . $step . ' line does not say what it moved from and to, why, or who did it',
            );
        }

        $this->assertSame(
            self::REFERENCE,
            json_decode((string) $this->auditLines('storefront.lifecycle.activated')[0]->context, true)['reference'] ?? null,
            'activation is the step that asks for a reference, and its line does not carry it',
        );
    }

    public function test_the_person_of_a_change_is_the_signed_in_admin_and_a_name_typed_in_is_ignored(): void
    {
        $this->meetThePrerequisitesOf();
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => self::REASON, 'by' => 'The owner of the company', 'person' => 'The owner of the company', 'changed_by' => 'The owner of the company']);

        $this->assertSame('Lifecycle admin (admin ' . self::LIFECYCLE_ADMIN . ')', $this->lifecycle()->statusOf('KW')['changed_by']);
    }

    public function test_a_refusal_is_shown_in_the_words_of_the_service_and_nothing_is_changed_or_audited(): void
    {
        $this->signInAs(self::LIFECYCLE_ADMIN);

        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => self::REASON])->assertRedirect();

        $this->assertToastContains('KW does not meet what it needs to sell');
        $this->assertSame(StorefrontLifecycle::DRAFT, $this->stateOf());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_a_storefront_that_is_not_configured_is_refused_in_the_words_of_the_service(): void
    {
        $this->post(route('admin.storefronts.ready', 'ZZ'), ['reason' => self::REASON]);

        $this->assertToastContains('ZZ is not a configured storefront.');
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_a_step_that_is_missing_its_words_is_refused_before_it_reaches_the_service(): void
    {
        $this->anActiveStorefront();
        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the market', reason: self::REASON);
        $before = DB::table('audit_logs')->count();

        $this->post(route('admin.storefronts.resume', 'KW'), [])->assertSessionHasErrors('reason');
        $this->post(route('admin.storefronts.pause', 'KW'), ['reason' => self::REASON])->assertSessionHasErrors('mode');
        $this->post(route('admin.storefronts.pause', 'KW'), ['reason' => self::REASON, 'mode' => 'close_everything'])->assertSessionHasErrors('mode');

        $this->assertSame($before, DB::table('audit_logs')->count());
        $this->assertSame(StorefrontLifecycle::PAUSED, $this->stateOf());
    }

    public function test_activating_asks_for_the_reference_and_a_ready_storefront_whose_prerequisite_was_withdrawn_is_refused(): void
    {
        $this->meetThePrerequisitesOf();
        $this->post(route('admin.storefronts.ready', 'KW'), ['reason' => self::REASON]);

        $this->post(route('admin.storefronts.activate', 'KW'), ['reason' => self::REASON])->assertSessionHasErrors('reference');
        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());

        DB::table('storefront_legal_documents')->where('country_code', 'KW')->delete();
        $this->post(route('admin.storefronts.activate', 'KW'), ['reason' => self::REASON, 'reference' => self::REFERENCE]);

        $this->assertToastContains('does not meet what it needs to sell');
        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf());
    }

    public function test_the_words_a_person_typed_are_shown_escaped(): void
    {
        $this->anActiveStorefront();
        $this->post(route('admin.storefronts.pause', 'KW'), ['mode' => 'browse_only', 'reason' => '<script>alert(1)</script>', 'message' => '<img src=x onerror=alert(2)>']);

        $html = $this->get(route('admin.storefronts.index'))->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(2)>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_the_permission_keys_are_the_four_the_role_form_offers(): void
    {
        $this->assertSame(
            [
                StorefrontPermissionService::LIFECYCLE,
                StorefrontPermissionService::LEGAL_WRITE,
                StorefrontPermissionService::LEGAL_APPROVE,
                // I2-17: moving the platform's default storefront, which is its own permission because it changes which market every
                // visitor who names none is served, not the state of one market.
                StorefrontPermissionService::DEFAULT_STOREFRONT,
            ],
            array_keys(StorefrontPermissionService::all()),
        );

        $this->signInAs(self::CATALOG_ADMIN);
        $this->assertFalse(StorefrontPermissionService::canOpenTheScreens());
        $this->signInAs(self::LEGAL_APPROVER);
        $this->assertTrue(StorefrontPermissionService::canOpenTheScreens());
    }

    /** The markup of the card of one storefront. */
    private function cardOf(string $html, string $country): string
    {
        $start = strpos($html, 'data-storefront="' . $country . '"');
        $this->assertNotFalse($start, "{$country} is on the page");
        $next = strpos($html, 'data-storefront="', $start + 10);

        return substr($html, $start, $next === false ? null : $next - $start);
    }
}
