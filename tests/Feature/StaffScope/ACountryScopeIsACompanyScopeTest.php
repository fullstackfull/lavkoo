<?php

namespace Tests\Feature\StaffScope;

use App\Models\Admin;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/**
 * An employee IS restricted by company, and the mechanism is the country scope (M2-20's ninth family, `axis-m`:538; GCC-13, D1-03).
 *
 * The criterion is an AND of nine families and eight of them are screens. The ninth -- "legal-entity scopes exist" -- had been answered in PROSE: `admin_country_scopes`
 * has no entity column, but `legal_entities.country` is UNIQUE, so one company is one country and a scope by entity would be a scope by country under another name. That
 * is a correct argument and an unexecuted one, which is exactly the kind of sentence this programme has been wrong about before. So it is executed here instead.
 *
 * The argument has two premises and a conclusion, and each is a test:
 *
 *   - **one company for each country**: the engine REFUSES a second company in a country, rather than the application remembering not to write one;
 *   - **one country for each company**: `legal_entities.country` is `NOT NULL`, so there is no company that no country names;
 *   - therefore **the companies a restricted employee reaches are exactly the companies of their countries**, which is read off the orders the real narrowing leaves
 *     them: an order of another company is not in their list and is refused by id, an employee whose grant resolves to nothing reaches no company at all, and an
 *     employee with no grant row reaches every one of them (the dormancy this whole slice ships with).
 *
 * The last test is the one that matters most and is the easiest to leave out. **The equivalence expires the day a country may hold two companies** -- a second entity in
 * one country makes "the employee's countries" a wider set than "the employee's companies", and at that moment `admin_country_scopes` needs a real entity column. So the
 * unique key is asserted in the migration itself, with the message that says what has to be built when it goes.
 *
 * What this does NOT claim: that an order's company column is written by every path that creates an order (`InvoiceNumberAllocator`, `LedgerAttribution` and
 * `AuditLogger` write it and are proven where they live), nor that a company may be restricted by anything other than its country. It claims that the restriction a
 * reader would call a company scope is in force today, and names the condition under which that stops being true.
 */
class ACountryScopeIsACompanyScopeTest extends TestCase
{
    use BuildsLegalEntityWorld;
    use BuildsStaffScopeWorld;

    /** The catalog employee of the staff world (role 2), who is restricted like any other employee. */
    private const STAFF = 2;

    private const MIGRATION = 'database/migrations/2026_11_27_100000_create_legal_entities_table.php';

    /** @var array<string, int> country => the id of its company */
    private array $companies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildLegalEntityWorld();
        $this->buildStaffAdminTables();
        $this->runStaffScopeMigration();

        foreach (['SA', 'AE', 'KW'] as $country) {
            $this->companies[$country] = $this->registerEntity(country: $country)->id;
        }

