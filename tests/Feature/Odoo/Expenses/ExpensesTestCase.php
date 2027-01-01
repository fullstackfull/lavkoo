<?php

namespace Tests\Feature\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Expenses\ExpenseApprovals;
use App\Services\Odoo\Expenses\ExpenseBook;
use App\Services\Odoo\Expenses\ExpenseSeal;
use App\Services\Odoo\Expenses\ExpenseSettings;
use Illuminate\Support\Facades\DB;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsPlatformProcurementSchema;
use Tests\Support\BuildsPlatformStaffWorld;
use Tests\Support\KeepsExpensePapersApart;

/** Two companies, a supplier of each kind of bill, a maker, two approvers of one role and one of another. */
abstract class ExpensesTestCase extends AdminPagesTestCase
{
    use BuildsAuditLogTable;
    use BuildsPlatformProcurementSchema;
    use BuildsPlatformStaffWorld;
    use KeepsExpensePapersApart;

    protected const MASTER = 1;
    protected const MAKER = 20;
    protected const SECOND_MAKER = 21;
    protected const MANAGER = 22;
    protected const SECOND_MANAGER = 23;
    protected const DIRECTOR = 24;
    protected const STRANGER = 25;
    protected const ROLE_OF_MAKERS = 20;
    protected const ROLE_OF_MANAGERS = 22;
    protected const ROLE_OF_DIRECTORS = 24;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true,
            'gcc.staff.country_scopes' => true,
        ]);
        $this->buildPlatformProcurementSchema();
        $this->buildAuditLogTable();
        $this->buildStaffCountryTable();
        foreach (['2026_11_25_100000_add_storefront_country_to_products', '2027_07_07_100000_create_the_expenses_of_the_shop', '2027_07_07_100100_create_the_rules_of_the_expenses', '2027_07_07_100200_create_the_choices_of_the_expenses'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $this->keepPapersInAFolderOfThisTest();

        DB::table('currencies')->insertOrIgnore([
            ['name' => 'Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1],
            ['name' => 'Kuwaiti dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 0.08, 'status' => 1],
            ['name' => 'Dirham', 'code' => 'AED', 'symbol' => 'AED', 'exchange_rate' => 0.98, 'status' => 1],
        ]);
        DB::table('suppliers')->insert([['id' => 1, 'name' => 'Office owner', 'seller_id' => null], ['id' => 2, 'name' => 'Advertising house', 'seller_id' => null], ['id' => 3, 'name' => 'Supplier of a seller', 'seller_id' => 9]]);
        DB::table('admin_roles')->insert(array_map(static fn (int $id): array => ['id' => $id, 'name' => "Role {$id}", 'module_access' => json_encode(['operational_costs']), 'status' => 1], [self::ROLE_OF_MAKERS, self::ROLE_OF_MANAGERS, self::ROLE_OF_DIRECTORS]));
        foreach ([
            self::MAKER => self::ROLE_OF_MAKERS, self::SECOND_MAKER => self::ROLE_OF_MAKERS, self::MANAGER => self::ROLE_OF_MANAGERS, self::SECOND_MANAGER => self::ROLE_OF_MANAGERS,
            self::DIRECTOR => self::ROLE_OF_DIRECTORS, self::STRANGER => 4,
        ] as $id => $role) {
            DB::table('admins')->insert(['id' => $id, 'name' => "Employee {$id}", 'email' => "{$id}@example.test", 'admin_role_id' => $role]);
        }
        $this->switchOn();
    }

    protected function switchOn(string ...$switches): void
    {
        $managers = [self::ROLE_OF_MANAGERS, self::ROLE_OF_DIRECTORS];
        app(ExpenseSettings::class)->save(
            switches: array_fill_keys($switches === [] ? [ExpenseSettings::ENTRY] : [ExpenseSettings::ENTRY, ...$switches], true),
            roles: [
                ExpenseAbility::ReadAll->value => $managers, ExpenseAbility::Approve->value => $managers, ExpenseAbility::Pay->value => $managers, ExpenseAbility::Send->value => $managers,
                ExpenseAbility::Post->value => [self::ROLE_OF_DIRECTORS], ExpenseAbility::Export->value => $managers,
            ],
        );
    }

    protected function as(int $admin): static
    {
        return $this->actingAs($this->admin($admin), 'admin');
    }

    protected function admin(int $id): Admin
    {
        return Admin::query()->findOrFail($id);
    }

    /** The bill of the owner's order: 100 and a recoverable tax, 120 in all. @return array<string, mixed> */
    protected function typed(array $other = []): array
    {
        return $other + [
            'country' => 'SA', 'category' => 'rent', 'supplier_id' => 1, 'document_type' => 'bill', 'document_number' => 'R-77', 'issued_on' => '2027-03-01', 'due_on' => '2027-03-31',
            'currency' => 'SAR', 'net' => '100', 'tax_recoverable' => '20', 'description' => 'Rent of March',
        ];
    }

    /** @return list<array<string, string>> */
    protected function threeQuartersAndOne(): array
    {
        return [['kind' => 'department', 'target' => 'Shop', 'percent' => '75'], ['kind' => 'department', 'target' => 'Store', 'percent' => '25']];
    }

    protected function write(array $other = [], int $by = self::MAKER): ShopExpense
    {
        return app(ExpenseBook::class)->write(typed: $this->typed($other), admin: $this->admin($by));
    }

    protected function approved(array $other = [], int $by = self::MAKER, int $approver = self::MANAGER): ShopExpense
    {
        return $this->approve(expense: app(ExpenseApprovals::class)->submit(expense: $this->write($other, $by), admin: $this->admin($by)), by: $approver);
    }

    protected function approve(ShopExpense $expense, int $by = self::MANAGER): ShopExpense
    {
        return app(ExpenseApprovals::class)->approve(expense: $expense, admin: $this->admin($by), seal: ExpenseSeal::of(expense: $expense->refresh()));
    }

    protected function assertRefused(string $reason, callable $act): void
    {
        try {
            $act();
        } catch (ExpenseRefusedException $refused) {
            $this->assertSame($reason, $refused->reason);

            return;
        }
        $this->fail("nothing refused it with {$reason}");
    }

    protected function connect(): BooksInMemory
    {
        $books = new BooksInMemory(scopes: ['SA' => $this->scope('SA'), 'KW' => $this->scope('KW')]);
        $books->settings = [
            'journal' => 5, 'purchase_tax' => 9, 'expense_product' => 40, 'accounts' => ['rent' => 600, 'advertising' => 610, 'bank_fees' => 620, 'employee_claims' => 630, 'nature_asset' => 150],
            'analytics' => ['department:Shop' => 71, 'department:Store' => 72, 'shop:SA' => 81], 'percent_of_the_test' => 20, 'read_journals' => [5],
        ];
        $books->standIn(container: $this->app);

        return $books;
    }

    protected function scope(string $country): OdooScope
    {
        return new OdooScope(id: $country === 'SA' ? 1 : 2, installation: 'test-shop', accountId: 1, database: 'books', companyId: $country === 'SA' ? 11 : 22, storefrontCountry: $country);
    }
}
