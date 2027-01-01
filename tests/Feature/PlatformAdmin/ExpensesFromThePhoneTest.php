<?php

namespace Tests\Feature\PlatformAdmin;

use App\Enums\Expenses\ExpenseAbility;
use App\Models\PlatformAdminGrant;
use App\Services\Odoo\Expenses\ExpenseSettings;
use App\Services\PlatformAdmin\PhoneKeys;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsPlatformProcurementSchema;
use Tests\Support\BuildsPlatformStaffWorld;
use Tests\Support\KeepsExpensePapersApart;

/** The expenses from the management app: not there while switched off, each act behind its own key, one company at a time, and the same rules as the pages. */
class ExpensesFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsAuditLogTable;
    use BuildsPlatformProcurementSchema;
    use BuildsPlatformStaffWorld;
    use KeepsExpensePapersApart;

    private const MAKERS = 50;
    private const MANAGERS = 51;
    private const OTHERS = 52;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true]);
        $this->buildPlatformProcurementSchema();
        $this->buildAuditLogTable();
        $this->buildStaffCountryTable();
        foreach (['2027_07_07_100000_create_the_expenses_of_the_shop', '2027_07_07_100100_create_the_rules_of_the_expenses', '2027_07_07_100200_create_the_choices_of_the_expenses'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $this->keepPapersInAFolderOfThisTest();
        DB::table('currencies')->insertOrIgnore([
            ['name' => 'Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1], ['name' => 'Kuwaiti dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 0.08, 'status' => 1],
        ]);
        foreach ([self::MAKERS => 'operational_costs', self::MANAGERS => 'operational_costs', self::OTHERS => 'report'] as $id => $module) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => "Role {$id}", 'module_access' => json_encode([$module]), 'status' => 1]);
        }
        $this->switches(entry: true, phone: true);
    }

    public function test_while_it_is_off_nothing_is_there_and_no_key_is_offered(): void
    {
        $token = $this->person(role: self::MANAGERS);
        foreach ([[false, false], [true, false], [false, true]] as [$entry, $phone]) {
            $this->switches(entry: $entry, phone: $phone);
            foreach ($this->addresses() as [$method, $path]) {
                $this->call($method, self::PREFIX . $path, server: $this->transformHeadersToServerVars($this->bearer($token) + ['Accept' => 'application/json']))->assertNotFound();
            }
            $this->assertSame([], array_intersect(PlatformAdminGrant::CAPABILITIES_OF_THE_EXPENSES, array_merge(...array_map(array_keys(...), array_column(PhoneKeys::rooms(), 'keys')))));
        }
        $this->assertDatabaseCount('shop_expenses', 0);
    }

    public function test_a_bill_is_photographed_approved_by_another_and_paid(): void
    {
        $maker = $this->person(role: self::MAKERS, keys: ['expenses', 'expense_entry']);
        $manager = $this->person(role: self::MANAGERS);

        $written = $this->send($maker, '/expenses', $this->bill() + ['papers' => [UploadedFile::fake()->image('bill.jpg', 300, 400)], 'submit' => 1])->assertOk();
        $written->assertJsonPath('data.state', 'submitted')->assertJsonPath('data.total', '120.000')->assertJsonPath('data.currency', 'KWD')->assertJsonPath('data.papers_count', 1)->assertJsonPath('data.is_new', true)
            ->assertJsonPath('data.shares.0.amount', '90.000')->assertJsonPath('data.shares.1.amount', '30.000');
        $id = $written->json('data.id');

        $this->read($manager, '/expenses', ['view' => 'waiting'])->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.waits_for_me', true);
        $seal = $this->read($manager, "/expenses/{$id}")->assertOk()->json('data.seal');
        $this->send($manager, "/expenses/{$id}/decision", ['decision' => 'approve', 'seal' => str_repeat('0', 64)])->assertStatus(409);
        $this->send($manager, "/expenses/{$id}/decision", ['decision' => 'approve', 'seal' => $seal])->assertOk()->assertJsonPath('data.state', 'approved')->assertJsonPath('data.may_pay', true);

        $payment = ['amount' => '70', 'paid_on' => today()->toDateString(), 'reference' => 'TR-1'];
        foreach ([1, 2, 3] as $time) {
            $this->send($manager, "/expenses/{$id}/payments", $payment)->assertOk()->assertJsonPath('data.open', '50.000')->assertJsonPath('data.payment_state', 'partial');
        }
        $this->assertDatabaseCount('shop_expense_payments', 1);
        $this->read($manager, '/expenses-desk')->assertOk()->assertJsonPath('data.decimals', 3)->assertJsonPath('data.counts.due', 1)->assertJsonPath('data.may.approve', true)->assertJsonPath('data.month.cost', '100.000');

        $this->assertTrue(DB::table('platform_admin_audit_logs')->where(['action' => 'expenses.decide', 'market' => 'KW'])->exists());
    }

    public function test_a_form_sent_again_because_its_answer_was_lost_is_one_expense(): void
    {
        $maker = $this->person(role: self::MAKERS);
        $bill = $this->bill();
        $first = $this->send($maker, '/expenses', $bill)->assertOk()->json('data.id');
        foreach (range(1, 9) as $time) {
            $this->send($maker, '/expenses', $bill)->assertOk()->assertJsonPath('data.id', $first)->assertJsonPath('data.is_new', false);
        }
        $this->assertDatabaseCount('shop_expenses', 1);
    }

    public function test_the_same_paper_from_another_form_is_kept_as_a_draft_and_the_reason_is_said(): void
    {
        $maker = $this->person(role: self::MAKERS);
        $this->send($maker, '/expenses', $this->bill() + ['submit' => 1])->assertJsonPath('data.state', 'submitted');

        $again = $this->send($maker, '/expenses', $this->bill() + ['submit' => 1])->assertOk();
        $again->assertJsonPath('data.state', 'draft')->assertJsonPath('data.may_be_a_second_one', true);
        $this->assertNotEmpty($again->json('data.held_because'));
    }

    public function test_nobody_decides_on_their_own_and_nobody_pays_before_an_approval(): void
    {
        $manager = $this->person(role: self::MANAGERS);
        $expense = $this->send($manager, '/expenses', $this->bill() + ['submit' => 1])->json('data');

        $this->send($manager, "/expenses/{$expense['id']}/decision", ['decision' => 'approve', 'seal' => $expense['seal']])->assertStatus(409)->assertJsonPath('errors.0.code', 'not_possible');
        $this->send($manager, "/expenses/{$expense['id']}/payments", ['amount' => '1', 'paid_on' => today()->toDateString(), 'reference' => 'X'])->assertStatus(409);
        $this->assertDatabaseHas('shop_expenses', ['id' => $expense['id'], 'state' => 'submitted', 'payment_state' => 'unpaid']);
    }

    public function test_an_employee_reads_their_own_and_a_paper_is_read_through_its_expense(): void
    {
        $maker = $this->person(role: self::MAKERS);
        $id = $this->send($maker, '/expenses', $this->bill() + ['papers' => [UploadedFile::fake()->image('bill.jpg', 300, 400)]])->json('data.id');
        $paper = $this->read($maker, "/expenses/{$id}")->json('data.papers.0.id');
        $answer = $this->read($maker, "/expenses/{$id}/papers/{$paper}")->assertOk();
        $this->assertSame('image/jpeg', $answer->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));

        $other = $this->person(role: self::MAKERS);
        $this->read($other, '/expenses')->assertOk()->assertJsonPath('meta.total', 0);
        $this->read($other, '/expenses-desk')->assertOk()->assertJsonPath('data.month', null);
        $this->read($other, "/expenses/{$id}")->assertNotFound()->assertJsonPath('errors.0.code', 'expense_not_found');
        $this->read($other, "/expenses/{$id}/papers/{$paper}")->assertNotFound();
        $this->send($other, "/expenses/{$id}/submit")->assertNotFound();
    }

    public function test_an_expense_of_one_company_is_not_there_for_another(): void
    {
        $id = $this->send($this->person(role: self::MANAGERS), '/expenses', $this->bill())->json('data.id');
        $saudi = $this->person(role: self::MANAGERS, countries: ['SA']);

        $this->read($saudi, "/expenses/{$id}")->assertForbidden()->assertJsonPath('errors.0.code', 'market_not_allowed');
        $this->read($saudi, "/expenses/{$id}", market: 'SA')->assertNotFound();
        $this->read($saudi, '/expenses', market: 'SA')->assertOk()->assertJsonPath('meta.total', 0);
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function keys(): array
    {
        return [
            'read' => ['GET', '/expenses', 'expenses'], 'desk' => ['GET', '/expenses-desk', 'expenses'], 'one' => ['GET', '/expenses/1', 'expenses'], 'paper' => ['GET', '/expenses/1/papers/1', 'expenses'],
            'write' => ['POST', '/expenses', 'expense_entry'], 'add a paper' => ['POST', '/expenses/1/papers', 'expense_entry'], 'hand in' => ['POST', '/expenses/1/submit', 'expense_entry'],
            'decide' => ['POST', '/expenses/1/decision', 'expense_approval'], 'pay' => ['POST', '/expenses/1/payments', 'expense_payments'],
        ];
    }

    #[DataProvider('keys')]
    public function test_each_is_shut_without_its_key_at_level_one_and_to_a_role_the_panel_refuses(string $method, string $path, string $key): void
    {
        $ask = fn (string $token): TestResponse => $method === 'GET' ? $this->read($token, $path) : $this->send($token, $path, $this->bill());

        $ask($this->person(role: self::MANAGERS, keys: array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [$key]))))->assertForbidden()->assertJsonPath('errors.0.code', 'capability_not_allowed');
        $ask($this->person(role: self::MANAGERS, level: PlatformAdminGrant::LEVEL_MONITOR))->assertForbidden()->assertJsonPath('errors.0.code', 'level_not_allowed');
        $ask($this->person(role: self::OTHERS))->assertForbidden()->assertJsonPath('errors.0.code', 'panel_permission_missing');
        $this->assertContains($key, PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT);
        $this->assertDatabaseCount('shop_expenses', 0);
    }

    public function test_every_act_asks_for_a_second_factor_and_is_counted(): void
    {
        $acts = array_filter(iterator_to_array(Route::getRoutes(), false), static fn ($route): bool => str_starts_with((string) $route->getName(), 'platform_admin.expenses.') && in_array('POST', $route->methods(), true));
        $this->assertCount(5, $acts);
        foreach ($acts as $act) {
            $weighs = in_array($act->getName(), ['platform_admin.expenses.decide', 'platform_admin.expenses.pay'], true);
            $this->assertContains($weighs ? 'platform_admin_step_up:weighty' : 'platform_admin_step_up', $act->gatherMiddleware(), $act->getName());
            $this->assertContains('platform_admin_act_limit', $act->gatherMiddleware(), $act->getName());
        }
    }

    /** @return list<array{0: string, 1: string}> */
    private function addresses(): array
    {
        return array_values(array_map(static fn (array $case): array => [$case[0], $case[1] . '?market=KW'], self::keys()));
    }

    private function switches(bool $entry, bool $phone): void
    {
        app(ExpenseSettings::class)->save(switches: [ExpenseSettings::ENTRY => $entry, ExpenseSettings::PHONE => $phone], roles: [
            ExpenseAbility::ReadAll->value => [self::MANAGERS], ExpenseAbility::Approve->value => [self::MANAGERS], ExpenseAbility::Pay->value => [self::MANAGERS],
        ]);
    }

    /** @param list<string>|null $keys null is every key @return string the token */
    private function person(int $role, ?array $keys = null, ?array $countries = null, int $level = PlatformAdminGrant::LEVEL_DAILY_OPERATIONS): string
    {
        return $this->mintToken($this->platformAdmin($countries, adminOverrides: ['admin_role_id' => $role], grantOverrides: ['level' => $level, 'capabilities' => json_encode($keys ?? PlatformAdminGrant::CAPABILITIES)]));
    }

    /** @return array<string, mixed> 120 with a tax of 20 that comes back, divided 75 and 25 */
    private function bill(): array
    {
        return [
            'request_key' => (string) Str::uuid(), 'category' => 'rent', 'party_name' => 'Office owner', 'document_type' => 'bill', 'document_number' => 'R-77', 'issued_on' => today()->toDateString(), 'net' => '100', 'tax_recoverable' => '20',
            'shares' => [['kind' => 'department', 'target' => 'Shop', 'percent' => '75'], ['kind' => 'department', 'target' => 'Store', 'percent' => '25']],
        ];
    }

    private function read(string $token, string $path, array $query = [], string $market = 'KW'): TestResponse
    {
        return $this->getJson(self::PREFIX . $path . '?' . http_build_query(['market' => $market] + $query), $this->bearer($token));
    }

    private function send(string $token, string $path, array $body = [], string $market = 'KW'): TestResponse
    {
        return $this->post(self::PREFIX . $path . '?market=' . $market, $body, $this->bearer($token) + ['Accept' => 'application/json']);
    }
}
