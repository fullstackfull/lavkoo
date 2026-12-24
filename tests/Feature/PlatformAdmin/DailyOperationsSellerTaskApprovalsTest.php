<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Models\Seller;
use App\Models\SellerRole;
use App\Models\SellerStaff;
use App\Services\Marketplace\SellerPermissionService;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\PlatformAdmin\PlatformSellerTaskApprovals;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\SeedsPlatformMarketData;

/**
 * L2-6 of GCC-20's daily operations, and the last of the six: the platform's decision about one shop's DELEGATED tasks.
 *
 * **This file exists to hold ONE property above all the others**, and it is the property the owner's instruction for level 2 turns on: a decision taken
 * here GRANTS NOTHING. «منع منح صلاحيات إضافية أو تنفيذ إجراءات المستوى الثالث من خلال أي وظيفة من المستوى الثاني.» So three cases are the heart of
 * it and the rest are the ordinary shape of the class:
 *
 *  - {@see test_an_approval_grants_no_permission_a_role_does_not_list} -- a shop whose team is approved for a task still cannot carry it out unless
 *    the shop's own role lists it. An approval is a permission to keep a permission, never a permission.
 *  - {@see test_with_the_switch_off_the_seller_s_own_answers_are_what_they_were_before_this_table_existed} -- every decision withheld, and the seller's
 *    permission machinery answers exactly what it answers in a world with no decision log at all.
 *  - {@see test_the_shop_s_owner_is_never_held_to_a_decision} -- an owner is not a delegate, so no decision about their shop can lock them out of it.
 *
 * Between them, those three say the action is a REQUIREMENT ADDED and never a power given, which is what keeps it inside the class the owner
 * authorised and out of the one he did not.
 */
class DailyOperationsSellerTaskApprovalsTest extends PlatformAdminTestCase
{
    use SeedsPlatformMarketData;

    private const APPROVALS = self::PREFIX . '/seller-task-approvals';

    /** The Saudi shop the seeder gives live products: the one shop a decision may be taken about at all. */
    private const SAUDI_SHOP = 10;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    /**
     * THE SCOPE IS THESE THREE, and every key of the shop's catalogue is classified as in it or out of it.
     *
     * The union is asserted, not only the list: a key added to the seller's permission catalogue later must be put in one of the two lists, so a new
     * delegated power cannot quietly become decidable -- or quietly escape being considered.
     */
    public function test_the_whole_scope_is_these_three_tasks_and_every_key_of_the_catalogue_is_classified(): void
    {
        $this->assertSame(
            ['payouts.request', 'promotions.manage', 'staff.manage'],
            array_keys(PlatformSellerTaskApprovals::TASKS),
            'a task was added to or taken from this action: say what it is, and that deciding about it can only narrow',
        );

        // The catalogue at its widest: one key of it is offered only while a shop may write off a sale its phone could not send.
        config(['gcc.seller.unsent_sales_can_be_written_off' => true]);
        $catalogue = app(SellerPermissionService::class)->allKeys();
        sort($catalogue);
        $classified = array_merge(array_keys(PlatformSellerTaskApprovals::TASKS), array_keys(PlatformSellerTaskApprovals::NOT_IN_SCOPE));
        sort($classified);

        $this->assertSame($catalogue, $classified, "every key of the shop's own catalogue is either in this action's scope or named as out of it");

        foreach (PlatformSellerTaskApprovals::TASKS as $task => $means) {
            $this->assertNotSame('', $means, $task . ' must say what it is');
        }
    }