        $this->sell(orderId: 1, country: 'SA');
        $this->sell(orderId: 2, country: 'AE');
        $this->sell(orderId: 3, country: 'KW');
    }

    protected function tearDown(): void
    {
        $this->tearDownLegalEntityWorld();

        parent::tearDown();
    }

    public function test_the_engine_refuses_a_second_company_in_one_country(): void
    {
        $this->expectException(QueryException::class);

        $this->registerEntity(country: 'SA', overrides: ['legal_name' => 'A second Saudi company']);
    }

    public function test_the_unique_key_the_whole_equivalence_rests_on_is_in_the_migration(): void
    {
        $migration = (string) file_get_contents(base_path(self::MIGRATION));

        $this->assertStringContainsString(
            "\$table->unique('country')",
            $migration,
            'THE DAY THIS KEY GOES, A COUNTRY MAY HOLD TWO COMPANIES and "the employee\'s countries" stops being "the employee\'s '
            . 'companies". `admin_country_scopes` then needs an entity column of its own and this slice needs a real company scope: that '
            . 'is the work this test exists to ask for, and `axis-m`:538 goes back to MISSING until it is done.',
        );
        $this->assertStringNotContainsString(
            "char('country', 2)->nullable()",
            $migration,
            'a company that no country names would be reachable by an employee restricted to every country and to none',
        );
    }

    public function test_the_companies_a_restricted_employee_reaches_are_the_companies_of_their_countries(): void
    {
        $this->boundStaffHolding('SA', 'KW');

        $this->assertSame(
            $this->companiesOf('KW', 'SA'),
            $this->companiesReachable(),
            'an employee of Saudi Arabia and Kuwait reads the rows of those two companies and of no other',
        );
    }

    public function test_the_company_of_a_country_the_employee_does_not_hold_is_refused_by_id_as_well(): void
    {
        $this->boundStaffHolding('SA');
        $scope = app(StaffCountryScope::class);

        $this->assertTrue($scope->coversEveryOrder(orderIds: [1]), 'the order of their own company');
        $this->assertFalse($scope->coversEveryOrder(orderIds: [2]), "the Emirati company's order, asked for by id");
        $this->assertFalse(
            $scope->coversEveryOrder(orderIds: [1, 2]),
            'a list that holds one of their own and one of another company is refused whole, not filtered down',
        );
    }

    public function test_an_employee_whose_grant_resolves_to_nothing_reaches_no_company(): void
    {
        $this->boundStaffHolding('zz');

        $this->assertSame([], $this->companiesReachable(), 'a grant that names no configured country grants nothing, and is never widened');
    }

    public function test_an_employee_with_no_grant_row_reaches_every_company(): void
    {
        DB::table(StaffCountryScope::TABLE)->where('admin_id', self::STAFF)->delete();
        $this->switchStaffScopesOn();
        $admin = Admin::query()->findOrFail(self::STAFF);
        $request = Request::create('/admin/orders/list');
        $this->app->instance('request', $request);
        app(StaffCountryScope::class)->bind(request: $request, admin: $admin);

        $this->assertSame(
            [$this->companies['SA'], $this->companies['AE'], $this->companies['KW']],
            $this->companiesReachable(sorted: false),
            'the dormancy this slice ships with: no grant row is no restriction, so turning the switch on changes nothing by itself',
        );
    }

    /**
     * The ids of these countries' companies, in the order `companiesReachable()` returns them.
     *
     * @return list<int>
     */
    private function companiesOf(string ...$countries): array
    {
        $companies = array_map(fn (string $country): int => $this->companies[$country], $countries);
        sort($companies);

        return $companies;
    }

    /** An order of one country, stamped with the company of that country as the writers stamp it. */
    private function sell(int $orderId, string $country): void
    {
        $this->orderOf($orderId, $country);

        DB::table('orders')->where('id', $orderId)->update([
            LegalEntityRegistry::COLUMN => app(LegalEntityRegistry::class)->forCountry(country: $country)?->id,
        ]);
    }

    /**
     * The companies whose orders the bound request may read, through the narrowing the panel's own reads go through.
     *
     * @return list<int>
     */
    private function companiesReachable(bool $sorted = true): array
    {
        $query = app(StaffCountryScope::class)->narrowRawOrders(
            query: DB::table('orders')->select(LegalEntityRegistry::COLUMN),
            orderIdColumn: 'orders.id',
        );

        $companies = array_map('intval', $query->pluck(LegalEntityRegistry::COLUMN)->all());

        if ($sorted) {
            sort($companies);
        }

        return array_values(array_unique($companies));
    }

    /**
     * A bound request for an employee holding EXACTLY these countries, narrowed for the order reads.
     *
     * The rows are cleared first because `giveCountries()` appends: a test that bound twice would leave the employee holding the union of
     * both, which is how a refusal test comes to pass by having nothing to refuse.
     */
    private function boundStaffHolding(string ...$countries): void
    {
        DB::table(StaffCountryScope::TABLE)->where('admin_id', self::STAFF)->delete();
        $this->giveCountries(adminId: self::STAFF, countries: $countries);
        $this->switchStaffScopesOn();

        $admin = Admin::query()->findOrFail(self::STAFF);
        $this->actingAs($admin, 'admin');

        $request = Request::create('/admin/orders/list');
        $this->app->instance('request', $request);

        $scope = app(StaffCountryScope::class);
        $scope->bind(request: $request, admin: $admin);
        $scope->narrowTo($request, [StaffCountryScope::SUBJECT_ORDERS]);
    }
}
