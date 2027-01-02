<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAdminAuditVerifier;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsPlatformStaffWorld;
use Tests\Support\DailyManagementRoutes;
use Tests\Support\ExpenseRoutesOfThePhone;
use Tests\Support\SeedsPlatformMarketData;

/**
 * "Level 2 actions (assign a support issue, request a stock review) are scoped by market and capability and audited with before and after" -- asked of all
 * six acts of 2026-12-20 in one table, through their own routes.
 *
 * The four words are asked one by one: the MARKET the act is in is on its line, and an operator of another market changes nothing; the CAPABILITY of the act
 * is what opens it, and a grant that holds every other one changes nothing; and the line says what stood BEFORE and what stands AFTER.
 *
 * The trail is part of the act. A line that cannot be written -- the tail of the chain is not there, or the insert fails after the act was done -- undoes the
 * act, and an act that was done is one line and not two. Two operators at the same moment are asked in PlatformAdminActsConcurrencyTest, which needs a real engine.
 */
class EveryActIsScopedAndAuditedWithBeforeAndAfterTest extends PlatformAdminTestCase
{
    use BuildsPlatformStaffWorld;
    use SeedsPlatformMarketData;

    private const MARKET = 'KW';

    private const SHOP = 10;

    private const PRODUCT = 400;

    /** Each act by the name its line carries, with the capability it is behind and the member its line holds before and after. */
    private const ACTS = [
        'support_issues.assign' => ['capability' => 'support_assignment', 'member' => 'assigned_to'],
        'stock_reviews.ask' => ['capability' => 'stock_reviews', 'member' => 'open_review_id'],
        'alerts.acknowledge' => ['capability' => 'alert_acknowledgement', 'member' => 'acknowledgement_id'],
        'market_notes.write' => ['capability' => 'market_notes', 'member' => 'note_id'],
        'market_settings.write' => ['capability' => 'market_settings', 'member' => 'change_id'],
        'seller_task_approvals.decide' => ['capability' => 'seller_task_approvals', 'member' => 'decision'],
    ];

    private int $issue;

    private int $firstEmployee;

    private int $secondEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
        $this->buildStaffCountryTable();
        $this->product(id: self::PRODUCT, country: self::MARKET, stock: 3, sellerId: self::SHOP);