    public function test_an_operator_of_the_market_decides_one_task_and_the_answer_says_what_the_decision_was(): void
    {
        $operator = $this->operator(countries: ['SA']);

        $first = $this->decide($operator, ['seller_id' => self::SAUDI_SHOP, 'task' => 'payouts.request', 'decision' => 'approved'])->assertOk();

        $this->assertSame('SA', $first->json('data.market'));
        $this->assertSame(self::SAUDI_SHOP, $first->json('data.seller_id'));
        $this->assertSame('payouts.request', $first->json('data.task'));
        $this->assertNull($first->json('data.from'), 'nobody had decided');
        $this->assertSame('approved', $first->json('data.to'));

        $second = $this->decide($operator, [
            'seller_id' => self::SAUDI_SHOP,
            'task' => 'payouts.request',
            'decision' => 'withheld',
            'note' => 'Their finance lead has left',
        ])->assertOk();

        $this->assertSame('approved', $second->json('data.from'), 'the decision says what it WAS');
        $this->assertSame('withheld', $second->json('data.to'));

        $page = $this->getJson(self::APPROVALS . '?market=SA', $this->bearer($operator['token']))->assertOk();

        $this->assertSame(2, $page->json('meta.total'), 'the log is append-only: both decisions are rows');
        $this->assertSame('withheld', $page->json('data.0.decision'), 'newest first');
        $this->assertSame('approved', $page->json('data.1.decision'));
        $this->assertSame($operator['admin']['id'], $page->json('data.0.decided_by'));
        $this->assertSame('Their finance lead has left', $page->json('data.0.note'));
        $this->assertSame(PlatformSellerTaskApprovals::TASKS, $page->json('meta.tasks_in_scope'));
        $this->assertSame(PlatformSellerTaskApprovals::NOT_IN_SCOPE, $page->json('meta.not_in_scope'));
        $this->assertSame(['approved', 'withheld'], $page->json('meta.decisions'));
        $this->assertFalse($page->json('meta.enforced'), 'the switch ships off, and the screen must say so');
    }

    /** Every key outside the three is refused, and the refusal hands back the three rather than making a caller guess. */
    public function test_a_task_outside_the_scope_is_refused_with_the_three_in_the_answer(): void
    {
        $operator = $this->operator(countries: null);

        foreach (array_keys(PlatformSellerTaskApprovals::NOT_IN_SCOPE) as $forbidden) {
            $this->decide($operator, ['seller_id' => self::SAUDI_SHOP, 'task' => $forbidden, 'decision' => 'approved'])
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'task')
                ->assertJsonPath('errors.0.tasks', array_keys(PlatformSellerTaskApprovals::TASKS));
        }

