<?php

namespace Tests\Feature\StaffScope;

use App\Http\Controllers\Admin\Customer\CustomerWalletController;
use App\Http\Controllers\Admin\Marketplace\PayoutController;
use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\DeliveryManTransaction;
use App\Models\VendorPayoutRequest;
use App\Models\WithdrawRequest;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffMarketplaceRoutes;
use App\Services\Staff\StaffOrderRoutes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The panel's own MONEY actions, checked against the countries of the signed-in employee (G-14, second criterion).
 *
 * Three actions carried the rule `none` -- "names nothing that belongs to a market" -- while each of them moves money: approving or
 * denying a seller's withdrawal, opening that request's screen with its amount and bank details, and crediting a customer's wallet by
 * hand. `gcc.staff.money_actions.scoped` is the switch, OFF as it ships, and the first test here is that with it off every one of them
 * answers a restricted employee exactly as it does today.
 *
 * **The routes are driven, not the helper.** Each case puts the id where the action's own rule looks for it, matches the real route out of
 * the real route table, binds the real request and runs the real middleware -- so a rule that stopped being read, or a route that nothing
 * binds, fails here. A refusal case is worthless without its unrestricted twin, so every refusal below is paired with an employee the
 * scopes do not restrict reaching the same URL.
 *
 * The world: seller 1's shop is granted Kuwait, seller 2's Saudi Arabia, seller 3's both. Withdrawal 501 is seller 1's, 502 is seller 2's,
 * 503 is seller 3's and 504 is a delivery man's, which names no seller and no currency. 505 and 506 are delivery men's too, of dinars and of riyals.
 */
class StaffMoneyActionsTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    /**
     * The admin screens whose every action is about money, which the test below asks the route table about: which of their routes does no scope
     * middleware cover?
     *
     * @var list<class-string>
     */
    private const MONEY_SCREENS = [
        'App\\Http\\Controllers\\Admin\\Marketplace\\PayoutController',
        'App\\Http\\Controllers\\Admin\\Deliveryman\\DeliverymanWithdrawController',
        'App\\Http\\Controllers\\Admin\\Deliveryman\\DeliveryManCashCollectController',
    ];

    /** Payout 601 is the Kuwaiti shop's, 602 the Saudi shop's, 603 the shop granted both markets', and 604 names no shop at all. */
    private const KUWAITI_PAYOUT = '601';

    private const SAUDI_PAYOUT = '602';

    private const TWO_MARKET_PAYOUT = '603';

    private const OWNERLESS_PAYOUT = '604';

    /** Every route of the payouts screen, by name, with the verb it answers. */
    private const PAYOUT_ACTIONS = [
        'admin.marketplace.payouts.index' => 'GET',
        'admin.marketplace.payouts.approve' => 'POST',
        'admin.marketplace.payouts.mark-paid' => 'POST',
        'admin.marketplace.payouts.mark-failed' => 'POST',
        'admin.marketplace.payouts.reissue' => 'POST',
        'admin.marketplace.payouts.reject' => 'POST',
    ];

    /** Employees 2 and 3 of the shared world (role 2), and 6, who is given no scope row and so is not restricted. */
    private const KUWAITI_STAFF = 2;

    private const SAUDI_STAFF = 3;

    private const UNRESTRICTED_STAFF = 6;

    /** Withdrawals of riders: 505 of dinars, 506 of riyals, and 504, filed before a request named its money. */
    private const DINARS_OF_A_RIDER = '505';

    private const RIYALS_OF_A_RIDER = '506';

    private const RIDERS_MONEY_OF_NO_CURRENCY = '504';

    /** Every route of a rider's withdrawals that names one, by name: its verb and the parameter that carries the id. */
    private const RIDER_WITHDRAWAL_ACTIONS = [
        'admin.delivery-man.withdraw-view' => ['GET', 'withdraw_id'],
        'admin.delivery-man.withdraw-update-status' => ['POST', 'id'],
    ];

    /** The four rules a wallet top-up is topped up by: every market's at once, so writing one is a platform act. */
    private const BONUS_ACTIONS = ['addBonusSetup', 'updateStatus', 'deleteBonus', 'update'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->buildTheWithdrawalRequests();
        $this->buildThePayoutRequests();
        $this->buildTheSellerGrants();
        $this->switchStaffScopesOn();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA']);
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => false, SellerMarketScope::SWITCH => false]);
        config(['gcc.couriers.cash_is_kept_per_currency' => false]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        Schema::dropIfExists('withdraw_requests');
        Schema::dropIfExists('vendor_payout_requests');
        Schema::dropIfExists('delivery_man_transactions');
        Schema::dropIfExists('deliveryman_balances');
        Schema::dropIfExists(SellerMarketScope::TABLE);

        parent::tearDown();
    }

    // ---- the switch is off, and nothing moved ---------------------------------------------------------------------------

    public function test_with_the_money_switch_off_the_three_actions_keep_the_rule_they_have_always_had(): void
    {
        $this->assertSame(['none'], StaffOrderRoutes::ruleOf(controller: VendorController::class, method: 'withdrawStatus'));
        $this->assertSame(['none'], StaffOrderRoutes::ruleOf(controller: VendorController::class, method: 'getWithdrawView'));
        $this->assertSame(['none'], StaffOrderRoutes::ruleOf(controller: CustomerWalletController::class, method: 'addFund'));
        $this->assertFalse(StaffOrderRoutes::moneyActionsAreScoped());

        foreach (['index', 'approve', 'markPaid', 'markFailed', 'reissue', 'reject'] as $action) {
            $this->assertSame(['none'], StaffMarketplaceRoutes::ruleOf(controller: PayoutController::class, method: $action), $action);
        }
    }

    public function test_with_the_money_switch_off_a_restricted_employee_reaches_every_money_action(): void
    {
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);

        $this->assertTrue($this->reachesWithdrawStatus(withdrawId: '502'), 'another market\'s withdrawal is decided today');
        $this->assertTrue($this->reachesWithdrawView(withdrawId: '502'));
        $this->assertTrue($this->reachesAddFund());

        foreach (self::PAYOUT_ACTIONS as $routeName => $method) {
            $this->assertTrue(
                $this->reachesPayout(routeName: $routeName, method: $method, payoutId: self::SAUDI_PAYOUT),
                $routeName . ' reaches another market\'s payout today',
            );
        }

        $this->assertNull($this->marketOfTheNarrowedPayouts(), 'and the list is narrowed for nobody');
    }

    // ---- the ledger payouts, the screen that was outside the regime altogether ------------------------------------------

    /**
     * Each of the five money-moving POSTs is judged by the market of the shop whose money it moves, and the screen that shows the amount,
     * the bank details and the reference follows the same rule -- a list that prints what the buttons refuse is a gate that reads as
     * closed while it is open.
     */
    public function test_a_payout_is_decided_only_by_an_employee_of_the_shops_own_market(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);

        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);

        foreach (self::PAYOUT_ACTIONS as $routeName => $method) {
            if ($routeName === 'admin.marketplace.payouts.index') {
                continue;
            }

            $this->assertTrue($this->reachesPayout(routeName: $routeName, method: $method, payoutId: self::KUWAITI_PAYOUT), $routeName . ' on its own market');
            $this->assertFalse($this->reachesPayout(routeName: $routeName, method: $method, payoutId: self::SAUDI_PAYOUT), $routeName . ' on another market');
        }

        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);
        $this->signInAsStaff(adminId: self::SAUDI_STAFF);
        $this->assertFalse($this->reachesPayout(routeName: 'admin.marketplace.payouts.approve', method: 'POST', payoutId: self::KUWAITI_PAYOUT));
        $this->assertTrue($this->reachesPayout(routeName: 'admin.marketplace.payouts.approve', method: 'POST', payoutId: self::SAUDI_PAYOUT));
    }

    /** A shop granted two markets, and a payout naming no shop at all, belong to no single market, so their money is refused rather than guessed at. */
    public function test_a_payout_of_two_markets_or_of_no_shop_is_refused_to_an_employee_of_either_market(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);

        foreach ([self::KUWAITI_STAFF => 'KW', self::SAUDI_STAFF => 'SA'] as $staff => $country) {
            $this->giveCountries(adminId: $staff, countries: [$country]);
            $this->signInAsStaff(adminId: $staff);

            // Only values the ROUTE still accepts are listed: these paths carry `whereNumber('id')`, so `601abc` and `-601` resolve to no
            // route at all and a refusal of them would be the router's answer rather than this guard's.
            foreach ([self::TWO_MARKET_PAYOUT, self::OWNERLESS_PAYOUT, '999999', '0601', '0'] as $payoutId) {
                $this->assertFalse(
                    $this->reachesPayout(routeName: 'admin.marketplace.payouts.mark-paid', method: 'POST', payoutId: $payoutId),
                    $country . ' is refused payout ' . $payoutId,
                );
            }
        }

        $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
        $this->assertTrue(
            $this->reachesPayout(routeName: 'admin.marketplace.payouts.mark-paid', method: 'POST', payoutId: self::TWO_MARKET_PAYOUT),
            'the two-market payout is a real route, which is what makes the refusals above a guard',
        );
        $this->assertTrue($this->reachesPayout(routeName: 'admin.marketplace.payouts.mark-paid', method: 'POST', payoutId: self::OWNERLESS_PAYOUT));
    }

    /** The list holds the payouts of the employee's own markets, and the model itself is what narrows it, so the counts beside it agree. */
    public function test_the_payouts_list_holds_the_employees_own_markets_and_no_others(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);

        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);
        $this->assertSame([601], $this->payoutIdsOfTheList());

        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);
        $this->signInAsStaff(adminId: self::SAUDI_STAFF);
        $this->assertSame([602], $this->payoutIdsOfTheList());

        $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
        $this->assertSame([601, 602, 603, 604], $this->payoutIdsOfTheList(), 'an employee the scopes do not restrict reads every payout');
    }

    /**
     * With the grants off -- every installation today -- no shop names a market, so every shop's money is the DEFAULT storefront's: the
     * employees of that market decide and list it, and nobody else does. Reading `soleMarketOfShop()` alone here would refuse every payout
     * to every restricted employee, which is safe and useless.
     */
    public function test_with_the_grants_off_every_payout_is_the_default_markets(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);

        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);
        $this->signInAsStaff(adminId: self::SAUDI_STAFF);
        $this->assertTrue($this->reachesPayout(routeName: 'admin.marketplace.payouts.approve', method: 'POST', payoutId: self::KUWAITI_PAYOUT));
        $this->assertSame([601, 602, 603, 604], $this->payoutIdsOfTheList(), 'the default market\'s employee lists them all');

        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);
        $this->assertFalse($this->reachesPayout(routeName: 'admin.marketplace.payouts.approve', method: 'POST', payoutId: self::KUWAITI_PAYOUT));
        $this->assertSame([], $this->payoutIdsOfTheList(), 'an employee of another market lists none');
    }

    /**
     * A shop that sells in two markets has no market of its own, so its payouts were decided by nobody restricted. Drawn from one company's balance, a payout is that
     * company's country's (E-17.2), and one that names no company keeps the rule of the shop.
     */
    public function test_a_payout_drawn_from_one_companys_balance_is_that_countrys(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);
        Schema::dropIfExists('legal_entities');
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        (require database_path('migrations/2027_03_14_100000_add_legal_entity_to_settlements_and_payouts.php'))->up();
        $kuwaiti = DB::table('legal_entities')->insertGetId(['country' => 'KW', 'legal_name' => 'Lavkoo Kuwait Trading Co.', 'status' => 1]);
        DB::table('vendor_payout_requests')->where('id', self::TWO_MARKET_PAYOUT)->update(['legal_entity_id' => $kuwaiti]);
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);

        foreach ([[false, false, [601], [602]], [true, true, [601, 603], [602]]] as [$apart, $decided, $ofKuwait, $ofRiyadh]) {
            config(['gcc.ledgers.keyed_by_entity_and_currency' => $apart]);

            $this->signInAsStaff(adminId: self::KUWAITI_STAFF);
            $this->assertSame($decided, $this->reachesPayout(routeName: 'admin.marketplace.payouts.approve', method: 'POST', payoutId: self::TWO_MARKET_PAYOUT));
            $this->assertTrue($this->reachesPayout(routeName: 'admin.marketplace.payouts.approve', method: 'POST', payoutId: self::KUWAITI_PAYOUT));
            $this->assertSame($ofKuwait, $this->payoutIdsOfTheList());

            $this->signInAsStaff(adminId: self::SAUDI_STAFF);
            $this->assertFalse($this->reachesPayout(routeName: 'admin.marketplace.payouts.approve', method: 'POST', payoutId: self::TWO_MARKET_PAYOUT));
            $this->assertSame($ofRiyadh, $this->payoutIdsOfTheList());
        }

        Schema::dropIfExists('legal_entities');
    }

    /** The payout actions run on the real row: nothing but the guard refuses them, so a service that releases a reservation still finds it. */
    public function test_a_payout_action_is_never_narrowed_by_the_model_so_it_acts_on_the_real_row(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);

        $this->assertTrue($this->reachesPayout(routeName: 'admin.marketplace.payouts.approve', method: 'POST', payoutId: self::KUWAITI_PAYOUT));
        $this->assertNotNull(VendorPayoutRequest::find((int) self::KUWAITI_PAYOUT), 'the row the action was allowed on is readable');
        $this->assertNotNull(VendorPayoutRequest::find((int) self::SAUDI_PAYOUT), 'and so is one the guard would have refused');
    }

    // ---- the switch is on, and the seller market grants are not ---------------------------------------------------------

    /**
     * **The measurement that decides whether this gate is usable.** With the seller market grants off -- every installation today -- no
     * shop names a market, so a shop's money is the DEFAULT storefront's, by the rule the whole platform follows for a row naming none.
     * The employees of that market decide its payouts and nobody else does. Reading only `soleMarketOfShop()` would refuse every payout
     * to every restricted employee, which is safe and useless.
     */
    public function test_with_the_grants_off_a_shops_money_is_the_default_markets(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);

        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);
        $this->signInAsStaff(adminId: self::SAUDI_STAFF);
        $this->assertTrue($this->reachesWithdrawStatus(withdrawId: '501'), 'the default market\'s employee decides it');
        $this->assertTrue($this->reachesWithdrawView(withdrawId: '501'));

        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);
        $this->assertFalse($this->reachesWithdrawStatus(withdrawId: '501'), 'an employee of another market does not');
        $this->assertFalse($this->reachesWithdrawView(withdrawId: '501'));
    }

    // ---- the switch is on and the grants are in force -------------------------------------------------------------------

    public function test_a_withdrawal_is_decided_only_by_an_employee_of_the_shops_own_market(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);

        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);
        $this->assertTrue($this->reachesWithdrawStatus(withdrawId: '501'), 'the Kuwaiti shop\'s withdrawal');
        $this->assertFalse($this->reachesWithdrawStatus(withdrawId: '502'), 'the Saudi shop\'s withdrawal');

        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);
        $this->signInAsStaff(adminId: self::SAUDI_STAFF);
        $this->assertFalse($this->reachesWithdrawStatus(withdrawId: '501'));
        $this->assertTrue($this->reachesWithdrawStatus(withdrawId: '502'));
    }

    /** The screen that shows the amount and the bank details follows the same rule as the decision, or the details leak to the wrong market. */
    public function test_the_withdrawal_screen_follows_the_same_rule_as_the_decision(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);

        $this->assertTrue($this->reachesWithdrawView(withdrawId: '501'));
        $this->assertFalse($this->reachesWithdrawView(withdrawId: '502'));
    }

    /**
     * A shop granted TWO markets belongs to no single one, so its money is refused rather than filed under whichever market the employee
     * happens to hold -- the answer a sales-channel account naming no country gets, and for the same reason.
     */
    public function test_a_shop_granted_two_markets_has_its_money_refused_to_an_employee_of_either(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);

        foreach ([self::KUWAITI_STAFF => 'KW', self::SAUDI_STAFF => 'SA'] as $staff => $country) {
            $this->giveCountries(adminId: $staff, countries: [$country]);
            $this->signInAsStaff(adminId: $staff);

            $this->assertFalse($this->reachesWithdrawStatus(withdrawId: '503'), $country . ' is refused a shop of two markets');
        }
    }

    /** A shop with no grant at all is UNRESTRICTED, which is no single market either, so its money is refused the same way. */
    public function test_a_shop_with_no_grant_has_its_money_refused_while_the_grants_are_in_force(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);
        DB::table(SellerMarketScope::TABLE)->delete();

        $this->giveCountries(adminId: self::SAUDI_STAFF, countries: ['SA']);
        $this->signInAsStaff(adminId: self::SAUDI_STAFF);

        $this->assertFalse($this->reachesWithdrawStatus(withdrawId: '501'));
    }

    /**
     * A request that is not a vendor withdrawal, and a number that is not a request, are answered like a request that does not exist --
     * so which ids are withdrawals of which market is not something an employee can find out by asking.
     */
    public function test_an_unknown_request_a_delivery_mans_row_and_a_value_that_is_not_an_id_are_all_refused(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);

        // Every value here still RESOLVES to the withdraw-status route -- `reaches()` fails the test if it does not -- so each refusal is
        // this guard's answer and not the router's. An empty value is left out on purpose: it makes the URL a DIFFERENT route
        // (`DELETE admin/vendors/{id}`), so a refusal of it would say nothing about the scope.
        foreach (['504', '999999', '501abc', '0501', '5e2', '-501', '501.0', '0'] as $value) {
            $this->assertFalse($this->reachesWithdrawStatus(withdrawId: $value), json_encode($value) . ' is refused');
        }

        $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
        $this->assertTrue($this->reachesWithdrawStatus(withdrawId: '504'), 'the delivery man\'s row is a real route, which is what makes the refusal above a guard');
    }

    // ---- the wallet adjustment, which names no market at all -----------------------------------------------------------

    /**
     * `users.wallet_balance` is ONE global balance and a customer belongs to no market in this schema, so there is nothing a hand-made
     * credit could be checked against: it is a platform act, and a restricted employee may not make it. The per-market accounts of
     * GCC-15 are what would change that answer, and they are dormant.
     */
    public function test_a_hand_made_wallet_credit_is_refused_to_a_restricted_employee_and_allowed_to_everyone_else(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);

        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);
        $this->assertFalse($this->reachesAddFund());

        $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
        $this->assertTrue($this->reachesAddFund(), 'an employee the scopes do not restrict credits a wallet as they always did');
    }

    /** With the staff country scopes themselves off nothing is bound, so the money switch reaches nobody. */
    public function test_with_the_staff_country_scopes_off_the_money_switch_changes_nothing(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true, 'gcc.staff.country_scopes' => false]);
        $this->giveCountries(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->signInAsStaff(adminId: self::KUWAITI_STAFF);

        $this->assertTrue($this->reachesWithdrawStatus(withdrawId: '502'));
        $this->assertTrue($this->reachesAddFund());
    }

    // ---- the list of the shops' withdrawals ------------------------------------------------------------------------------

    /** The list and the file hold the requests the same employee may decide, whichever side of the grants the platform is on. */
    public function test_the_list_and_the_file_of_the_shops_withdrawals_hold_the_ones_the_employee_may_decide(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true, SellerMarketScope::SWITCH => true]);

        foreach ([self::KUWAITI_STAFF => ['KW', [501]], self::SAUDI_STAFF => ['SA', [502]]] as $staff => [$country, $theirs]) {
            $this->signInFrom(adminId: $staff, countries: [$country]);

            foreach (['admin.vendors.withdraw_list', 'admin.vendors.withdraw-list-export-excel'] as $screen) {
                $this->assertSame($theirs, $this->withdrawalsOnTheScreen(routeName: $screen), $screen . ' for ' . $country);
            }
            foreach ([501, 502, 503] as $withdrawal) {
                $this->assertSame(in_array($withdrawal, $theirs, true), $this->reachesWithdrawStatus(withdrawId: (string) $withdrawal), 'the decision on ' . $withdrawal);
            }
        }

        config([SellerMarketScope::SWITCH => false]);
        $this->assertSame([501, 502, 503], $this->withdrawalsOnTheScreen(routeName: 'admin.vendors.withdraw_list'), 'with no grants every shop is the default market\'s');

        $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
        $this->assertSame([501, 502, 503], $this->withdrawalsOnTheScreen(routeName: 'admin.vendors.withdraw_list'));
    }

    // ---- the money of riders ---------------------------------------------------------------------------------------------

    public function test_with_the_money_switch_off_a_restricted_employee_reaches_the_money_of_every_rider(): void
    {
        $this->signInFrom(adminId: self::KUWAITI_STAFF, countries: ['KW']);

        foreach (self::RIDER_WITHDRAWAL_ACTIONS as $routeName => [$method, $parameter]) {
            foreach ([self::DINARS_OF_A_RIDER, self::RIYALS_OF_A_RIDER, self::RIDERS_MONEY_OF_NO_CURRENCY] as $withdrawal) {
                $this->assertTrue($this->reaches(routeName: $routeName, method: $method, path: [$parameter => $withdrawal]), $routeName . ' on ' . $withdrawal);
            }
        }
        $this->assertSame([504, 505, 506], $this->withdrawalsOnTheScreen(routeName: 'admin.delivery-man.withdraw-list'));
        $this->assertTrue($this->reachesTheCashScreen());
        $this->assertTrue($this->reachesTheCashHandOver(currencyCode: 'SAR'));

        foreach (self::BONUS_ACTIONS as $action) {
            $this->assertSame(['none'], StaffOrderRoutes::ruleOf(controller: CustomerWalletController::class, method: $action), $action);
        }
    }

    /** The details and the decision ask for every market of the currency the request names, and a request that names none is nobody's. */
    public function test_a_riders_withdrawal_is_seen_and_decided_by_the_market_of_the_currency_it_names(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);

        foreach (self::RIDER_WITHDRAWAL_ACTIONS as $routeName => [$method, $parameter]) {
            foreach ([
                self::KUWAITI_STAFF => ['KW', self::DINARS_OF_A_RIDER, self::RIYALS_OF_A_RIDER],
                self::SAUDI_STAFF => ['SA', self::RIYALS_OF_A_RIDER, self::DINARS_OF_A_RIDER],
            ] as $staff => [$country, $theirs, $anothers]) {
                $this->signInFrom(adminId: $staff, countries: [$country]);

                $this->assertTrue($this->reaches(routeName: $routeName, method: $method, path: [$parameter => $theirs]), $routeName . ' of ' . $country);
                // 501 is a shop's own request: its money is judged by the shop, at the shop's screen.
                foreach ([$anothers, self::RIDERS_MONEY_OF_NO_CURRENCY, '501', '999999', '0' . $theirs] as $refused) {
                    $this->assertFalse($this->reaches(routeName: $routeName, method: $method, path: [$parameter => $refused]), $routeName . ' of ' . $refused . ' to ' . $country);
                }
            }

            $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
            foreach ([self::DINARS_OF_A_RIDER, self::RIYALS_OF_A_RIDER, self::RIDERS_MONEY_OF_NO_CURRENCY] as $withdrawal) {
                $this->assertTrue($this->reaches(routeName: $routeName, method: $method, path: [$parameter => $withdrawal]), $routeName . ' of ' . $withdrawal . ' to an unrestricted employee');
            }
        }
    }

    public function test_the_list_and_the_file_of_the_riders_withdrawals_hold_the_currencies_of_the_employees_markets(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);

        foreach ([['admin.delivery-man.withdraw-list', 'GET'], ['admin.delivery-man.withdraw-list', 'POST'], ['admin.delivery-man.withdraw-list-export', 'GET']] as [$screen, $method]) {
            foreach ([self::KUWAITI_STAFF => ['KW', [505]], self::SAUDI_STAFF => ['SA', [506]]] as $staff => [$country, $theirs]) {
                $this->signInFrom(adminId: $staff, countries: [$country]);
                $this->assertSame($theirs, $this->withdrawalsOnTheScreen(routeName: $screen, method: $method), $method . ' ' . $screen . ' for ' . $country);
            }

            $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
            $this->assertSame([504, 505, 506], $this->withdrawalsOnTheScreen(routeName: $screen, method: $method), $method . ' ' . $screen);
        }
    }

    /** Two markets that sell in one currency cannot be told apart by it, so the employee of one of them is refused and the employee of both is not. */
    public function test_a_currency_of_two_markets_asks_for_both(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);
        config(['gcc.storefronts.countries.AE.currency' => 'KWD']);
        $view = fn (): bool => $this->reaches(routeName: 'admin.delivery-man.withdraw-view', method: 'GET', path: ['withdraw_id' => self::DINARS_OF_A_RIDER]);

        $this->signInFrom(adminId: self::KUWAITI_STAFF, countries: ['KW']);
        $this->assertFalse($view());
        $this->assertSame([], $this->withdrawalsOnTheScreen(routeName: 'admin.delivery-man.withdraw-list'));

        $this->signInFrom(adminId: self::KUWAITI_STAFF, countries: ['AE', 'KW']);
        $this->assertTrue($view());
        $this->assertSame([505], $this->withdrawalsOnTheScreen(routeName: 'admin.delivery-man.withdraw-list'));
    }

    /** While a rider has one wallet for the money of every market, no part of the cash is one market's: the screen and the hand-over are refused. */
    public function test_a_riders_cash_is_refused_to_a_restricted_employee_until_it_is_kept_per_currency(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);

        $this->signInFrom(adminId: self::SAUDI_STAFF, countries: ['SA']);
        $this->assertFalse($this->reachesTheCashScreen());
        $this->assertFalse($this->reachesTheCashHandOver(currencyCode: 'SAR'));

        $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
        $this->assertTrue($this->reachesTheCashScreen());
        $this->assertTrue($this->reachesTheCashHandOver(currencyCode: null));
    }

    public function test_a_riders_cash_is_collected_by_the_market_of_the_currency_handed_over(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);
        $this->keepARidersMoneyInEachCurrency();

        foreach ([self::KUWAITI_STAFF => ['KW', 'KWD', 'SAR', [2]], self::SAUDI_STAFF => ['SA', 'SAR', 'KWD', [1]]] as $staff => [$country, $theirs, $anothers, $rows]) {
            $this->signInFrom(adminId: $staff, countries: [$country]);

            $this->assertTrue($this->reachesTheCashHandOver(currencyCode: $theirs), $country . ' collects ' . $theirs);
            foreach ([$anothers, null, '', 'XXX'] as $refused) {
                $this->assertFalse($this->reachesTheCashHandOver(currencyCode: $refused), $country . ' is refused ' . json_encode($refused));
            }

            $this->assertTrue($this->reachesTheCashScreen());
            $this->assertSame($rows, DeliveryManTransaction::query()->orderBy('id')->pluck('id')->all(), 'the hand-overs listed to ' . $country);
            $this->assertSame([$theirs], app(StaffCountryScope::class)->currenciesOfRiderMoneyOfTheRequest(), 'and the balances shown beside them');
        }

        $this->signInAsStaff(adminId: self::UNRESTRICTED_STAFF);
        foreach (['KWD', 'SAR', null] as $currencyCode) {
            $this->assertTrue($this->reachesTheCashHandOver(currencyCode: $currencyCode));
        }
        $this->assertTrue($this->reachesTheCashScreen());
        $this->assertSame([1, 2, 3], DeliveryManTransaction::query()->orderBy('id')->pluck('id')->all());
        $this->assertNull(app(StaffCountryScope::class)->currenciesOfRiderMoneyOfTheRequest());
    }

    /** A decision runs on the real row: nothing but the guard refuses it. */
    public function test_a_decision_about_a_rider_is_never_narrowed_by_the_model(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);
        $this->signInFrom(adminId: self::KUWAITI_STAFF, countries: ['KW']);

        $this->assertTrue($this->reaches(routeName: 'admin.delivery-man.withdraw-update-status', method: 'POST', path: ['id' => self::DINARS_OF_A_RIDER]));
        $this->assertSame(6, WithdrawRequest::query()->count());
    }

    /** A bonus rule tops up the wallets of every market's customers, so writing one is refused to a restricted employee like a credit made by hand. */
    public function test_the_rules_that_top_up_a_wallet_are_written_by_an_employee_who_is_not_restricted(): void
    {
        config([StaffOrderRoutes::MONEY_ACTIONS_SWITCH => true]);
        $bonusRoutes = array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            static fn ($route): bool => ltrim((string) $route->getControllerClass(), '\\') === CustomerWalletController::class
                && in_array($route->getActionMethod(), self::BONUS_ACTIONS, true),
        ));
        $this->assertCount(count(self::BONUS_ACTIONS), array_unique(array_map(static fn ($route): string => $route->getActionMethod(), $bonusRoutes)));

        foreach ([[self::KUWAITI_STAFF, false], [self::UNRESTRICTED_STAFF, true]] as [$staff, $isReached]) {
            $isReached ? $this->signInAsStaff(adminId: $staff) : $this->signInFrom(adminId: $staff, countries: ['KW']);

            foreach ($bonusRoutes as $route) {
                $method = array_values(array_diff($route->methods(), ['HEAD']))[0];
                $this->assertSame($isReached, $this->reaches(routeName: (string) $route->getName(), method: $method, path: []), $route->getActionMethod());
            }
        }
    }

    // ---- the rest of the criterion, measured rather than claimed ------------------------------------------------------

    /**
     * The money screens no staff country scope covers, as a list the route table itself produces: none.
     *
     * The payouts, the withdrawals of riders and the cash they hand over were each outside the regime once, with no `Scope...ToStaffCountries`
     * middleware on any of their routes, so that the module permission alone reached them. A money screen that loses its scope is put on this
     * list by the route table, so it cannot happen silently.
     */
    public function test_the_money_screens_that_no_staff_country_scope_covers_are_exactly_these(): void
    {
        $uncovered = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $controller = ltrim((string) $route->getControllerClass(), '\\');

            if (!str_starts_with($controller, 'App\\Http\\Controllers\\Admin\\') || !in_array($controller, self::MONEY_SCREENS, true)) {
                continue;
            }

            $scoped = array_filter(
                $route->gatherMiddleware(),
                static fn (mixed $middleware): bool => is_string($middleware)
                    && str_starts_with($middleware, 'App\\Http\\Middleware\\Scope')
                    && str_ends_with($middleware, 'ToStaffCountries'),
            );

            if ($scoped === []) {
                $uncovered[] = array_values(array_diff($route->methods(), ['HEAD']))[0] . ' ' . $route->uri();
            }
        }

        sort($uncovered);

        $this->assertSame([], $uncovered);
    }

    /** And the twin of it: the screens this round DID bring inside the regime really are inside it. */
    public function test_the_withdrawal_and_wallet_screens_are_inside_the_staff_scope_regime(): void
    {
        foreach (['admin.vendors.withdraw_status', 'admin.vendors.withdraw_view', 'admin.customer.wallet.add-fund'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);

            $this->assertContains(
                ScopeOrdersToStaffCountries::class,
                $route->gatherMiddleware(),
                $name . ' is covered by a staff country scope',
            );
        }

        foreach (array_keys(self::PAYOUT_ACTIONS) as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);

            $this->assertContains(ScopeMarketplaceToStaffCountries::class, $route->gatherMiddleware(), $name . ' is covered by a staff country scope');
        }
    }

    // ---- what the tests build and drive --------------------------------------------------------------------------------

    private function reachesWithdrawStatus(string $withdrawId): bool
    {
        return $this->reaches(routeName: 'admin.vendors.withdraw_status', method: 'POST', path: ['id' => $withdrawId]);
    }

    private function reachesWithdrawView(string $withdrawId): bool
    {
        return $this->reaches(routeName: 'admin.vendors.withdraw_view', method: 'GET', path: ['withdrawId' => $withdrawId, 'vendorId' => '1']);
    }

    /** @param list<string> $countries the markets of the employee, in place of the ones a case gave them before */
    private function signInFrom(int $adminId, array $countries): void
    {
        DB::table('admin_country_scopes')->where('admin_id', $adminId)->delete();
        $this->giveCountries(adminId: $adminId, countries: $countries);
        $this->signInAsStaff(adminId: $adminId);
    }

    /** @return list<int> the ids the screen reads through the model once its own middleware has run: a shop's screen the rows of no rider, a rider's the others */
    private function withdrawalsOnTheScreen(string $routeName, string $method = 'GET'): array
    {
        $this->assertTrue($this->reaches(routeName: $routeName, method: $method, path: []), 'the list is reached: it is the rows that are narrowed');

        return WithdrawRequest::query()
            ->{str_starts_with($routeName, 'admin.vendors.') ? 'whereNull' : 'whereNotNull'}('delivery_man_id')
            ->orderBy('id')
            ->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    private function reachesTheCashScreen(): bool
    {
        return $this->reaches(routeName: 'admin.delivery-man.collect-cash', method: 'GET', path: ['id' => '9']);
    }

    private function reachesTheCashHandOver(?string $currencyCode): bool
    {
        return $this->reaches(
            routeName: 'admin.delivery-man.cash-receive',
            method: 'POST',
            path: ['id' => '9'],
            input: ['amount' => '1'] + ($currencyCode === null ? [] : ['currency_code' => $currencyCode]),
        );
    }

    /** The migration on the ledger as it is today, with a hand-over of riyals, one of dinars and one filed before a row named its money. */
    private function keepARidersMoneyInEachCurrency(): void
    {
        Schema::dropIfExists('deliveryman_balances');
        Schema::dropIfExists('delivery_man_transactions');
        Schema::create('delivery_man_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('credit', 40, 20)->default(0);
            $table->string('transaction_type');
            $table->timestamps();
        });
        (require database_path('migrations/2027_03_11_100000_keep_a_riders_money_in_each_currency.php'))->up();

        foreach ([1 => 'SAR', 2 => 'KWD', 3 => null] as $id => $currencyCode) {
            DB::table('delivery_man_transactions')->insert([
                'id' => $id, 'delivery_man_id' => 9, 'credit' => 5, 'transaction_type' => 'cash_in_hand', 'currency_code' => $currencyCode,
            ]);
        }

        config(['gcc.couriers.cash_is_kept_per_currency' => true]);
    }

    private function reachesPayout(string $routeName, string $method, string $payoutId): bool
    {
        return $this->reaches(
            routeName: $routeName,
            method: $method,
            path: ['id' => $payoutId],
            middleware: ScopeMarketplaceToStaffCountries::class,
        );
    }

    /**
     * The ids the payouts screen really lists, read the way the controller reads them: through the model, after the screen's own middleware
     * has run. Reading the scope directly would prove nothing about the screen.
     *
     * @return list<int>
     */
    private function payoutIdsOfTheList(): array
    {
        $this->assertTrue(
            $this->reachesPayout(routeName: 'admin.marketplace.payouts.index', method: 'GET', payoutId: '1'),
            'the list itself is reached: it is the rows that are narrowed, not the screen',
        );

        return VendorPayoutRequest::query()->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    /** What the payouts screen narrowed the request to, or null when it narrowed nothing. */
    private function marketOfTheNarrowedPayouts(): ?array
    {
        $this->reachesPayout(routeName: 'admin.marketplace.payouts.index', method: 'GET', payoutId: '1');

        return app(StaffCountryScope::class)->narrowedCountries(subject: StaffCountryScope::SUBJECT_PAYOUTS);
    }

    private function reachesAddFund(): bool
    {
        return $this->reaches(routeName: 'admin.customer.wallet.add-fund', method: 'POST', path: []);
    }

    /**
     * Drives the real middleware on the real route, with the id where the action's own rule looks for it.
     *
     * @param array<string, string> $path
     * @param array<string, string> $input
     */
    private function reaches(
        string $routeName,
        string $method,
        array $path,
        string $middleware = ScopeOrdersToStaffCountries::class,
        array $input = [],
    ): bool {
        $declared = Route::getRoutes()->getByName($routeName);
        $this->assertNotNull($declared, 'the route ' . $routeName . ' is declared');

        $uri = preg_replace_callback('/\{(\w+)\??\}/', static fn (array $match): string => rawurlencode($path[$match[1]] ?? '1'), '/' . $declared->uri());
        $request = Request::create($uri, $method, $input);

        $route = Route::getRoutes()->match($request);
        // A refusal is only evidence about the guard when the URL really is the action's own. A value that sends the request to another
        // route fails here rather than reading as a refusal.
        $this->assertSame($declared->uri(), $route->uri(), 'the URL built for ' . $routeName . ' resolves to ' . (string) $route->getName());

        $request->setRouteResolver(static fn () => $route);
        $route->bind($request);
        $this->app->instance('request', $request);

        try {
            app($middleware)->handle($request, static fn () => response('reached'));
        } catch (NotFoundHttpException) {
            return false;
        }

        return true;
    }

    private function buildTheWithdrawalRequests(): void
    {
        Schema::dropIfExists('withdraw_requests');
        Schema::create('withdraw_requests', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->decimal('amount', 16, 2)->default(0);
            $table->string('currency_code', 8)->nullable();
            $table->unsignedTinyInteger('approved')->default(0);
            $table->timestamps();
        });

        foreach ([501 => 1, 502 => 2, 503 => 3] as $id => $sellerId) {
            DB::table('withdraw_requests')->insert(['id' => $id, 'seller_id' => $sellerId, 'amount' => 10, 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('withdraw_requests')->insert(['id' => 504, 'seller_id' => null, 'delivery_man_id' => 9, 'amount' => 10, 'created_at' => now(), 'updated_at' => now()]);

        // The seller of a rider who works for a shop is on the row too: 505 is a rider of the SAUDI shop who earned dinars.
        foreach ([505 => ['KWD', 2], 506 => ['SAR', 1]] as $id => [$currencyCode, $sellerId]) {
            DB::table('withdraw_requests')->insert([
                'id' => $id, 'seller_id' => $sellerId, 'delivery_man_id' => 9, 'amount' => 10, 'currency_code' => $currencyCode,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function buildThePayoutRequests(): void
    {
        Schema::dropIfExists('vendor_payout_requests');
        Schema::create('vendor_payout_requests', static function (Blueprint $table): void {
            $table->id();
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->decimal('amount', 16, 2)->default(0);
            $table->string('status')->default(VendorPayoutRequest::STATUS_REQUESTED);
            $table->timestamps();
        });

        foreach ([601 => 1, 602 => 2, 603 => 3, 604 => null] as $id => $sellerId) {
            DB::table('vendor_payout_requests')->insert([
                'id' => $id,
                'reference' => 'PO-' . $id,
                'seller_id' => $sellerId,
                'amount' => 25,
                'status' => VendorPayoutRequest::STATUS_REQUESTED,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function buildTheSellerGrants(): void
    {
        Schema::dropIfExists(SellerMarketScope::TABLE);
        Schema::create(SellerMarketScope::TABLE, static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('staff_id')->default(0);
            $table->char('country', 2);
            $table->unsignedBigInteger('seller_role_id')->nullable();
            $table->timestamps();
        });

        foreach ([[1, 'KW'], [2, 'SA'], [3, 'KW'], [3, 'SA']] as [$sellerId, $country]) {
            DB::table(SellerMarketScope::TABLE)->insert([
                'seller_id' => $sellerId,
                'staff_id' => SellerMarketScope::OWNER_STAFF_ID,
                'country' => $country,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
