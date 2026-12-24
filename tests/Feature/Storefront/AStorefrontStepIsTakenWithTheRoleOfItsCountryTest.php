<?php

namespace Tests\Feature\Storefront;

use App\Models\StorefrontLegalDocument;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontDefault;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontCatalog;

/**
 * A step on a storefront is taken with the role the employee holds in ITS country (GCC-14, g:254).
 *
 * The storefront screens name their storefront in the address, or name a legal text that belongs to one, so there is always a country to ask. The one step that
 * is about no storefront in particular, moving the platform's default, needs the permission in every country the employee holds.
 *
 * The employee holds all four storefront permissions by their own role. Kuwait's row names the role of the lifecycle, the one of the Emirates the role that
 * writes legal texts, and Saudi Arabia's names none, so their own role answers there. They hold nothing in Qatar, Bahrain and Oman.
 */
class AStorefrontStepIsTakenWithTheRoleOfItsCountryTest extends AdminStorefrontScreenTestCase
{
    use BuildsStaffScopeWorld;
    use BuildsStorefrontCatalog;

    private const EMPLOYEE = 30;

    private const ROLE_OF_EVERYTHING = 30;

    private const LIFECYCLE_ROLE = 11;

    private const LEGAL_WRITER_ROLE = 12;

    private const REASON = 'Decision of the launch meeting';