        foreach (['', null, 'everything', 'payouts', ['payouts.request']] as $given) {
            $this->decide($operator, ['seller_id' => self::SAUDI_SHOP, 'task' => $given, 'decision' => 'approved'])
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'task');
        }

        $this->assertSame(0, DB::table(PlatformSellerTaskApprovals::TABLE)->count(), 'the refusals wrote nothing');
    }

    /** There are two decisions and no third: a word nobody declared must not become a row whose meaning nothing reads. */
    public function test_a_decision_that_is_neither_approved_nor_withheld_is_refused(): void
    {
        $operator = $this->operator(countries: null);

        foreach (['', null, 'pending', 'denied', 'yes', 'APPROVED'] as $given) {
            $this->decide($operator, ['seller_id' => self::SAUDI_SHOP, 'task' => 'staff.manage', 'decision' => $given])
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'decision');
        }

        $this->assertSame(0, DB::table(PlatformSellerTaskApprovals::TABLE)->count());
    }

    /**
     * A shop that does not sell in the market gets ONE answer, whichever of the four reasons it is.
     *
     * The Saudi shop asked about in Kuwait, the pending shop, the deleted shop and an id that is nobody all answer the same 404, because telling them
     * apart would let the standing of a particular shop -- or the membership of another market's shop list -- be read off a phone.
     */
    public function test_a_shop_that_does_not_sell_in_the_market_is_refused_and_the_refusal_tells_the_four_apart_from_nothing(): void
    {
        $operator = $this->operator(countries: null);

        foreach ([['KW', self::SAUDI_SHOP], ['AE', 11], ['AE', 12], ['SA', 9999]] as [$market, $sellerId]) {
            $this->postJson(
                self::APPROVALS . '?market=' . $market,
                ['seller_id' => $sellerId, 'task' => 'promotions.manage', 'decision' => 'approved'],
                $this->bearer($operator['token']),
            )
                ->assertStatus(404)
                ->assertJsonPath('errors.0.code', 'shop_not_in_market');
        }

        $this->assertSame(0, DB::table(PlatformSellerTaskApprovals::TABLE)->count());
    }

    /**
     * THE CENTRAL PROPERTY: an approval is a permission to KEEP a permission, never a permission.
     *
     * The switch is on and the shop is approved for every one of the three. A staff member whose role lists none of them still reaches none of them,
     * and a staff member whose role lists one reaches exactly that one. There is no shape of this table that adds anything.
     */
    public function test_an_approval_grants_no_permission_a_role_does_not_list(): void
    {
        config(['gcc.seller.task_approvals' => true]);
        $this->approveEveryTask(sellerId: self::SAUDI_SHOP);

        $permissions = app(SellerPermissionService::class);
        $withNothing = $this->staffOfTheSaudiShop(permissions: []);
        $withOne = $this->staffOfTheSaudiShop(permissions: ['payouts.request']);

        foreach (array_keys(PlatformSellerTaskApprovals::TASKS) as $task) {
            $this->assertFalse($permissions->staffCan($withNothing->id, $task), 'an approval gave ' . $task . ' to a role that does not list it');
        }

        $this->assertTrue($permissions->staffCan($withOne->id, 'payouts.request'));
        $this->assertFalse($permissions->staffCan($withOne->id, 'promotions.manage'));
        $this->assertFalse($permissions->staffCan($withOne->id, 'staff.manage'));
        $this->assertSame(['payouts.request'], $permissions->permissionsOf($withOne->fresh('role')));
    }

    /**
     * With the switch off -- which is how the platform ships -- the seller's own answers are what they were before this table existed.
     *
     * Every one of the three is WITHHELD for this shop while the assertion runs, so the comparison is not "nothing was recorded": it is "something was
     * recorded and nothing reads it". The answers are compared against the same world with the log emptied, which is the world before L2-6.
     */
    public function test_with_the_switch_off_the_seller_s_own_answers_are_what_they_were_before_this_table_existed(): void
    {
        $staff = $this->staffOfTheSaudiShop(permissions: app(SellerPermissionService::class)->allKeys());
        $permissions = app(SellerPermissionService::class);

        $before = $this->whatTheSellerIsAnswered($permissions, $staff);

        $this->withholdEveryTask(sellerId: self::SAUDI_SHOP);
        config(['gcc.seller.task_approvals' => false]);

        $this->assertSame($before, $this->whatTheSellerIsAnswered($permissions, $staff), 'a withheld decision changed what a seller is answered while the switch is off');

        $statements = $this->statementsRunBy(fn () => $permissions->staffCan($staff->id, 'payouts.request'));
        $readTheLog = array_values(array_filter($statements, static fn (string $sql): bool => str_contains($sql, PlatformSellerTaskApprovals::TABLE)));

        $this->assertSame([], $readTheLog, 'the decision log was read while the switch is off: off must be answered before anything is asked');
        $this->assertNotSame([], $statements, 'the permission check ran no query at all, so the assertion above proves nothing');
    }

    /** With the switch on, the owner's delegation is necessary and no longer sufficient: silence refuses, and an approval restores one task. */
    public function test_with_the_switch_on_the_shop_s_own_permission_is_necessary_and_no_longer_sufficient(): void
    {
        config(['gcc.seller.unsent_sales_can_be_written_off' => true]);
        $permissions = app(SellerPermissionService::class);
        $staff = $this->staffOfTheSaudiShop(permissions: $permissions->allKeys());

        config(['gcc.seller.task_approvals' => true]);

        foreach (array_keys(PlatformSellerTaskApprovals::TASKS) as $task) {
            $this->assertFalse($permissions->staffCan($staff->id, $task), 'a task with no decision recorded was reached: silence must refuse');
        }

        foreach (array_keys(PlatformSellerTaskApprovals::NOT_IN_SCOPE) as $untouched) {
            $this->assertTrue($permissions->staffCan($staff->id, $untouched), $untouched . ' is outside this action and must be untouched by it');
        }

        $this->decide($this->operator(countries: null), ['seller_id' => self::SAUDI_SHOP, 'task' => 'promotions.manage', 'decision' => 'approved'])->assertOk();

        $this->assertTrue($permissions->staffCan($staff->id, 'promotions.manage'));
        $this->assertFalse($permissions->staffCan($staff->id, 'payouts.request'), 'one approval approved all three');
    }

    /** An owner is not a delegate, so no decision about their shop can lock them out of their own shop. */
    public function test_the_shop_s_owner_is_never_held_to_a_decision(): void
    {
        config(['gcc.seller.task_approvals' => true]);
        $this->withholdEveryTask(sellerId: self::SAUDI_SHOP);

        $owner = SellerPrincipal::owner(Seller::find(self::SAUDI_SHOP));

        foreach (array_keys(PlatformSellerTaskApprovals::TASKS) as $task) {
            $this->assertTrue($owner->can($task), 'a decision about a shop refused the shop its own ' . $task);
        }
    }

    public function test_another_market_and_an_employee_of_another_market_are_both_refused(): void
    {
        $kuwait = $this->operator(countries: ['KW']);
        $body = ['seller_id' => self::SAUDI_SHOP, 'task' => 'payouts.request', 'decision' => 'approved'];

        foreach ([['GET', self::APPROVALS . '?market=SA'], ['POST', self::APPROVALS . '?market=SA']] as [$method, $uri]) {
            $this->json($method, $uri, $body, $this->bearer($kuwait['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'market_not_allowed');
        }

        foreach ([['GET', self::APPROVALS . '?market=all'], ['POST', self::APPROVALS]] as [$method, $uri]) {
            $this->json($method, $uri, $body, $this->bearer($kuwait['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'one_market_only');
        }

        $this->assertSame(0, DB::table(PlatformSellerTaskApprovals::TABLE)->count());
    }

    public function test_a_level_one_grant_holding_every_capability_reaches_neither_half(): void
    {
        $monitor = $this->operator(countries: null, level: PlatformAdminGrant::LEVEL_MONITOR);
        $body = ['seller_id' => self::SAUDI_SHOP, 'task' => 'payouts.request', 'decision' => 'approved'];

        foreach ([['GET', self::APPROVALS . '?market=SA'], ['POST', self::APPROVALS . '?market=SA']] as [$method, $uri]) {
            $this->json($method, $uri, $body, $this->bearer($monitor['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'level_not_allowed');
        }

        $this->assertSame(0, DB::table(PlatformSellerTaskApprovals::TABLE)->count());
    }

    /** The key is apart from `sellers`: being shown which shops sell in a market is not being trusted to decide what their teams may do in it. */
    public function test_the_capability_is_asked_for_as_well_as_the_level_and_the_sellers_read_does_not_buy_it(): void
    {
        foreach ([
            array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [PlatformAdminGrant::CAPABILITY_SELLER_TASK_APPROVALS])),
            ['markets', PlatformAdminGrant::CAPABILITY_SELLERS],
        ] as $capabilities) {
            $withoutTheKey = $this->operator(countries: null, capabilities: $capabilities);

            $this->decide($withoutTheKey, ['seller_id' => self::SAUDI_SHOP, 'task' => 'payouts.request', 'decision' => 'approved'])
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'capability_not_allowed')
                ->assertJsonPath('errors.0.capability', PlatformAdminGrant::CAPABILITY_SELLER_TASK_APPROVALS);
        }
    }

    public function test_without_a_second_factor_proved_minutes_ago_the_decision_is_refused_and_the_read_is_not(): void
    {
        config(['gcc.platform_admin.mfa.required' => true]);

        $stale = $this->operator(countries: null, tokenOverrides: ['mfa_method' => 'totp']);

        $this->decide($stale, ['seller_id' => self::SAUDI_SHOP, 'task' => 'payouts.request', 'decision' => 'approved'])
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'step_up_required');

        $this->getJson(self::APPROVALS . '?market=SA', $this->bearer($stale['token']))->assertOk();

        DB::table('platform_admin_tokens')->where('token_hash', hash('sha256', $stale['token']))->update(['stepped_up_at' => now()]);

        $this->decide($stale, ['seller_id' => self::SAUDI_SHOP, 'task' => 'payouts.request', 'decision' => 'approved'])->assertOk();
    }

    /**
     * The act writes to its own table and to nothing else -- above all not to a role, a staff row or a platform grant.
     *
     * That is the line between this act and the class above it. Writing a role would be GRANTING, which is exactly what the owner's instruction
     * forbids a level-2 function from doing, and writing a platform grant would be handing out capabilities of this API.
     */
    public function test_the_decision_writes_to_its_own_table_and_never_to_a_role_a_staff_row_or_a_grant(): void
    {
        $operator = $this->operator(countries: null);
        $this->staffOfTheSaudiShop(permissions: ['orders.view']);

        $before = [
            'seller_roles' => DB::table('seller_roles')->orderBy('id')->get()->toJson(),
            'seller_staff' => DB::table('seller_staff')->orderBy('id')->get()->toJson(),
            'sellers' => DB::table('sellers')->orderBy('id')->get()->toJson(),
            'platform_admin_grants' => DB::table('platform_admin_grants')->orderBy('id')->get()->toJson(),
        ];

        $this->decide($operator, ['seller_id' => self::SAUDI_SHOP, 'task' => 'staff.manage', 'decision' => 'approved'])->assertOk();

        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), 'the act wrote to ' . $table);
        }

        $this->assertSame(1, DB::table(PlatformSellerTaskApprovals::TABLE)->count());
    }

    /** The trail names the task, the shop and the ROW, and carries not a word of the operator's note. */
    public function test_the_audit_line_names_the_task_the_shop_and_the_row_and_not_the_note(): void
    {
        $operator = $this->operator(countries: ['SA']);

        $this->decide($operator, [
            'seller_id' => self::SAUDI_SHOP,
            'task' => 'payouts.request',
            'decision' => 'withheld',
            'note' => 'Omar asked us to hold this while the handover finishes',
        ])->assertOk();

        $line = DB::table('platform_admin_audit_logs')->where('action', 'seller_task_approvals.decide')->latest('id')->first();
        $this->assertNotNull($line, 'the act wrote a line of the trail');
        $this->assertSame('SA', $line->market);
        $this->assertSame(
            [
                'after' => ['decision' => 'withheld'],
                'approval_id' => (int) DB::table(PlatformSellerTaskApprovals::TABLE)->latest('id')->value('id'),
                'before' => ['decision' => null],
                'decision' => 'withheld',
                'params' => ['market' => 'SA'],
                'seller_id' => self::SAUDI_SHOP,
                'status' => 200,
                'task' => 'payouts.request',
            ],
            $this->sortedByKey((array) json_decode((string) $line->context, true)),
        );
        $this->assertStringNotContainsString('Omar', (string) $line->context, 'the trail holds the note that was written');
    }

    /** Before the migration both halves say it is unavailable, rather than reading a table that is not there. */
    public function test_before_the_migration_both_halves_answer_that_the_service_is_unavailable(): void
    {
        $operator = $this->operator(countries: null);
        $this->rollBackPlatformAdminLevelTwoMigrations();

        foreach ([['GET', self::APPROVALS . '?market=SA'], ['POST', self::APPROVALS . '?market=SA']] as [$method, $uri]) {
            $this->json($method, $uri, ['seller_id' => self::SAUDI_SHOP, 'task' => 'payouts.request', 'decision' => 'approved'], $this->bearer($operator['token']))
                ->assertStatus(503)
                ->assertJsonPath('errors.0.code', 'seller_task_approvals_not_migrated');
        }
    }

    /** With the switch on and the migration not run, a seller's team is answered exactly what it was: inert until its table exists. */
    public function test_with_the_switch_on_and_no_table_the_seller_s_team_is_answered_what_it_always_was(): void
    {
        $permissions = app(SellerPermissionService::class);
        $staff = $this->staffOfTheSaudiShop(permissions: $permissions->allKeys());
        $before = $this->whatTheSellerIsAnswered($permissions, $staff);

        $this->rollBackPlatformAdminLevelTwoMigrations();
        config(['gcc.seller.task_approvals' => true]);

        $this->assertSame($before, $this->whatTheSellerIsAnswered($permissions, $staff), 'a host serving before the migration lost three tasks');
    }

    /** What the seller's own permission machinery answers about one staff member, as one comparable value. */
    private function whatTheSellerIsAnswered(SellerPermissionService $permissions, SellerStaff $staff): string
    {
        $answers = ['permissions' => $permissions->permissionsOf($staff->fresh('role'))];

        foreach ($permissions->allKeys() as $key) {
            $answers['staffCan'][$key] = $permissions->staffCan($staff->id, $key);
            $answers['roleHas'][$key] = $permissions->roleHas($staff->fresh('role')->role, $key);
        }

        $answers['permissionsOfRole'] = $permissions->permissionsOfRole(self::SAUDI_SHOP, $staff->seller_role_id);

        return (string) json_encode($answers);
    }

    /** @param list<string> $permissions */
    private function staffOfTheSaudiShop(array $permissions): SellerStaff
    {
        $role = SellerRole::create([
            'seller_id' => self::SAUDI_SHOP,
            'name' => 'Team ' . count($permissions),
            'permissions' => $permissions,
            'status' => SellerRole::STATUS_ACTIVE,
        ]);

        return SellerStaff::create([
            'seller_id' => self::SAUDI_SHOP,
            'seller_role_id' => $role->id,
            'name' => 'A member of the team',
            'status' => SellerStaff::STATUS_ACTIVE,
        ]);
    }

    private function approveEveryTask(int $sellerId): void
    {
        $this->recordEveryTask(sellerId: $sellerId, decision: PlatformSellerTaskApprovals::APPROVED);
    }

    private function withholdEveryTask(int $sellerId): void
    {
        $this->recordEveryTask(sellerId: $sellerId, decision: PlatformSellerTaskApprovals::WITHHELD);
    }

    private function recordEveryTask(int $sellerId, string $decision): void
    {
        foreach (array_keys(PlatformSellerTaskApprovals::TASKS) as $task) {
            DB::table(PlatformSellerTaskApprovals::TABLE)->insert([
                'storefront_country' => 'SA',
                'seller_id' => $sellerId,
                'task' => $task,
                'decision' => $decision,
                'decided_by' => 1,
                'decided_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @param array<string, mixed> $body */
    private function decide(array $operator, array $body, string $market = 'SA'): TestResponse
    {
        return $this->postJson(self::APPROVALS . '?market=' . $market, $body, $this->bearer($operator['token']));
    }

    /**
     * @param list<string>|null $countries
     * @param list<string>|null $capabilities
     * @param array<string, mixed> $tokenOverrides
     *
     * @return array{admin: array<string, mixed>, token: string}
     */
    private function operator(?array $countries, int $level = PlatformAdminGrant::LEVEL_DAILY_OPERATIONS, ?array $capabilities = null, array $tokenOverrides = []): array
    {
        $admin = $this->platformAdmin($countries, grantOverrides: [
            'level' => $level,
            'capabilities' => json_encode($capabilities ?? PlatformAdminGrant::CAPABILITIES),
        ]);

        return ['admin' => $admin, 'token' => $this->mintToken($admin, $tokenOverrides)];
    }
}
