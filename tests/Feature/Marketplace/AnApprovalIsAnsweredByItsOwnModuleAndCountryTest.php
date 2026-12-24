<?php

namespace Tests\Feature\Marketplace;

use App\Models\ApprovalDecision;
use App\Models\ApprovalRequest;
use App\Models\VendorPayoutRequest;
use App\Services\ApprovalEngine;
use App\Services\Approvals\ApprovalAccess;
use App\Services\Approvals\ApprovalInbox;
use App\Services\Approvals\GuardedAction;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use ReflectionClass;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\DrivesASecondApprover;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Who may answer a request of the approvals inbox (g:297): an administrator who holds the module AND the country of what is being approved, and
 * never the person who asked for it.
 *
 * The inbox is one queue for every workflow of the platform: a shop's payout, a refund, a role, a key. So the module that opens the page says
 * nothing about the request on it. Everything here goes through the inbox's own two routes, and what each employee may see on the page is what
 * they may answer.
 */
class AnApprovalIsAnsweredByItsOwnModuleAndCountryTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use DrivesASecondApprover;
    use RestoresLanguageFiles;

    private const INBOX = '/admin/marketplace/approvals';

    private const MASTER = 1;

    /** Employees of the marketplace: one of every market, one of Kuwait and one of the default store's. */
    private const MARKETPLACE = 10;

    private const MARKETPLACE_OF_KUWAIT = 11;

    private const MARKETPLACE_OF_THE_DEFAULT_STORE = 12;

    /** Employees of the orders: two of every market, one of Kuwait and one of the Emirates. */
    private const ORDERS = 20;

    private const MORE_ORDERS = 21;

    private const ORDERS_OF_KUWAIT = 22;

    private const ORDERS_OF_THE_EMIRATES = 23;

    /** Another employee of the orders, who asks and answers nothing here. */
    private const THE_ONE_WHO_ASKED = 24;

    /** The shop whose payout waits. An employee of the marketplace has the same number, and is not the shop. */
    private const THE_SHOP = 10;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openThePanel();
        foreach (['2026_11_25_100000_add_storefront_country_to_products', '2026_11_28_100000_create_admin_country_scopes_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        StaffCountryScope::forgetTheSchema();
        config()->set(StaffCountryScope::SWITCH, true);
        DB::table('admin_roles')->insert([
            ['id' => 10, 'name' => 'Marketplace', 'module_access' => json_encode(['marketplace']), 'status' => 1],
            ['id' => 20, 'name' => 'Orders', 'module_access' => json_encode(['orders']), 'status' => 1],
        ]);
        $this->anEmployee(self::MARKETPLACE, role: 10);
        $this->anEmployee(self::MARKETPLACE_OF_KUWAIT, role: 10, countries: ['KW']);
        $this->anEmployee(self::MARKETPLACE_OF_THE_DEFAULT_STORE, role: 10, countries: ['SA']);
        $this->anEmployee(self::ORDERS, role: 20);
        $this->anEmployee(self::MORE_ORDERS, role: 20);
        $this->anEmployee(self::ORDERS_OF_KUWAIT, role: 20, countries: ['KW']);
        $this->anEmployee(self::ORDERS_OF_THE_EMIRATES, role: 20, countries: ['AE']);
        $this->anEmployee(self::THE_ONE_WHO_ASKED, role: 20);
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'US dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'status' => 1],
            ['id' => 2, 'name' => 'Saudi riyal', 'code' => 'SAR', 'symbol' => 'SR', 'exchange_rate' => 1, 'status' => 1],
        ]);
        $this->theShopSets('system_default_currency', 2);
        $this->theShopSets('second_approver_refund_amount_kwd', 100);
    }

    protected function tearDown(): void
    {
        StaffCountryScope::forgetTheSchema();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the module of what is approved -----------------------------------------------------------------------------------

    /** The marketplace module opened this page and with it every request there was. It answers for its shops' payouts and for nothing else. */
    public function test_a_refund_is_answered_by_the_module_of_the_refund_and_not_by_the_module_of_the_inbox(): void
    {
        $refund = $this->aRefundWaits(country: 'KW');

        $this->isRefused(by: self::MARKETPLACE, request: $refund, why: translate('this_request_belongs_to_a_module_you_do_not_manage'));
        $this->isApproved(by: self::ORDERS, request: $refund);
    }

    public function test_a_shops_payout_is_answered_by_the_marketplace_module_only(): void
    {
        $payout = $this->aPayoutWaits();

        $this->isRefused(by: self::ORDERS, request: $payout, why: translate('this_request_belongs_to_a_module_you_do_not_manage'));
        $this->isApproved(by: self::MARKETPLACE, request: $payout);
    }

    /** Where a route takes any one of several modules, any one of them answers for it. */
    public function test_a_change_that_several_modules_may_make_is_answered_by_any_of_them(): void
    {
        $change = $this->aChangeWaits(permission: 'people,orders');

        $this->isRefused(by: self::MARKETPLACE, request: $change, why: translate('this_request_belongs_to_a_module_you_do_not_manage'));
        $this->isApproved(by: self::ORDERS, request: $change);
    }

    public function test_a_role_that_was_switched_off_answers_nothing(): void
    {
        $refund = $this->aRefundWaits(country: 'KW');
        DB::table('admin_roles')->where('id', 20)->update(['status' => 0]);

        $this->signedInAs(self::ORDERS)->post(self::INBOX . "/{$refund->id}/approve");

        $this->assertTrue($refund->fresh()->isPending());
    }

    // ---- the country of what is approved ----------------------------------------------------------------------------------

    public function test_a_refund_of_kuwait_is_answered_by_whoever_works_with_kuwait(): void
    {
        $refund = $this->aRefundWaits(country: 'KW');

        $this->isRefused(by: self::ORDERS_OF_THE_EMIRATES, request: $refund, why: translate('this_request_belongs_to_a_market_you_do_not_manage'));
        $this->isApproved(by: self::ORDERS_OF_KUWAIT, request: $refund);
    }

    /** What belongs to no one market belongs to all of them, and an employee of one of them does not speak for the others. */
    public function test_what_belongs_to_no_one_market_is_answered_by_somebody_of_every_market(): void
    {
        $change = $this->aRefundWaits(country: null);

        $this->isRefused(by: self::ORDERS_OF_KUWAIT, request: $change, why: translate('this_request_belongs_to_a_market_you_do_not_manage'));
        $this->isApproved(by: self::ORDERS, request: $change);
    }

    /** While no shop is granted markets its money is the default store's, which is how the withdrawal screens read it too. */
    public function test_a_payout_is_of_the_market_its_shops_money_belongs_to(): void
    {
        $payout = $this->aPayoutWaits();

        $this->isRefused(by: self::MARKETPLACE_OF_KUWAIT, request: $payout, why: translate('this_request_belongs_to_a_market_you_do_not_manage'));
        $this->isApproved(by: self::MARKETPLACE_OF_THE_DEFAULT_STORE, request: $payout);
    }

    /** A country of an employee may name a role that takes away from their own (g:254): what that role does not hold, they do not answer for there. */
    public function test_a_country_whose_role_lacks_the_module_is_not_answered_for(): void
    {
        (require database_path('migrations/2027_02_21_140700_let_a_staff_country_scope_name_a_role.php'))->up();
        StaffCountryScope::forgetTheSchema();
        config()->set(StaffCountryScope::COUNTRY_ROLES, true);
        $this->anEmployee(30, role: 20, countries: ['AE', 'KW']);
        DB::table(StaffCountryScope::TABLE)->where(['admin_id' => 30, 'country' => 'KW'])->update([StaffCountryScope::ROLE => 10]);
        $requests = ['kuwait' => $this->aRefundWaits(country: 'KW'), 'emirates' => $this->aRefundWaits(country: 'AE')];

        $this->assertSame(['emirates'], $this->shownTo(30, $requests));
        $this->isRefused(by: 30, request: $requests['kuwait'], why: translate('this_request_belongs_to_a_module_you_do_not_manage'));
        $this->isApproved(by: 30, request: $requests['emirates']);
    }

    // ---- the person who asked, and one decision per request ----------------------------------------------------------------

    public function test_nobody_answers_what_they_asked_for_themselves_not_even_the_master_account(): void
    {
        foreach ([self::ORDERS, self::MASTER] as $asker) {
            $theirs = $this->aRefundWaits(country: 'KW', askedBy: $asker);

            $this->isRefused(by: $asker, request: $theirs, why: translate('the_person_who_requested_cannot_approve'));
            $this->signedInAs($asker)->post(self::INBOX . "/{$theirs->id}/reject");
            $this->assertTrue($theirs->fresh()->isPending(), 'nor do they turn it down in the name of the second person');
        }

        $this->isApproved(by: self::ORDERS, request: $theirs);
    }

    /** A shop and an employee may have the same number, and the shop's request is not the employee's own. */
    public function test_a_shop_with_the_number_of_an_employee_is_not_that_employee(): void
    {
        $payout = $this->aPayoutWaits(shop: self::MARKETPLACE);

        $this->isApproved(by: self::MARKETPLACE, request: $payout);
    }

    public function test_a_request_is_decided_once(): void
    {
        $approved = $this->aRefundWaits(country: 'KW');
        $this->isApproved(by: self::ORDERS, request: $approved);
        $this->signedInAs(self::MORE_ORDERS)->post(self::INBOX . "/{$approved->id}/reject");
        $this->signedInAs(self::MORE_ORDERS)->post(self::INBOX . "/{$approved->id}/approve");
        $this->assertSame([ApprovalRequest::STATUS_APPROVED, 1], [$approved->fresh()->status, $approved->fresh()->approvals_count]);

        $rejected = $this->aRefundWaits(country: 'KW');
        $this->signedInAs(self::ORDERS)->post(self::INBOX . "/{$rejected->id}/reject", ['note' => 'not agreed']);
        $this->signedInAs(self::MORE_ORDERS)->post(self::INBOX . "/{$rejected->id}/approve");
        $this->assertSame([ApprovalRequest::STATUS_REJECTED, 'not agreed'], [$rejected->fresh()->status, $rejected->fresh()->decision_note]);

        $this->assertSame(
            [[$approved->id, self::ORDERS, 'approve'], [$rejected->id, self::ORDERS, 'reject']],
            ApprovalDecision::query()->orderBy('id')->get()->map(static fn (ApprovalDecision $one): array => [$one->approval_request_id, (int) $one->actor_id, $one->decision])->all(),
        );
    }

    /** Where two people have to agree, one of them does not do it twice. */
    public function test_one_person_counts_once(): void
    {
        $change = $this->aRefundWaits(country: 'KW', approvals: 2);

        $this->signedInAs(self::ORDERS)->post(self::INBOX . "/{$change->id}/approve");
        $this->isRefused(by: self::ORDERS, request: $change, why: translate('already_decided_by_this_actor'));
        $this->isApproved(by: self::MORE_ORDERS, request: $change);
    }

    public function test_a_request_that_does_not_exist_is_answered_in_words(): void
    {
        $this->assertStringContainsString(translate('approval_request_not_found'), $this->toldBy($this->signedInAs(self::MASTER)->post(self::INBOX . '/999/approve')));
    }

    // ---- the page ---------------------------------------------------------------------------------------------------------

    public function test_the_page_shows_what_an_administrator_may_answer_and_what_they_asked_for(): void
    {
        $requests = [
            'payout' => $this->aPayoutWaits(),
            'kuwait' => $this->aRefundWaits(country: 'KW'),
            'emirates' => $this->aRefundWaits(country: 'AE'),
            'everywhere' => $this->aRefundWaits(country: null),
            'theirs' => $this->aRefundWaits(country: 'AE', askedBy: self::ORDERS_OF_KUWAIT),
        ];

        $this->assertSame(['payout', 'kuwait', 'emirates', 'everywhere', 'theirs'], $this->shownTo(self::MASTER, $requests));
        $this->assertSame(['payout'], $this->shownTo(self::MARKETPLACE, $requests));
        $this->assertSame([], $this->shownTo(self::MARKETPLACE_OF_KUWAIT, $requests));
        $this->assertSame(['kuwait', 'emirates', 'everywhere', 'theirs'], $this->shownTo(self::ORDERS, $requests));
        $this->assertSame(['kuwait', 'theirs'], $this->shownTo(self::ORDERS_OF_KUWAIT, $requests));
        $this->assertSame(['emirates', 'theirs'], $this->shownTo(self::ORDERS_OF_THE_EMIRATES, $requests));
    }

    /** Their own request is there to be followed, with a sentence where the buttons of the others are. */
    public function test_their_own_request_has_no_button_to_press(): void
    {
        $theirs = $this->aRefundWaits(country: 'KW', askedBy: self::ORDERS);
        $another = $this->aRefundWaits(country: 'KW', askedBy: self::MORE_ORDERS);

        $page = $this->signedInAs(self::ORDERS)->get(self::INBOX)->assertOk()->getContent();

        $this->assertStringNotContainsString(route('admin.marketplace.approvals.approve', $theirs->id), $page);
        $this->assertStringContainsString(translate('you_asked_for_this_so_another_administrator_answers'), $page);
        $this->assertStringContainsString(route('admin.marketplace.approvals.approve', $another->id), $page);
        $this->assertStringContainsString('Employee ' . self::MORE_ORDERS, $page, 'and the others say who asked');
        $this->assertStringContainsString('120.000 KWD', $page, 'an amount is printed in its own currency, to the last of its decimals');
    }

    /** A request nobody answered in time leaves the queue and is found under a name of its own. */
    public function test_a_request_nobody_answered_in_time_leaves_the_queue(): void
    {
        $refund = $this->aRefundWaits(country: 'KW');
        $payout = $this->aPayoutWaits();

        $this->travel(25)->hours();

        $this->assertSame(['payout'], $this->shownTo(self::MASTER, ['refund' => $refund, 'payout' => $payout]), 'a payout has no end and stays');
        $this->assertStringContainsString($refund->reference, $this->signedInAs(self::MASTER)->get(self::INBOX . '?status=lapsed')->getContent());
    }

    // ---- whom the page is open to -----------------------------------------------------------------------------------------

    public function test_while_nothing_asks_for_a_second_person_the_page_is_the_marketplaces_as_it_always_was(): void
    {
        $this->theShopSets('second_approver_refund_amount_kwd', 0);

        $this->signedInAs(self::MARKETPLACE)->get(self::INBOX)->assertOk();
        $this->signedInAs(self::ORDERS)->get(self::INBOX)->assertRedirect(route('admin.dashboard.index'));
        $this->assertFalse($this->isInTheMenuOf(self::ORDERS));
    }

    public function test_once_something_does_whoever_may_answer_finds_the_page_in_their_menu(): void
    {
        $this->signedInAs(self::ORDERS)->get(self::INBOX)->assertOk();
        $this->assertTrue($this->isInTheMenuOf(self::ORDERS), 'the marketplace section is not drawn for them');
        $this->assertFalse($this->isInTheMenuOf(self::MARKETPLACE), 'and lists the page already for whoever it is drawn for');

        $this->signedInAs(2)->get(self::INBOX)->assertRedirect(route('admin.dashboard.index'));
        $this->assertFalse($this->isInTheMenuOf(2), 'the catalog guards nothing that a second person approves');
    }

    /**
     * A change is answered by the module of its own route, so the holder of that module has to get as far as this page. The routes are read out
     * of the route table: the ones that name the middleware, and the ones of a controller that asks for itself.
     */
    public function test_the_page_opens_for_the_module_of_every_change_that_can_wait(): void
    {
        $modules = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => $this->mayAskASecondPerson(route: $route))
            ->flatMap(static fn (RoutingRoute $route): array => ApprovalAccess::modulesOf(route: $route))
            ->unique()->sort()->values()->all();

        $this->assertSame([], array_values(array_diff($modules, ApprovalAccess::MODULES_OF_THE_INBOX)), 'whoever holds one of these may decide and cannot open the page');
        $this->assertSame([], array_values(array_diff(['orders', 'people', 'system_settings', '3rd_party_setup', 'storefront_lifecycle'], $modules)), 'the walk reads the routes');
    }

    // ---- what the tests build and read -------------------------------------------------------------------------------------

    private function mayAskASecondPerson(RoutingRoute $route): bool
    {
        $controller = Str::before($route->getActionName(), '@');
        $isAChange = str_starts_with($route->uri(), 'admin/') && array_diff($route->methods(), ['GET', 'HEAD']) !== [];
        $namesTheMiddleware = array_filter($route->middleware(), static fn ($one): bool => is_string($one) && str_starts_with($one, 'second_approver:')) !== [];
        $asksForItself = is_subclass_of($controller, Controller::class)
            && str_contains((string) file_get_contents((string) (new ReflectionClass($controller))->getFileName()), 'use App\\Services\\Approvals\\');

        return $isAChange && ($namesTheMiddleware || $asksForItself);
    }

    private function aRefundWaits(?string $country, int $askedBy = self::THE_ONE_WHO_ASKED, int $approvals = 1): ApprovalRequest
    {
        return $this->aChangeWaits(permission: 'orders', country: $country, askedBy: $askedBy, approvals: $approvals);
    }

    private function aChangeWaits(string $permission, ?string $country = null, int $askedBy = self::THE_ONE_WHO_ASKED, int $approvals = 1): ApprovalRequest
    {
        return app(ApprovalEngine::class)->open(
            workflow: GuardedAction::Refund->workflow(),
            amount: 120.0,
            requiredApprovals: $approvals,
            requestedBy: $askedBy,
            requestedByType: 'admin',
            payload: ['operation' => 'refund_desk'],
            note: self::WHY,
            currency: 'KWD',
            permission: $permission,
            country: $country,
            expiresAt: now()->addDay(),
        );
    }

    /** A shop's payout as `PayoutService` asks for its second person: it names its shop and neither a module nor a country. */
    private function aPayoutWaits(int $shop = self::THE_SHOP): ApprovalRequest
    {
        return app(ApprovalEngine::class)->open(
            workflow: 'payout',
            subject: ['type' => VendorPayoutRequest::class, 'id' => 1],
            amount: 5000.0,
            requestedBy: $shop,
            requestedByType: 'seller',
        );
    }

    private function isRefused(int $by, ApprovalRequest $request, string $why): void
    {
        $answer = $this->approvedBy($by, $request);

        $this->assertStringContainsString($why, $this->toldBy($answer));
        $this->assertTrue($request->fresh()->isPending(), "employee {$by} may not decide this request");
    }

    private function isApproved(int $by, ApprovalRequest $request): void
    {
        $this->approvedBy($by, $request);

        $this->assertTrue($request->fresh()->isApproved(), "employee {$by} holds the module and the country of this request");
    }

    /**
     * @param array<string, ApprovalRequest> $requests
     * @return list<string> the names of those the employee finds on the page
     */
    private function shownTo(int $admin, array $requests): array
    {
        $page = $this->pageOf($admin)->getContent();

        return array_keys(array_filter($requests, static fn (ApprovalRequest $request): bool => str_contains($page, $request->reference)));
    }

    private function pageOf(int $admin): TestResponse
    {
        return $this->signedInAs($admin)->get(self::INBOX)->assertOk();
    }

    private function isInTheMenuOf(int $admin): bool
    {
        $this->signedInAs($admin);

        return app()->make(ApprovalInbox::class)->needsItsOwnEntry(admin: auth('admin')->user());
    }

    /** @param list<string> $countries none at all is an employee of every market */
    private function anEmployee(int $id, int $role, array $countries = []): void
    {
        DB::table('admins')->insert(['id' => $id, 'name' => "Employee {$id}", 'email' => "employee-{$id}@example.test", 'admin_role_id' => $role, 'status' => 1]);

        foreach ($countries as $country) {
            DB::table(StaffCountryScope::TABLE)->insert(['admin_id' => $id, 'country' => $country]);
        }
    }
}