    protected function setUp(): void
    {
        parent::setUp();

        // The staff scope applies only where products carry their country, as every server that has run its migrations does.
        $this->buildStorefrontCatalogTables();
        $this->runStorefrontCountryMigration();
        StorefrontCatalog::flush();
        $this->runStaffScopeMigration();
        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: array_keys(StorefrontPermissionService::all()));
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: self::LIFECYCLE_ROLE);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'AE', roleId: self::LEGAL_WRITER_ROLE);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: null);
        $this->switchCountryRolesOn();
        $this->signInAs(self::EMPLOYEE);
    }

    protected function tearDown(): void
    {
        $this->rollBackStaffScopeMigration();

        parent::tearDown();
    }

    public function test_the_list_shows_the_storefronts_the_employee_holds_a_permission_for_and_offers_each_its_own_steps(): void
    {
        $this->meetThePrerequisitesOf('KW');
        $this->meetThePrerequisitesOf('AE');

        $page = $this->get(route('admin.storefronts.index'))->assertOk()->getContent();

        $this->assertSame(['AE', 'KW', 'SA'], $this->storefrontsOn($page));
        $this->assertStringContainsString(route('admin.storefronts.ready', 'KW'), $page);
        $this->assertStringNotContainsString(route('admin.storefronts.ready', 'AE'), $page, 'the lifecycle is not theirs in the Emirates');
        $this->assertStringContainsString(route('admin.storefronts.legal-texts.index', 'AE'), $page);
        $this->assertStringNotContainsString(route('admin.storefronts.legal-texts.index', 'KW'), $page, 'and the legal texts are not theirs in Kuwait');
        $this->assertStringContainsString(route('admin.storefronts.pause', 'SA'), $page, 'their own role answers for Saudi Arabia');
    }

    public function test_a_step_of_the_lifecycle_is_taken_where_the_role_of_the_country_holds_it_and_nowhere_else(): void
    {
        foreach (['KW', 'AE', 'QA'] as $country) {
            $this->meetThePrerequisitesOf($country);
        }

        $this->markReady('AE')->assertRedirect(route('admin.dashboard.index'));
        $this->markReady('QA')->assertRedirect(route('admin.dashboard.index'));
        $this->markReady('kw')->assertRedirect(route('admin.storefronts.index'));

        $this->assertSame(
            [StorefrontLifecycle::DRAFT, StorefrontLifecycle::DRAFT, StorefrontLifecycle::READY],
            [$this->stateOf('AE'), $this->stateOf('QA'), $this->stateOf('KW')],
        );
    }

    public function test_a_legal_text_is_judged_by_the_country_it_belongs_to(): void
    {
        foreach (['KW', 'AE'] as $country) {
            $this->publishRequiredLegalDocuments(country: $country);
        }
        [$kuwaiti, $emirati] = [$this->aTextOf('KW'), $this->aTextOf('AE')];
        $texts = StorefrontLegalDocument::query()->count();

        $this->get(route('admin.storefronts.legal-texts.index', 'KW'))->assertRedirect(route('admin.dashboard.index'));
        $this->post(route('admin.storefronts.legal-texts.new-version', $kuwaiti))->assertRedirect(route('admin.dashboard.index'));
        $this->post(route('admin.storefronts.legal-texts.revoke', $emirati), ['reason' => self::REASON])->assertRedirect(route('admin.dashboard.index'));
        $this->post(route('admin.storefronts.legal-texts.new-version', 999999))->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame($texts, StorefrontLegalDocument::query()->count(), 'a writer of the Emirates writes nothing in Kuwait, and approves nothing at home');

        $this->get(route('admin.storefronts.legal-texts.index', 'AE'))->assertOk()
            ->assertSee(route('admin.storefronts.legal-texts.new-version', $emirati), false)
            ->assertDontSee(route('admin.storefronts.legal-texts.revoke', $emirati), false);
        $this->from(route('admin.storefronts.index'))->post(route('admin.storefronts.legal-texts.new-version', $emirati))
            ->assertRedirect(route('admin.storefronts.index'));
        $this->assertSame([$texts + 1, 'AE'], [StorefrontLegalDocument::query()->count(), StorefrontLegalDocument::query()->latest('id')->value('country_code')]);
    }

    public function test_the_default_storefront_is_moved_only_with_the_permission_in_every_country(): void
    {
        $this->anActiveKuwait();

        $this->assertStringNotContainsString(route('admin.storefronts.default.change', 'KW'), $this->get(route('admin.storefronts.index'))->getContent());
        $this->moveTheDefaultToKuwait()->assertRedirect(route('admin.dashboard.index'));
        $this->assertNull(app(StorefrontDefault::class)->recorded());

        DB::table(StaffCountryScope::TABLE)->update([StaffCountryScope::ROLE => self::ROLE_OF_EVERYTHING]);
        $this->moveTheDefaultToKuwait()->assertRedirect(route('admin.storefronts.index'));
        $this->assertNotNull(app(StorefrontDefault::class)->recorded());
    }

    public function test_the_console_asks_for_the_same_role_of_the_country_when_it_asks_for_an_employee(): void
    {
        config(['gcc.storefronts.lifecycle.console_requires_an_employee' => true]);
        foreach (['KW', 'AE'] as $country) {
            $this->meetThePrerequisitesOf($country);
        }

        $this->artisan('gcc:storefront:state', ['country' => 'AE', 'action' => 'ready', '--as' => (string) self::EMPLOYEE, '--reason' => self::REASON])
            ->expectsOutputToContain('does not hold the ' . StorefrontPermissionService::LIFECYCLE . ' permission')->assertExitCode(1);
        $this->artisan('gcc:storefront:state', ['country' => 'KW', 'action' => 'ready', '--as' => (string) self::EMPLOYEE, '--reason' => self::REASON])->assertExitCode(0);

        $this->assertSame([StorefrontLifecycle::DRAFT, StorefrontLifecycle::READY], [$this->stateOf('AE'), $this->stateOf('KW')]);
    }

    /** What every storefront screen answers this employee today: the countries of their rows have never been asked about here. */
    public function test_with_the_setting_off_their_own_role_answers_for_every_storefront(): void
    {
        config([StaffCountryScope::COUNTRY_ROLES => false]);
        $this->meetThePrerequisitesOf('AE');

        $this->assertSame(['AE', 'BH', 'KW', 'OM', 'QA', 'SA'], $this->storefrontsOn($this->get(route('admin.storefronts.index'))->assertOk()->getContent()));
        $this->get(route('admin.storefronts.legal-texts.index', 'KW'))->assertOk();
        $this->markReady('AE')->assertRedirect(route('admin.storefronts.index'));
        $this->assertSame(StorefrontLifecycle::READY, $this->stateOf('AE'));
    }

    private function markReady(string $country): TestResponse
    {
        return $this->from(route('admin.storefronts.index'))->post(route('admin.storefronts.ready', $country), ['reason' => self::REASON]);
    }

    private function moveTheDefaultToKuwait(): TestResponse
    {
        return $this->from(route('admin.storefronts.index'))->post(route('admin.storefronts.default.change', 'KW'), ['reason' => self::REASON]);
    }

    /** @return list<string> */
    private function storefrontsOn(string $page): array
    {
        preg_match_all('/data-storefront="([A-Z]{2})"/', $page, $shown);
        sort($shown[1]);

        return $shown[1];
    }

    private function aTextOf(string $country): int
    {
        return (int) StorefrontLegalDocument::query()->where(['country_code' => $country, 'document_type' => 'terms', 'locale' => 'en'])->value('id');
    }

    private function stateOf(string $country): string
    {
        return app(StorefrontLifecycle::class)->statusOf($country)['state'];
    }

    private function anActiveKuwait(): void
    {
        $this->meetThePrerequisitesOf('KW');
        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: 'KW', by: 'The head of the market', reason: self::REASON);
        $lifecycle->activate(country: 'KW', by: 'The head of the market', reference: 'Minutes, 2026-11-17', reason: self::REASON);
    }
}
