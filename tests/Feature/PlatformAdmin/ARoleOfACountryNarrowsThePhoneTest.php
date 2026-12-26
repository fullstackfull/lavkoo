<?php

namespace Tests\Feature\PlatformAdmin;

use App\Services\AuditLogger;
use App\Services\PlatformAdmin\Management\PlatformBanners;
use App\Services\PlatformAdmin\Management\PlatformOffers;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\Management\PlatformProductSets;
use App\Services\PlatformAdmin\Management\PlatformThemePublications;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ThemePermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * An employee whose countries name roles of their own (gcc.staff.country_roles) does from the phone, in each market, what the role of THAT market allows (F-048):
 * a theme asks the role of the market it is of, and a row several markets share asks the role of each of them.
 */
class ARoleOfACountryNarrowsThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private const EVERY_MODULE = 61;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        foreach (['2026_12_29_100100_add_grant_trail_to_admin_country_scopes', '2027_02_21_140700_let_a_staff_country_scope_name_a_role'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        AuditLogger::forget();
        StaffCountryScope::forgetTheSchema();
        config(['gcc.staff.country_scopes' => true, StaffCountryScope::COUNTRY_ROLES => true]);
        $this->role(id: self::EVERY_MODULE, modules: [PlatformPanelHand::MARKETING, PlatformPanelHand::ORDERS, PlatformPanelHand::THEMES, ThemePermissionService::PUBLISH]);
    }

    protected function tearDown(): void
    {
        StaffCountryScope::forgetTheSchema();

        parent::tearDown();
    }

    public function test_a_theme_is_published_with_the_role_of_its_own_market(): void
    {
        $publishesOnlyElsewhere = $this->employee(['SA' => [PlatformPanelHand::THEMES, ThemePermissionService::PUBLISH], self::MANAGED_MARKET => [PlatformPanelHand::THEMES]]);
        $publishesHere = $this->employee(['SA' => [PlatformPanelHand::THEMES], self::MANAGED_MARKET => [PlatformPanelHand::THEMES, ThemePermissionService::PUBLISH]]);

        $this->perform(act: 'theme_publication.publish', token: $publishesOnlyElsewhere)->assertForbidden()->assertJsonPath('errors.0.code', 'panel_permission_missing');
        $this->assertNotSame($this->draft->id, $this->publishedVersion());
        $this->perform(act: 'theme_publication.publish', token: $publishesHere)->assertOk()->assertJsonPath('data.live.web.id', $this->draft->id);
    }

    /** @return array<string, array{0: string}> */
    public static function actsOnTheDraftOfATheme(): array
    {
        $acts = ['theme_versions.keep', 'theme_versions.restore', 'theme_draft.start', 'theme_draft.step', 'theme_draft.order', 'theme_starts.begin', 'theme_section.words', 'theme_pictures.keep', 'theme_look.write'];

        return array_combine($acts, array_map(static fn (string $act): array => [$act], $acts));
    }

    #[DataProvider('actsOnTheDraftOfATheme')]
    public function test_a_theme_is_worked_on_by_an_employee_whose_role_in_the_default_market_has_no_themes(string $act): void
    {
        $this->prepareFor(act: $act);

        $this->perform(act: $act, token: $this->employee(['SA' => [PlatformPanelHand::ORDERS], self::MANAGED_MARKET => [PlatformPanelHand::THEMES]]))->assertOk();
    }

    public function test_an_offer_is_changed_by_an_employee_whose_role_holds_the_marketing_of_every_market_it_runs_in(): void
    {
        $this->giveOffer(id: 91, markets: [self::MANAGED_MARKET, 'SA'], products: [self::OWN_PRODUCT], isOn: true);
        $ofOne = $this->employee(['SA' => [PlatformPanelHand::ORDERS], self::MANAGED_MARKET => [PlatformPanelHand::MARKETING]]);
        $ofBoth = $this->employee(['SA' => [PlatformPanelHand::MARKETING], self::MANAGED_MARKET => [PlatformPanelHand::MARKETING]]);
        $remove = ['remove' => [self::OWN_PRODUCT]];

        $this->read(token: $ofOne, path: 'offers/91')->assertOk()->assertJsonPath('data.may_change', false);
        $this->send(token: $ofOne, path: 'offers/91/products', body: $remove)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformOffers::ALSO_ELSEWHERE);
        $this->perform(act: 'offers.switch', token: $ofOne)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformOffers::REPLACES_ANOTHER);

        $this->read(token: $ofBoth, path: 'offers/91')->assertOk()->assertJsonPath('data.may_change', true);
        $this->send(token: $ofBoth, path: 'offers/91/products', body: $remove)->assertOk()->assertJsonPath('data.products_count', 0);
    }

    public function test_a_banner_is_changed_by_an_employee_whose_role_holds_the_marketing_of_every_market_it_runs_in(): void
    {
        $this->giveBanner(id: 71, markets: [self::MANAGED_MARKET, 'SA']);
        $ofOne = $this->employee(['SA' => [PlatformPanelHand::ORDERS], self::MANAGED_MARKET => [PlatformPanelHand::MARKETING]]);
        $ofBoth = $this->employee(['SA' => [PlatformPanelHand::MARKETING], self::MANAGED_MARKET => [PlatformPanelHand::MARKETING]]);

        $this->send(token: $ofOne, path: 'banners/71/words', body: ['title' => 'Better'])->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformBanners::ALSO_ELSEWHERE);
        $this->send(token: $ofBoth, path: 'banners/71/words', body: ['title' => 'Better'])->assertOk()->assertJsonPath('data.may_change', true);
    }

    public function test_a_set_of_products_is_written_by_an_employee_whose_role_holds_the_themes_of_every_market(): void
    {
        $everywhere = array_fill_keys(StorefrontResolver::fromConfig()->configuredCountries(), [PlatformPanelHand::THEMES]);
        $allButOne = $this->employee(['SA' => [PlatformPanelHand::ORDERS]] + $everywhere);

        $this->read(token: $allButOne, path: 'product-sets')->assertOk()->assertJsonPath('data.0.may_change', false);
        $this->perform(act: 'product_sets.switch', token: $allButOne)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformProductSets::OF_EVERY_MARKET);
        $this->perform(act: 'product_sets.switch', token: $this->employee($everywhere))->assertOk()->assertJsonPath('data.state', 'active')->assertJsonPath('data.may_change', true);
    }

    public function test_a_theme_several_markets_are_served_is_published_by_an_employee_who_publishes_in_each_of_them(): void
    {
        $shared = $this->giveTheme(name: 'Saudi look', country: 'SA', active: true);
        $live = $this->givePublishedVersion(theme: $shared, revision: 1, spacerHeight: 10);
        $draft = app(ThemeManager::class)->createDraftFrom(source: $live);
        $publish = fn (string $token): TestResponse => $this->send(token: $token, path: 'theme-publication', body: [
            'draft_id' => $draft->id, 'stamp' => app(ThemeDraftHistory::class)->stampOf(version: $draft), 'seen' => ['web' => $live->id, 'app' => $live->id],
        ], market: 'SA');
        $publishes = [PlatformPanelHand::THEMES, ThemePermissionService::PUBLISH];
        $everywhere = array_fill_keys(StorefrontResolver::fromConfig()->configuredCountries(), $publishes);

        $noThemes = $this->employee(['AE' => [PlatformPanelHand::ORDERS]] + $everywhere);
        $this->read(token: $noThemes, path: 'theme-publication', query: ['market' => 'SA'])->assertOk()->assertJsonPath('data.may_publish', false);
        $publish($noThemes)->assertStatus(409)->assertJsonPath('errors.0.reason', PlatformThemePublications::SEEN_ELSEWHERE);
        $publish($this->employee(['AE' => [PlatformPanelHand::THEMES]] + $everywhere))->assertForbidden()->assertJsonPath('errors.0.code', 'panel_permission_missing');
        $publish($this->employee($everywhere))->assertOk()->assertJsonPath('data.live.web.id', $draft->id);
    }

    /**
     * @param array<string, list<string>> $modulesByMarket what the role of each market of theirs holds; their own role holds all of it
     */
    private function employee(array $modulesByMarket): string
    {
        $operator = $this->operator(countries: null, adminOverrides: ['admin_role_id' => self::EVERY_MODULE]);

        foreach ($modulesByMarket as $market => $modules) {
            $role = (int) DB::table('admin_roles')->max('id') + 1;
            $this->role(id: $role, modules: $modules);
            DB::table('admin_country_scopes')->insert(['admin_id' => $operator['admin']['id'], 'country' => $market, 'admin_role_id' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $operator['token'];
    }

    /** @param list<string> $modules */
    private function role(int $id, array $modules): void
    {
        DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role {$id}", 'module_access' => json_encode($modules), 'status' => 1]);
    }
}
