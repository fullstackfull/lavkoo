<?php

namespace Tests\Feature\Security;

use App\Models\VendorPayoutRequest;
use App\Services\ApprovalEngine;
use App\Services\Marketplace\PayoutService;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\DrivesASecondApprover;
use Tests\TestCase;

/**
 * The screen that empties tables never offers and never empties what the second person of a critical action rests on (g:297): the requests, who
 * answered them, and the countries an employee is restricted to. A payout that waits is held by its request, and an employee without a row of
 * countries is restricted to none, so emptying either would do, on one person's word, what two have to agree to.
 */
class TheDatabaseScreenKeepsWhoAgreedToWhatTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use DrivesASecondApprover;

    private const ROLE = 9;

    private const THE_ONE_WHO_EMPTIES = 90;

    private const RESTRICTED = 91;

    private VendorPayoutRequest $payout;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openThePanel();
        (require database_path('migrations/2026_11_28_100000_create_admin_country_scopes_table.php'))->up();
        StaffCountryScope::forgetTheSchema();
        DB::table('admin_roles')->insert(['id' => self::ROLE, 'name' => 'System', 'module_access' => json_encode(['system_settings']), 'status' => 1]);
        foreach ([self::THE_ONE_WHO_EMPTIES, self::RESTRICTED] as $id) {
            DB::table('admins')->insert([
                'id' => $id, 'name' => "Employee {$id}", 'email' => "system-{$id}@example.test", 'admin_role_id' => self::ROLE, 'status' => 1,
                'password' => bcrypt(self::PANEL_PASSWORD),
            ]);
        }
        DB::table(StaffCountryScope::TABLE)->insert(['admin_id' => self::RESTRICTED, 'country' => 'KW']);
        $this->payout = (new VendorPayoutRequest())->forceFill(['id' => 7, 'seller_id' => 1, 'amount' => 9000, 'reference' => 'PAY-7', 'currency' => 'SAR']);
        $waits = app(PayoutService::class)->openApprovalIfLarge(request: $this->payout, threshold: 5000.0);
        app(ApprovalEngine::class)->approve(request: $waits, actorId: 1, actorType: 'admin');
    }

    protected function tearDown(): void
    {
        StaffCountryScope::forgetTheSchema();

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function whatTheRulesRestOn(): array
    {
        return ['the requests' => ['approval_requests'], 'who answered them' => ['approval_decisions'], 'the countries of the employees' => [StaffCountryScope::TABLE]];
    }

    #[DataProvider('whatTheRulesRestOn')]
    public function test_it_is_not_offered_and_a_request_that_names_it_empties_nothing(string $table): void
    {
        $this->askForThePasswordAgain();
        $screen = $this->signedInAs(self::THE_ONE_WHO_EMPTIES);

        $this->assertNotContains($table, $screen->get(route('admin.system-setup.db-index'))->assertOk()->viewData('tables'));
        $screen->post(route('admin.system-setup.clean-db'), ['tables' => [$table]] + $this->theirPassword());

        $this->assertSame(1, DB::table($table)->count());
    }

    public function test_beside_a_table_that_may_be_emptied_the_payout_still_waits_and_the_employee_is_still_restricted(): void
    {
        DB::table('shops')->update(['name' => 'A shop']);
        $this->assertGreaterThan(0, DB::table('shops')->count());

        $this->signedInAs(self::THE_ONE_WHO_EMPTIES)
            ->post(route('admin.system-setup.clean-db'), ['tables' => ['shops', ...array_column(self::whatTheRulesRestOn(), 0)]]);

        $this->assertSame(0, DB::table('shops')->count(), 'what the screen is for, it still does');
        $this->assertFalse(app(PayoutService::class)->dualControlSatisfied(request: $this->payout), 'one of the two has agreed, and one is not two');
        $this->assertSame(['KW'], app(StaffCountryScope::class)->storedCountriesOf(adminId: self::RESTRICTED));
    }
}