        $this->firstEmployee = $this->makeAdmin()['id'];
        $this->secondEmployee = $this->makeAdmin()['id'];
        $this->issue = (int) DB::table('support_tickets')->insertGetId([
            'customer_id' => 1, 'subject' => 'Late', 'type' => 'delivery', 'priority' => 'medium', 'description' => 'Written by the customer', 'status' => 'open',
            'storefront_country' => self::MARKET, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, array{0: string}> */
    public static function acts(): array
    {
        return self::named(actions: array_keys(self::ACTS));
    }

    /** @return array<string, array{0: string}> the acts after which something stands that a second one replaces */
    public static function actsThatReplaceWhatStood(): array
    {
        return self::named(actions: ['support_issues.assign', 'alerts.acknowledge', 'market_settings.write', 'seller_task_approvals.decide']);
    }

    /** An act fails here until it has its row in this table or in the one of {@see DailyManagementIsScopedAndAuditedTest}, or is an expense of {@see ExpensesFromThePhoneTest}, and so until its line is asked for what every other one's says. */
    public function test_the_table_holds_every_route_of_the_level_that_changes_something(): void
    {
        $acts = [];
        foreach ($this->platformRoutes() as $route) {
            if (in_array('platform_admin_level:2', $route->gatherMiddleware(), true) && $route->methods()[0] !== 'GET') {
                $acts[] = substr((string) $route->getName(), strlen('platform_admin.'));
            }
        }

        $this->assertEqualsCanonicalizing([...array_keys(self::ACTS), ...array_map(static fn (string $name): string => substr($name, strlen('platform_admin.')), array_keys(DailyManagementRoutes::ACTS + ExpenseRoutesOfThePhone::ACTS))], $acts);
    }

    #[DataProvider('acts')]
    public function test_an_act_is_one_line_that_names_its_market_and_what_stood_before_and_after(string $action): void
    {
        $operator = $this->operator(countries: [self::MARKET]);

        $this->perform(action: $action, operator: $operator)->assertOk();

        $lines = $this->linesOf(action: $action);
        $this->assertCount(1, $lines, 'an act is one line of the trail, and not one for the act and one for the request');
        $this->assertSame(self::MARKET, $lines[0]['market']);
        $this->assertSame($operator['admin']['id'], $lines[0]['admin_id']);
        $this->assertSame([self::ACTS[$action]['member'] => null], $lines[0]['context']['before'], 'nothing stood before the first one');
        $this->assertSame([self::ACTS[$action]['member'] => $this->whatStandsAfter(action: $action)], $lines[0]['context']['after']);
        $this->assertNotNull($lines[0]['context']['after'][self::ACTS[$action]['member']], 'something stands after it, or the line above compared nothing with nothing');
        $this->assertTrue(app(PlatformAdminAuditVerifier::class)->verify()->intact, 'the line is a link of the chain like any other');
    }

    #[DataProvider('actsThatReplaceWhatStood')]
    public function test_the_second_act_records_what_the_first_one_left(string $action): void
    {
        $operator = $this->operator(countries: [self::MARKET]);

        $this->perform(action: $action, operator: $operator)->assertOk();
        $left = $this->whatStandsAfter(action: $action);
        $this->perform(action: $action, operator: $operator, again: true)->assertOk();

        [, $second] = $this->linesOf(action: $action);
        $this->assertSame([self::ACTS[$action]['member'] => $left], $second['context']['before']);
        $this->assertSame([self::ACTS[$action]['member'] => $this->whatStandsAfter(action: $action)], $second['context']['after']);
        $this->assertNotSame($second['context']['before'], $second['context']['after'], 'the second one left something else than the first');
    }

    /** An ask that was closed is not open any more, and a note replaces no note: the second one of either says again that nothing stood. */
    public function test_an_act_that_replaces_nothing_says_so_the_second_time_as_well(): void
    {
        $operator = $this->operator(countries: [self::MARKET]);

        $this->perform(action: 'stock_reviews.ask', operator: $operator)->assertOk();
        DB::table('platform_stock_reviews')->update(['closed_at' => now()]);
        $this->perform(action: 'stock_reviews.ask', operator: $operator)->assertOk();
        $this->perform(action: 'market_notes.write', operator: $operator)->assertOk();
        $this->perform(action: 'market_notes.write', operator: $operator)->assertOk();

        foreach (['stock_reviews.ask', 'market_notes.write'] as $action) {
            [$first, $second] = $this->linesOf(action: $action);
            $this->assertSame([self::ACTS[$action]['member'] => null], $second['context']['before'], $action);
            $this->assertNotSame($first['context']['after'], $second['context']['after'], $action);
        }
    }

    #[DataProvider('acts')]
    public function test_an_act_is_closed_to_a_grant_that_holds_every_capability_but_its_own(string $action): void
    {
        $capability = self::ACTS[$action]['capability'];
        $operator = $this->operator(countries: [self::MARKET], capabilities: array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [$capability])));
        $before = $this->subjects();

        $this->perform(action: $action, operator: $operator)->assertForbidden()->assertJsonPath('errors.0.code', 'capability_not_allowed')->assertJsonPath('errors.0.capability', $capability);

        $this->assertSame($before, $this->subjects(), 'a refused act changes nothing');
        $this->assertTheRefusalIsOneLineAndClaimsNoChange(action: $action, status: 403);
    }

