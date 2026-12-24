<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsPlatformStaffWorld;

/**
 * L2-1 of GCC-20's daily operations, from the interface through the API to the database: assigning one market's support issue to a named employee.
 *
 * It is the first act of this API that changes business data, so this file asks of it everything the owner asked for on 2026-12-20, and asks it of the
 * ACT and not of the plumbing:
 *
 *  - the act succeeds for an operator of that market, and the row and the trail both say what moved;
 *  - **an operator of another country is refused**, and so is an employee of another market, which is the isolation a market check alone would miss;
 *  - **a level-1 grant holding EVERY capability is refused**, which is the owner's "the new permissions are not given to the old ones" -- a capability
 *    and a level are two different questions and both are asked;
 *  - a grant at a level this build does not implement is refused rather than read as a higher one;
 *  - a session that has not proved its second factor minutes ago is refused;
 *  - the write touches three columns and no permission of anybody;
 *  - and what the customer wrote never leaves the platform through it.
 */
class DailyOperationsSupportIssuesTest extends PlatformAdminTestCase
{
    use BuildsPlatformStaffWorld;

    private const LIST = self::PREFIX . '/support-issues';

    private const ASSIGN = self::PREFIX . '/support-issues/%d/assignee';

    /** Every capability there is, so that what refuses an act below is never a missing READ. */
    private const EVERY_CAPABILITY = PlatformAdminGrant::CAPABILITIES;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffCountryTable();
    }

    public function test_an_operator_of_the_market_assigns_an_issue_and_the_row_and_the_trail_both_say_what_moved(): void
    {
        $issue = $this->issueOf(market: 'KW');
        $employee = $this->makeAdmin();
        $operator = $this->operator(countries: ['KW']);

        $response = $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $employee['id']], $this->bearer($operator['token']))->assertOk();

        $this->assertSame(
            ['id' => $issue, 'market' => 'KW', 'from' => null, 'to' => $employee['id']],
            $response->json('data'),
            'the answer says the issue, its market and who it went from and to',
        );

        $row = DB::table('support_tickets')->where('id', $issue)->first();
        $this->assertSame($employee['id'], (int) $row->assigned_admin_id);
        $this->assertSame($operator['admin']['id'], (int) $row->assigned_by);
        $this->assertNotNull($row->assigned_at);

        $line = DB::table('platform_admin_audit_logs')->where('action', 'support_issues.assign')->latest('id')->first();
        $this->assertNotNull($line, 'the act wrote a line of the trail');
        $this->assertSame('KW', $line->market, 'the line names the market the act was in');
        $this->assertSame(
            [
                'after' => ['assigned_to' => $employee['id']],
                'before' => ['assigned_to' => null],
                'from' => null,
                'issue_id' => $issue,
                'params' => ['id' => (string) $issue],
                'status' => 200,
                'to' => $employee['id'],
            ],
            $this->sortedByKey((array) json_decode((string) $line->context, true)),
            'the line says what the assignment moved, and carries nothing the request sent beyond the id',
        );
    }

    public function test_an_issue_of_another_country_is_refused_to_an_operator_who_may_not_see_that_market(): void
    {
        $issue = $this->issueOf(market: 'AE');
        $employee = $this->makeAdmin();
        $kuwait = $this->operator(countries: ['KW']);

        $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $employee['id']], $this->bearer($kuwait['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'market_not_allowed');

        $this->assertNull(DB::table('support_tickets')->where('id', $issue)->value('assigned_admin_id'), 'the refusal assigned nothing');

        $this->getJson(self::LIST . '?market=AE', $this->bearer($kuwait['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'market_not_allowed');
    }

    /**
     * THE OWNER'S SECOND POINT, as a test: a capability is not a level.
     *
     * The grant below holds every capability this API has, the six of daily operations included, and its level is 1. It reaches every READ of the API
     * and not one ACT -- so giving an operator the new keys does not make a monitor an operator, which is what "do not give the new permissions to the
     * old capabilities automatically" has to mean in code.
     */
    public function test_a_level_one_grant_holding_every_capability_reaches_no_act_of_daily_operations(): void
    {
        $issue = $this->issueOf(market: 'KW');
        $monitor = $this->operator(countries: ['KW'], level: PlatformAdminGrant::LEVEL_MONITOR);

        foreach ([['GET', self::LIST . '?market=KW', []], ['POST', sprintf(self::ASSIGN, $issue), ['assignee_id' => $this->makeAdmin()['id']]]] as [$method, $uri, $body]) {
            $this->json($method, $uri, $body, $this->bearer($monitor['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'level_not_allowed')
                ->assertJsonPath('errors.0.level_required', PlatformAdminGrant::LEVEL_DAILY_OPERATIONS)
                ->assertJsonPath('errors.0.level_held', PlatformAdminGrant::LEVEL_MONITOR);
        }

        $this->assertNull(DB::table('support_tickets')->where('id', $issue)->value('assigned_admin_id'));

        // And the same grant still reads every READ of the API, so nothing of level 1 was taken away to make this true.
        $this->getJson(self::PREFIX . '/me', $this->bearer($monitor['token']))->assertOk();
        $this->getJson(self::PREFIX . '/alerts?market=KW', $this->bearer($monitor['token']))->assertOk();
    }

    /**
     * A row at level 3 -- which the console and the service both refuse, so only a restored dump or a SQL client could have written it -- is REFUSED by
     * the level gate rather than read as "higher than 2". The gate asks membership of the grantable levels first and only then whether the level is
     * high enough, which is why a level nobody implemented buys nothing anywhere, exactly as `LevelsTwoAndThreeAreNotBuiltTest` says.
     */
    public function test_a_level_this_build_does_not_implement_is_refused_rather_than_read_as_a_higher_one(): void
    {
        $issue = $this->issueOf(market: 'KW');

        foreach ([3, 4, 99] as $level) {
            $outOfBand = $this->operator(countries: ['KW'], level: $level);

            $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $this->makeAdmin()['id']], $this->bearer($outOfBand['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'level_not_allowed')
                ->assertJsonPath('errors.0.level_held', $level);
        }

        $this->assertNull(DB::table('support_tickets')->where('id', $issue)->value('assigned_admin_id'), 'a level nobody implemented assigned nothing');
    }

    public function test_the_capability_is_asked_for_as_well_as_the_level(): void
    {
        $issue = $this->issueOf(market: 'KW');
        $withoutTheKey = $this->operator(
            countries: ['KW'],
            capabilities: array_values(array_diff(self::EVERY_CAPABILITY, [PlatformAdminGrant::CAPABILITY_SUPPORT_ASSIGNMENT])),
        );

        $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $this->makeAdmin()['id']], $this->bearer($withoutTheKey['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'capability_not_allowed')
            ->assertJsonPath('errors.0.capability', PlatformAdminGrant::CAPABILITY_SUPPORT_ASSIGNMENT);

        $this->getJson(self::LIST . '?market=KW', $this->bearer($withoutTheKey['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'capability_not_allowed');
    }

    /** A grant that names NO capability holds every key that is not withheld, and the six of daily operations are all withheld. */
    public function test_a_grant_that_names_no_capability_holds_none_of_the_six_keys_of_daily_operations(): void
    {
        $this->assertSame(
            [],
            array_values(array_intersect(PlatformAdminGrant::CAPABILITIES_OF_DAILY_OPERATIONS, (new PlatformAdminGrant())->capabilityList())),
            'a grant naming no capability must hold no key of daily operations: adding one to the list hands it to every such grant retroactively',
        );

        $this->assertSame(
            PlatformAdminGrant::CAPABILITIES_OF_DAILY_OPERATIONS,
            array_values(array_intersect(PlatformAdminGrant::CAPABILITIES_OF_DAILY_OPERATIONS, PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT)),
            'every capability of daily operations is in NOT_GIVEN_BY_DEFAULT',
        );
    }

    public function test_without_a_second_factor_proved_minutes_ago_the_assignment_is_refused_and_the_read_is_not(): void
    {
        config(['gcc.platform_admin.mfa.required' => true]);

        $issue = $this->issueOf(market: 'KW');
        $stale = $this->operator(countries: ['KW'], tokenOverrides: ['mfa_method' => 'totp']);

        $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $this->makeAdmin()['id']], $this->bearer($stale['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'step_up_required');

        $this->assertNull(DB::table('support_tickets')->where('id', $issue)->value('assigned_admin_id'));

        // The READ of the same part asks for no fresh factor: it takes nothing off the platform and changes nothing.
        $this->getJson(self::LIST . '?market=KW', $this->bearer($stale['token']))->assertOk();

        DB::table('platform_admin_tokens')->where('token_hash', hash('sha256', $stale['token']))->update(['stepped_up_at' => now()]);

        $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $this->makeAdmin()['id']], $this->bearer($stale['token']))->assertOk();
    }

    /**
     * THE THIRD ISOLATION, and the one a market check alone would miss: the EMPLOYEE's own scope.
     *
     * The operator below may see both markets, so nothing about them refuses this. What refuses it is that the employee's own country rows say they
     * work in the Emirates, and a Kuwaiti issue is not theirs to take.
     */
    public function test_an_employee_restricted_to_another_market_is_not_given_this_markets_issue(): void
    {
        $issue = $this->issueOf(market: 'KW');
        $operator = $this->operator(countries: null);
        $employee = $this->makeAdmin(['admin_role_id' => 2]);
        $this->setStaffCountries(adminId: $employee['id'], countries: ['AE']);

        $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $employee['id']], $this->bearer($operator['token']))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'assignee_not_in_market')
            ->assertJsonPath('errors.0.market', 'KW');

        $this->assertNull(DB::table('support_tickets')->where('id', $issue)->value('assigned_admin_id'));

        // The same employee, given Kuwait as well, may take it -- so what refused it was the scope and not the employee.
        $this->setStaffCountries(adminId: $employee['id'], countries: ['AE', 'KW']);
        $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $employee['id']], $this->bearer($operator['token']))->assertOk();
    }

    public function test_an_employee_who_does_not_exist_or_is_switched_off_cannot_be_given_work(): void
    {
        $issue = $this->issueOf(market: 'KW');
        $operator = $this->operator(countries: ['KW']);
        $switchedOff = $this->makeAdmin(['status' => 0]);

        foreach ([$switchedOff['id'], 999_999] as $assignee) {
            $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $assignee], $this->bearer($operator['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'assignee_not_available');
        }

        $this->assertNull(DB::table('support_tickets')->where('id', $issue)->value('assigned_admin_id'));
    }

    /** The act writes three columns of one row and nothing else -- above all no role, no scope row and no grant. */
    public function test_assigning_writes_three_columns_of_one_row_and_grants_nobody_anything(): void
    {
        $issue = $this->issueOf(market: 'KW');
        $employee = $this->makeAdmin();
        $operator = $this->operator(countries: ['KW']);

        $before = [
            'issue' => (array) DB::table('support_tickets')->where('id', $issue)->first(),
            'admins' => DB::table('admins')->orderBy('id')->get()->toJson(),
            'scopes' => DB::table('admin_country_scopes')->orderBy('id')->get()->toJson(),
            'grants' => DB::table('platform_admin_grants')->orderBy('id')->get()->toJson(),
        ];

        $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $employee['id']], $this->bearer($operator['token']))->assertOk();

        $after = (array) DB::table('support_tickets')->where('id', $issue)->first();
        $moved = array_keys(array_filter($after, static fn (mixed $value, string $column): bool => $value !== $before['issue'][$column], ARRAY_FILTER_USE_BOTH));
        sort($moved);

        $this->assertSame(['assigned_admin_id', 'assigned_at', 'assigned_by'], $moved, 'the act writes who, when and by whom, and nothing else of the issue');
        $this->assertSame($before['admins'], DB::table('admins')->orderBy('id')->get()->toJson(), 'no employee row was touched');
        $this->assertSame($before['scopes'], DB::table('admin_country_scopes')->orderBy('id')->get()->toJson(), 'no country scope was granted');
        $this->assertSame($before['grants'], DB::table('platform_admin_grants')->orderBy('id')->get()->toJson(), 'no platform grant was touched');
    }

    public function test_the_list_names_the_shape_of_an_issue_and_never_what_the_customer_wrote(): void
    {
        $issue = $this->issueOf(market: 'KW', overrides: [
            'subject' => 'Parcel late',
            'description' => 'MY TELEPHONE NUMBER IS 55512345 AND I LIVE AT 12 SALMIYA',
            'reply' => 'WE HAVE CALLED YOU ON 55512345',
            'customer_id' => 4242,
        ]);
        $operator = $this->operator(countries: ['KW']);

        $response = $this->getJson(self::LIST . '?market=KW', $this->bearer($operator['token']))->assertOk();

        $this->assertSame(
            ['assigned_at', 'assigned_by', 'assigned_to', 'created_at', 'id', 'market', 'priority', 'status', 'subject', 'type', 'updated_at'],
            $this->keysOf($response->json('data.0')),
            'an issue is answered as its shape and its state, and by nothing else',
        );
        $this->assertSame($issue, $response->json('data.0.id'));
        $this->assertStringNotContainsString('55512345', (string) $response->getContent(), 'what the customer wrote is not in the answer');
        $this->assertStringNotContainsString('SALMIYA', (string) $response->getContent());
        $this->assertStringNotContainsString('4242', (string) $response->getContent(), 'and neither is the customer');
    }

    /**
     * An issue with no market is the DEFAULT market's, the rule every market-bearing table of this platform follows -- and it is NOT any other
     * market's, because the narrowing may only narrow.
     */
    public function test_an_issue_that_records_no_market_belongs_to_the_default_market_and_to_no_other(): void
    {
        $unmarked = $this->issueOf(market: null);
        $operatorOfEveryMarket = $this->operator(countries: null);

        $sa = $this->getJson(self::LIST . '?market=SA', $this->bearer($operatorOfEveryMarket['token']))->assertOk();
        $this->assertSame([$unmarked], array_column($sa->json('data'), 'id'), 'the default market reads the unmarked issue');

        $kw = $this->getJson(self::LIST . '?market=KW', $this->bearer($operatorOfEveryMarket['token']))->assertOk();
        $this->assertSame([], array_column($kw->json('data'), 'id'), 'and no other market reads it, even for an operator who may see every market');
    }

    public function test_a_list_of_every_market_at_once_is_refused_like_the_other_drill_downs(): void
    {
        $operator = $this->operator(countries: null);

        $this->getJson(self::LIST . '?market=all', $this->bearer($operator['token']))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'one_market_only');
    }

    public function test_an_assignee_that_is_not_the_id_of_a_row_is_refused_before_anything_is_read(): void
    {
        $issue = $this->issueOf(market: 'KW');
        $operator = $this->operator(countries: ['KW']);

        foreach ([null, '', 'seven', '0', -3, ['1'], 1.5] as $given) {
            $this->postJson(sprintf(self::ASSIGN, $issue), ['assignee_id' => $given], $this->bearer($operator['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'assignee_id');
        }

        $this->assertNull(DB::table('support_tickets')->where('id', $issue)->value('assigned_admin_id'));
    }

    public function test_an_issue_that_is_not_there_is_not_found(): void
    {
        $operator = $this->operator(countries: ['KW']);

        $this->postJson(sprintf(self::ASSIGN, 999_999), ['assignee_id' => $this->makeAdmin()['id']], $this->bearer($operator['token']))
            ->assertStatus(404)
            ->assertJsonPath('errors.0.code', 'support_issue_not_found');
    }

    /** Before the migration has run this part of the API says it is unavailable, rather than narrowing by a column that is not there. */
    public function test_before_the_migration_the_act_and_its_read_answer_that_the_service_is_unavailable(): void
    {
        $operator = $this->operator(countries: ['KW']);
        $this->rollBackPlatformAdminLevelTwoMigrations();

        foreach ([['GET', self::LIST . '?market=KW', []], ['POST', sprintf(self::ASSIGN, 1), ['assignee_id' => 1]]] as [$method, $uri, $body]) {
            $this->json($method, $uri, $body, $this->bearer($operator['token']))
                ->assertStatus(503)
                ->assertJsonPath('errors.0.code', 'support_issues_not_migrated');
        }
    }

    /**
     * An operator of this API, at the level given, holding the capabilities given.
     *
     * @param list<string>|null $countries null is every market
     * @param list<string>|null $capabilities null names every capability there is
     * @param array<string, mixed> $tokenOverrides
     *
     * @return array{admin: array<string, mixed>, token: string}
     */
    private function operator(?array $countries, int $level = PlatformAdminGrant::LEVEL_DAILY_OPERATIONS, ?array $capabilities = null, array $tokenOverrides = []): array
    {
        $admin = $this->platformAdmin($countries, grantOverrides: [
            'level' => $level,
            'capabilities' => json_encode($capabilities ?? self::EVERY_CAPABILITY),
        ]);

        return ['admin' => $admin, 'token' => $this->mintToken($admin, $tokenOverrides)];
    }

    /**
     * One support issue of one market, written straight into the table the way a customer raising it would have left it.
     *
     * @param array<string, mixed> $overrides
     */
    private function issueOf(?string $market, array $overrides = []): int
    {
        return (int) DB::table('support_tickets')->insertGetId(array_merge([
            'customer_id' => 1,
            'subject' => 'Something',
            'type' => 'delivery',
            'priority' => 'medium',
            'description' => 'Written by the customer',
            'status' => 'open',
            'storefront_country' => $market,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /**
     * @param array<string, mixed>|null $answer
     *
     * @return list<string>
     */
    private function keysOf(?array $answer): array
    {
        $keys = array_keys($answer ?? []);
        sort($keys);

        return $keys;
    }
}
