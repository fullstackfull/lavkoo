<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\Admin;
use App\Models\OdooTaxRule;
use App\Models\Scopes\StaffCountryCompanyRowScope;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\Odoo\Taxes\Who\TaxAnswers;
use App\Services\Staff\StaffCountryScope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsTaxFiles;

/** Held twice: the shared list of rules says whose each page is, and the controllers refuse a company by themselves once the list lets the page through. */
class AnEmployeeOfOneCountrySeesNoOtherCompanysTaxesTest extends AdminPagesTestCase
{
    use BuildsStaffScopeWorld;
    use BuildsTaxFiles;

    private const STAFF = 71;

    private const PAGES = 'admin.accounting.odoo.taxes.';

    private int $ours;

    private int $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $this->runStaffScopeMigration();
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        $this->buildTaxTables();
        $this->turnLegalEntitiesOn();
        $this->ours = $this->registerEntity('KW')->id;
        $this->theirs = $this->registerEntity('AE')->id;
        DB::table('admins')->insert(['id' => self::STAFF, 'name' => 'Hand', 'email' => 'hand@example.test', 'admin_role_id' => 5]);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::STAFF, countries: ['KW']);
        $this->actingAs(Admin::query()->findOrFail(self::STAFF), 'admin');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entities');
        parent::tearDown();
    }

    public function test_an_employee_opens_what_is_of_their_country(): void
    {
        $rule = $this->taxRule(['legal_entity_id' => $this->ours, 'country' => 'KW']);
        foreach (['index', 'sources', 'report', 'who'] as $page) {
            $this->get(route(self::PAGES . $page))->assertOk();
        }
        $this->get(route(self::PAGES . 'sources'))->assertDontSee(translate('tax_bring_in_proposals'));
        $this->get(route(self::PAGES . 'rule', $rule->id))->assertOk();
        $this->post(route(self::PAGES . 'who.side', ['country' => 'KW']), ['side' => TaxAnswers::SHOP, 'begins_on' => '2027-01-01'])->assertRedirect();
        $this->assertSame(TaxAnswers::SHOP, app(TaxAnswers::class)->sideOn(country: 'KW', day: '2027-01-02'));
    }

    public function test_no_action_of_these_pages_reaches_another_company_or_country(): void
    {
        $rule = $this->taxRule(['legal_entity_id' => $this->theirs, 'country' => 'AE']);
        $asked = 0;
        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with((string) $route->getName(), self::PAGES)) {
                continue;
            }
            $names = array_intersect_key(['rule' => $rule->id, 'proposal' => $rule->id, 'seller' => 1], array_flip($route->parameterNames()));
            $this->call($route->methods()[0], route($route->getName(), $names + ['entity' => $this->theirs, 'country' => 'AE']))->assertNotFound();
            $asked++;
        }
        $this->assertGreaterThan(20, $asked);
        $this->assertFalse(app(TaxSwitches::class)->isOn(TaxSwitches::DECIDE, $this->theirs));
    }

    public function test_what_changes_something_has_to_name_whose_it_is(): void
    {
        $this->post(route(self::PAGES . 'switch'), ['ability' => TaxSwitches::DECIDE, 'is_on' => 1])->assertNotFound();
        $this->post(route(self::PAGES . 'who.side'), ['side' => TaxAnswers::SHOP, 'begins_on' => '2027-01-01'])->assertNotFound();
        $this->post(route(self::PAGES . 'sources.bring-in', ['entity' => $this->ours]))->assertNotFound();
    }

    public function test_the_pages_refuse_another_company_by_themselves(): void
    {
        $theirRule = $this->taxRule(['legal_entity_id' => $this->theirs, 'country' => 'AE', 'title' => 'Of the others']);
        $ourRule = $this->taxRule(['legal_entity_id' => $this->ours, 'country' => 'KW', 'title' => 'Of our own']);
        $this->app->instance(ScopeIntegrationsToStaffCountries::class, new class {
            public function handle(Request $request, Closure $next): mixed
            {
                app(StaffCountryScope::class)->bind($request, $request->user('admin'));

                return $next($request);
            }
        });

        foreach (['index', 'sources', 'report', 'report.file'] as $page) {
            $this->get(route('admin.accounting.odoo.taxes.' . $page, ['entity' => $this->theirs]))->assertNotFound();
        }
        $this->get(route('admin.accounting.odoo.taxes.index'))->assertOk()->assertSee('Of our own')->assertDontSee('Of the others');
        $this->get(route('admin.accounting.odoo.taxes.rule', $ourRule->id))->assertOk();
        $this->get(route('admin.accounting.odoo.taxes.rule', $theirRule->id))->assertNotFound();
        foreach (['switch' => ['is_on' => 0], 'end' => ['ends_on' => '2027-01-01'], 'revise' => [], 'approve' => []] as $act => $said) {
            $this->post(route('admin.accounting.odoo.taxes.rule.' . $act, $theirRule->id), $said)->assertNotFound();
        }
        $kept = OdooTaxRule::query()->withoutGlobalScope(StaffCountryCompanyRowScope::class)->findOrFail($theirRule->id);
        $this->assertTrue($kept->is_on);
        $this->assertNull($kept->ends_on);
    }
}