    #[DataProvider('acts')]
    public function test_an_act_is_closed_to_an_operator_of_another_market(string $action): void
    {
        $operator = $this->operator(countries: ['SA']);
        $before = $this->subjects();
        // An alert is only ever named out of the list an operator is shown, so another market's is not found rather than refused by name.
        [$status, $code] = $action === 'alerts.acknowledge' ? [404, 'alert_not_found'] : [403, 'market_not_allowed'];

        $this->perform(action: $action, operator: $operator)->assertStatus($status)->assertJsonPath('errors.0.code', $code);

        $this->assertSame($before, $this->subjects(), 'a refused act changes nothing');
        $this->assertTheRefusalIsOneLineAndClaimsNoChange(action: $action, status: $status);
    }

    #[DataProvider('acts')]
    public function test_an_act_leaves_no_change_while_the_trail_has_no_tail_to_take_its_line(string $action): void
    {
        $operator = $this->operator(countries: [self::MARKET]);
        $request = $this->requestOf(action: $action);
        $before = $this->subjects();
        DB::table('platform_admin_audit_tail')->delete();

        $this->postJson($request['path'], $request['body'], $this->bearer($operator['token']))->assertStatus(500);

        $this->assertSame($before, $this->subjects(), 'a change without its line is a change nobody can account for');
        $this->assertSame([], $this->linesOf(action: $action));
    }

    #[DataProvider('acts')]
    public function test_an_act_whose_line_fails_after_it_was_done_is_undone_and_the_trail_says_the_request_failed(string $action): void
    {
        $operator = $this->operator(countries: [self::MARKET]);
        $request = $this->requestOf(action: $action);
        $before = $this->subjects();
        $this->theNextLineFailsWith(message: 'Disk full');

        $this->postJson($request['path'], $request['body'], $this->bearer($operator['token']))->assertStatus(500);

        $this->assertSame($before, $this->subjects(), 'the act was undone with its line');
        $this->assertTheRefusalIsOneLineAndClaimsNoChange(action: $action, status: 500);
    }

    #[DataProvider('acts')]
    public function test_an_act_that_was_the_victim_of_a_deadlock_is_done_again_and_is_there_once(string $action): void
    {
        $operator = $this->operator(countries: [self::MARKET]);
        $request = $this->requestOf(action: $action);
        $this->theNextLineFailsWith(message: 'Deadlock found when trying to get lock; try restarting transaction');

        $this->postJson($request['path'], $request['body'], $this->bearer($operator['token']))->assertOk();

        $lines = $this->linesOf(action: $action);
        $this->assertCount(1, $lines);
        $this->assertSame([self::ACTS[$action]['member'] => null], $lines[0]['context']['before'], 'the try that was rolled back is not what stood before');
        $this->assertSame([self::ACTS[$action]['member'] => $this->whatStandsAfter(action: $action)], $lines[0]['context']['after']);
    }

    /** @param array{admin: array<string, mixed>, token: string} $operator */
    private function perform(string $action, array $operator, bool $again = false): TestResponse
    {
        $request = $this->requestOf(action: $action, again: $again);

        return $this->postJson($request['path'], $request['body'], $this->bearer($operator['token']));
    }

    /**
     * One act as a phone sends it. The second of a pair says something else than the first, so that a line which repeated the first one's state would show.
     *
     * @return array{path: string, body: array<string, mixed>}
     */
    private function requestOf(string $action, bool $again = false): array
    {
        $market = '?market=' . self::MARKET;

        [$path, $body] = match ($action) {
            'support_issues.assign' => ["support-issues/{$this->issue}/assignee", ['assignee_id' => $again ? $this->secondEmployee : $this->firstEmployee]],
            'stock_reviews.ask' => ['stock-reviews', ['product_id' => self::PRODUCT]],
            'alerts.acknowledge' => ['alerts/' . $this->alertOfTheMarket() . '/acknowledgement', []],
            'market_notes.write' => ['market-notes' . $market, ['note' => 'Handed over at noon']],
            'market_settings.write' => ['market-settings' . $market, ['setting' => 'delivery_window', 'value' => $again ? 'Tomorrow' : 'The same day']],
            'seller_task_approvals.decide' => ['seller-task-approvals' . $market, ['seller_id' => self::SHOP, 'task' => 'payouts.request', 'decision' => $again ? 'withheld' : 'approved']],
        };

        return ['path' => self::PREFIX . '/' . $path, 'body' => $body];
    }

    /** The id of an alert this market really raises, read from the list by an operator who may see it: an operator who may not is asked about the very same one. */
    private function alertOfTheMarket(): string
    {
        $reader = $this->operator(countries: [self::MARKET]);
        $id = $this->getJson(self::PREFIX . '/alerts?market=' . self::MARKET, $this->bearer($reader['token']))->assertOk()->json('data.0.id');
        $this->assertIsString($id, 'the world raises no alert for this market, so an acknowledgement would prove nothing');

        return $id;
    }

    /** What the tables say stands now, which is what the line of the last act has to say as well. */
    private function whatStandsAfter(string $action): int|string|null
    {
        return match ($action) {
            'support_issues.assign' => DB::table('support_tickets')->where('id', $this->issue)->value('assigned_admin_id'),
            'stock_reviews.ask' => DB::table('platform_stock_reviews')->where('product_id', self::PRODUCT)->whereNull('closed_at')->value('id'),
            'alerts.acknowledge' => DB::table('platform_alert_acknowledgements')->max('id'),
            'market_notes.write' => DB::table('platform_market_notes')->max('id'),
            'market_settings.write' => DB::table('platform_market_settings')->max('id'),
            'seller_task_approvals.decide' => DB::table('platform_seller_task_approvals')->orderByDesc('id')->value('decision'),
        };
    }

    private function assertTheRefusalIsOneLineAndClaimsNoChange(string $action, int $status): void
    {
        $lines = $this->linesOf(action: $action);

        $this->assertCount(1, $lines, 'a request that was refused is on the trail, once');
        $this->assertSame($status, $lines[0]['context']['status']);
        $this->assertArrayNotHasKey('before', $lines[0]['context'], 'nothing was replaced');
        $this->assertArrayNotHasKey('after', $lines[0]['context'], 'and nothing stands that was not there');
    }

    /** Makes the first line that is written from here on fail, as a database that refuses it would, and lets every one after it through. */
    private function theNextLineFailsWith(string $message): void
    {
        $fails = true;
        DB::beforeExecuting(static function (string $query) use (&$fails, $message): void {
            if ($fails && str_starts_with($query, 'insert into') && str_contains($query, 'platform_admin_audit_logs')) {
                $fails = false;

                throw new QueryException(connectionName: 'testing', sql: $query, bindings: [], previous: new Exception($message));
            }
        });
    }

    /** @return list<array{market: ?string, admin_id: ?int, context: array<string, mixed>}> the lines of one action, oldest first */
    private function linesOf(string $action): array
    {
        return DB::table('platform_admin_audit_logs')->where('action', $action)->orderBy('id')->get()->map(static fn (object $line): array => [
            'market' => $line->market,
            'admin_id' => $line->admin_id === null ? null : (int) $line->admin_id,
            'context' => (array) json_decode((string) $line->context, true),
        ])->all();
    }

    /** Every row of every table an act of this level writes to. */
    private function subjects(): string
    {
        return json_encode(array_map(static fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(), array_filter(self::SUBJECTS_OF_DAILY_OPERATIONS, Schema::hasTable(...))), JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<string>|null $countries
     * @param list<string>|null $capabilities
     *
     * @return array{admin: array<string, mixed>, token: string}
     */
    private function operator(?array $countries, ?array $capabilities = null): array
    {
        $admin = $this->platformAdmin($countries, grantOverrides: [
            'level' => PlatformAdminGrant::LEVEL_DAILY_OPERATIONS,
            'capabilities' => json_encode($capabilities ?? PlatformAdminGrant::CAPABILITIES),
        ]);

        return ['admin' => $admin, 'token' => $this->mintToken($admin)];
    }

    /**
     * @param list<string> $actions
     *
     * @return array<string, array{0: string}>
     */
    private static function named(array $actions): array
    {
        return array_combine($actions, array_map(static fn (string $action): array => [$action], $actions));
    }
}
