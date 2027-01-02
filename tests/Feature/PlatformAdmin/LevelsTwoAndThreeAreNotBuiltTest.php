<?php

namespace Tests\Feature\PlatformAdmin;

use App\Exceptions\PlatformAdminGrantRefusedException;
use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAdminGrantService;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DailyManagementRoutes;
use Tests\Support\ExpenseRoutesOfThePhone;

/**
 * Level 3 of GCC-20 -- the critical actions, their dual approval and the store-status switch -- is NOT built, and it needs the owner's separate
 * authorization before one of it is (charter s.5, L-15). Level 2, daily operations, was authorised on 2026-12-20 and is built: six acts, and since the
 * owner's directive of 2026-12-25 the acts of daily management and of theme drafts, none of which is of level 3 ({@see DailyManagementRoutes}). This
 * file is what makes waiting safe: it pins the three ways the API is closed, so that the day one of them is opened it has to be opened on purpose.
 *
 *  1. **Only levels 1 and 2 can be granted, and level 3 cannot.** The console refuses any other level, and so does the service it calls, whoever calls
 *     it. Level 2 became grantable on 2026-12-20, when the owner authorised that class alone, and its first actions were built after that -- two
 *     changes, two reviews, rather than a new power and a new door in one breath. Level 3 is refused exactly as 2 was before that day.
 *  2. **A grant row carrying a level this build does not implement opens NOTHING AT ALL -- not even the class below it.** A row written straight into
 *     the database -- a restored dump, an administrator with a SQL client -- cannot acquire what the console refuses to give. Until 2026-12-20 that
 *     was true because no route read the level; now the daily-operations routes do, and the gate asks MEMBERSHIP of
 *     {@see PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED} before it asks whether the level is high enough. So a row at level 3 is refused rather
 *     than read as "higher than 2", which is the stronger property and the one this file now pins: a level nobody implemented buys nothing, anywhere.
 *     Every READ of the monitoring class is still answered byte for byte the same whatever such a row says, and `GET /me` still reports the level,
 *     which is the truth the shell is entitled to.
 *  3. **A route that changes business data must carry the step-up AND the level.** Eight routes change a session, a sign-in or this phone and
 *     never business data ({@see SESSION_AND_DEVICE_WRITES}); every other route that changes anything is an act the owner asked for by name
 *     ({@see everyAct}), and each carries its own capability, `platform_admin_level:2` and a second factor proved
 *     minutes ago. A write that changed business data with none of those would be a level-2 or level-3 action let through on an unlocked phone, so it
 *     is refused here rather than noticed in review. The two lists are compared with the route file whole, and that is what holds the count.
 *
 * None of this decides anything the owner is owed: it holds the door shut at level 3 and names who opens it.
 *
 * **The name is kept although level 2 is now built**, because documents, criteria and the citation register name this file, and a class renamed is a
 * reference broken in every one of them. What it holds is in the three items above and not in its name.
 */
class LevelsTwoAndThreeAreNotBuiltTest extends PlatformAdminTestCase
{
    /**
     * The routes that may change something without a fresh second factor, and what each changes. Every one is the session, the sign-in or the phone
     * this session is alerted on. **A route that changes BUSINESS DATA does not belong on this list at any level** -- it belongs in
     * {@see ACTS_OF_DAILY_OPERATIONS}, which asks more of it, not less.
     */
    private const SESSION_AND_DEVICE_WRITES = [
        'platform_admin.auth.login',
        'platform_admin.auth.mfa',
        'platform_admin.auth.step_up',
        'platform_admin.auth.logout',
        'platform_admin.sessions.end_others',
        'platform_admin.session.revoke',
        'platform_admin.devices.register',
        'platform_admin.device.forget',
    ];

    /**
     * The routes that change BUSINESS DATA: the acts of the daily-operations class the owner authorised on 2026-12-20 (GCC-20 level 2).
     *
     * Each is named here rather than tolerated, and each has to carry three things the list above does not: a capability of its own that no grant holds
     * by default, `platform_admin_level:2`, and a second factor proved minutes before the request. A route that writes and is on NEITHER list fails
     * this file -- which is what makes another act of level 2, or any act of level 3, a change somebody has to make on purpose.
     */
    private const ACTS_OF_DAILY_OPERATIONS = [
        'platform_admin.support_issues.assign',
        'platform_admin.stock_reviews.ask',
        'platform_admin.alerts.acknowledge',
        'platform_admin.market_notes.write',
        'platform_admin.market_settings.write',
        'platform_admin.seller_task_approvals.decide',
    ];

    /** @return list<string> the six acts of 2026-12-20, and the acts of daily management and of theme drafts the owner asked for on 2026-12-25 ({@see DailyManagementRoutes}) */
    private static function everyAct(): array
    {
        return [...self::ACTS_OF_DAILY_OPERATIONS, ...array_keys(DailyManagementRoutes::ACTS + ExpenseRoutesOfThePhone::ACTS)];
    }

    /** The reads that are of ONE market and refuse "every market at once", so the walk below asks each for a market it may see. */
    /**
     * The reads whose answer is about the ACCOUNT that asked rather than about the platform: who they are, their open sessions, their own lines of the
     * trail, their own phones. Two different admins can never answer those byte for byte, so they are left out of the comparison and named here.
     *
     * The default is to be COMPARED: a read added later is compared unless somebody puts it on this list on purpose, which is the way round that makes
     * the comparison hold as the API grows.
     */
    private const ACCOUNT_SHAPED_READS = [
        'platform_admin.me.view',
        'platform_admin.sessions.list',
        'platform_admin.audit_logs.view',
        'platform_admin.devices.list',
    ];

    /**
     * **LEVEL 3 IS THE ONE THIS CASE IS FOR.** Level 2 was refused here until 2026-12-20 and is now granted; what has not changed, and is the reason
     * this case still earns its place, is that the owner authorised level 2 ALONE. So a caller asking for 3 -- the level that switches a store,
     * moves money and changes permissions -- is refused by the SERVICE and not merely by a console that could be bypassed.
     */
    public function test_level_three_cannot_be_granted_whoever_asks_and_the_two_that_can_are_written(): void
    {
        $service = app(PlatformAdminGrantService::class);

        foreach ([0, 3, 4, 99, -1] as $level) {
            try {
                $service->grant(adminId: $this->makeAdmin()['id'], countries: ['KW'], level: $level);
                $this->fail("level {$level} was granted, and only levels 1 and 2 may be");
            } catch (PlatformAdminGrantRefusedException $refused) {
                $this->assertStringContainsString('Only levels 1 and 2 may be granted', $refused->getMessage(), "level {$level}");
            }
        }

        $this->assertSame(0, DB::table('platform_admin_grants')->count(), 'a refused level wrote no grant');

        foreach (PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED as $level) {
            // Every level above monitoring is approved in writing, and the service asks where; monitoring is not, and refuses to be told
            // ({@see AGrantAboveMonitoringNamesTheOwnersApprovalTest}).
            $approval = $level === PlatformAdminGrant::LEVEL_MONITOR ? null : 'docs/gcc/DECISIONS.md, 2026-12-20';
            $granted = $service->grant(adminId: $this->makeAdmin()['id'], countries: ['KW'], level: $level, ownerApproval: $approval);
            $this->assertSame($level, (int) $granted->level, "level {$level} is one of the two that may be granted");
        }

        $this->assertSame(
            count(PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED),
            DB::table('platform_admin_grants')->count(),
            'one row per grantable level and not one more',
        );

        $this->assertSame(1, PlatformAdminGrant::LEVEL_MONITOR);
        $this->assertSame(2, PlatformAdminGrant::LEVEL_DAILY_OPERATIONS);
        $this->assertSame(
            ['LEVEL_MONITOR', 'LEVEL_DAILY_OPERATIONS', 'LEVELS_THAT_MAY_BE_GRANTED'],
            array_values(array_filter(array_keys((new \ReflectionClass(PlatformAdminGrant::class))->getConstants()), static fn (string $name): bool => str_starts_with($name, 'LEVEL'))),
            'there are two level constants and the list of the grantable ones, so nobody reads this class and believes level 3 is implemented',
        );
    }

    /** A refusal names the level the account holds, as `me` does: that is said to its own holder and opens nothing, so it is the one member left out. */
    private function sayingWithoutTheLevelHeld(TestResponse $response, string $path): string
    {
        return preg_replace('/,"level_held":\d+/', '', $this->saying($response, path: $path));
    }

    #[DataProvider('levelsNobodyImplemented')]
    public function test_a_grant_row_carrying_a_level_this_build_does_not_implement_answers_exactly_what_level_one_answers(int $level): void
    {
        // The clock is held still for the whole walk, because the claim is that two sessions are answered BYTE FOR BYTE and every read of this API
        // stamps its answer with `generated_at`. Without this the comparison fails whenever the loop crosses a second -- which it did, on `reports`,
        // as soon as the walk grew by the three drill-down lists of L-13: 11:54:21 against 11:54:22, a failure that says nothing about the level.
        $this->freezeTime();
        // With debug on, only the status and the message of a refusal are compared. Off, as customers meet it, the whole body is.
        config(['app.debug' => false]);

        $atLevelOne = $this->mintToken($this->atLevel(level: PlatformAdminGrant::LEVEL_MONITOR));
        $outOfBand = $this->mintToken($this->atLevel(level: $level));

        // `GET /me` is honest about the row: the shell is told the level it holds. That is read FIRST, because the walk below would otherwise have
        // signed both sessions out before it was asked.
        $mine = $this->getJson(self::PREFIX . '/me', $this->bearer($outOfBand))->assertOk();
        $ordinary = $this->getJson(self::PREFIX . '/me', $this->bearer($atLevelOne))->assertOk();
        $this->assertSame($level, $mine->json('data.level'));
        $this->assertSame(PlatformAdminGrant::LEVEL_MONITOR, $ordinary->json('data.level'));

        // And `me` says nothing ELSE about the level. It is the one answer a shell would read a permission out of, so it is compared member by
        // member with the three that name the account taken off both sides -- not left out of the comparison, which is how a first draft of this test
        // let a `may_act` flag derived from the level through without failing.
        $this->assertSame(
            $this->withoutWhoAsked($ordinary->json('data')),
            $this->withoutWhoAsked($mine->json('data')),
            "level {$level} changes what GET /me says beyond the level itself, so a shell could read a permission out of a row the console refuses to make",
        );

        // And it buys nothing: every READ of the API answers the two tokens the same, byte for byte. The reads are the whole of what a level could
        // widen today, because the only routes that write are the session's own, which the test below pins.
        $before = $this->ownTables();
        $read = 0;
        foreach ($this->platformRoutes() as $route) {
            if (array_values(array_diff($route->methods(), ['HEAD'])) !== ['GET'] || in_array($route->getName(), self::ACCOUNT_SHAPED_READS, true)) {
                continue;
            }
            [$method, $uri] = $this->requestTo($route);
            $bare = in_array($route->getName(), self::ONE_MARKET_ROUTES, true) ? $uri . '?market=KW' : $uri;

            $this->assertSame(
                $this->sayingWithoutTheLevelHeld($this->json($method, $bare, [], $this->bearer($atLevelOne)), path: $bare),
                $this->sayingWithoutTheLevelHeld($this->json($method, $bare, [], $this->bearer($outOfBand)), path: $bare),
                "level {$level} changes what {$method} {$uri} answers, so a grant row written out of band is worth more than the console would give",
            );
            $read++;
        }

        $this->assertGreaterThan(5, $read, 'the walk read the API rather than skipping it');
        $this->assertNotSame($before, $this->ownTables(), 'the walk did happen: the reads were audited');
    }

    /**
     * The levels this build does not implement.
     *
     * **Level 2 was here until 2026-12-20 and is not any more, and that is the one change this file has ever made in the loosening direction.** It was
     * removed because it stopped being true, not to make a test pass: the owner authorised the daily-operations class, its first act was built, and a
     * grant at that level now buys exactly the acts of that class. What replaced it is stronger and is beside it --
     * {@see test_a_level_one_grant_holding_every_act_of_daily_operations_reaches_none_of_them} proves the capability does not carry the class, and
     * {@see test_a_level_this_build_does_not_implement_opens_nothing_at_all} proves a level nobody implemented is refused rather than read as a
     * higher one.
     *
     * @return array<string, array{0: int}>
     */
    public static function levelsNobodyImplemented(): array
    {
        return ['level 3, the acting level' => [3], 'a level out of the air' => [99]];
    }

    /**
     * **THE TOOTH THAT REPLACED LEVEL 2 IN {@see levelsNobodyImplemented}, and it bites harder.**
     *
     * A grant at level 1 holding EVERY capability this API has -- the acts of daily operations included -- reaches every read of the monitoring class
     * and not one act. So the owner's rule that the new permissions are not given to the old capabilities is a property of the build and not a note in
     * a document: a key added to a monitoring grant does not make a monitor an operator, because the capability and the CLASS are two different
     * questions and both are asked.
     */
    public function test_a_level_one_grant_holding_every_act_of_daily_operations_reaches_none_of_them(): void
    {
        $monitor = $this->mintToken($this->platformAdmin(
            ['KW'],
            grantOverrides: ['capabilities' => json_encode(PlatformAdminGrant::CAPABILITIES), 'level' => PlatformAdminGrant::LEVEL_MONITOR],
        ));
        $asked = 0;

        foreach ($this->platformRoutes() as $route) {
            if ($this->levelAskedBy($route) === PlatformAdminGrant::LEVEL_MONITOR) {
                continue;
            }

            [$method, $uri] = $this->requestTo($route);
            $response = $this->json($method, $uri . '?market=KW', [], $this->bearer($monitor));

            $this->assertSame(403, $response->getStatusCode(), "{$method} {$uri} answered a monitor");
            $this->assertSame('level_not_allowed', $response->json('errors.0.code'), "{$method} {$uri}");
            $asked++;
        }

        $this->assertGreaterThan(0, $asked, 'no route asks for a class above monitoring, so this walk proved nothing');

        // And nothing of the monitoring class was taken away to make that true: the same grant still reads what it always read.
        $this->getJson(self::PREFIX . '/me', $this->bearer($monitor))->assertOk();
        $this->getJson(self::PREFIX . '/alerts?market=KW', $this->bearer($monitor))->assertOk();
    }

    /**
     * A grant at a level this build does not implement is REFUSED by the class gate, not read as a level above the one asked for.
     *
     * The gate asks membership of {@see PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED} and only then whether the level is high enough. Without that
     * order a row at level 3 -- which only a restored dump or a SQL client could have written, because the service refuses to make one -- would buy
     * every act of level 2 by arithmetic, which is a grant nobody decided. The day level 3 is authorised it goes in that list, and the gate needs no
     * change at all.
     */
    public function test_a_level_this_build_does_not_implement_opens_nothing_at_all(): void
    {
        foreach ([3, 4, 99] as $level) {
            $outOfBand = $this->mintToken($this->atLevel(level: $level));

            foreach ($this->platformRoutes() as $route) {
                if ($this->levelAskedBy($route) === PlatformAdminGrant::LEVEL_MONITOR) {
                    continue;
                }

                [$method, $uri] = $this->requestTo($route);
                $response = $this->json($method, $uri . '?market=KW', [], $this->bearer($outOfBand));

                $this->assertSame(403, $response->getStatusCode(), "level {$level}: {$method} {$uri}");
                $this->assertSame('level_not_allowed', $response->json('errors.0.code'), "level {$level}: {$method} {$uri}");
                $this->assertSame($level, $response->json('errors.0.level_held'), 'the answer names the level the row carries, which is the truth');
            }
        }
    }

    public function test_a_level_below_the_one_that_exists_is_a_withdrawn_grant_and_opens_nothing_at_all(): void
    {
        $token = $this->mintToken($this->atLevel(level: 0));

        $this->assertEveryRouteRefuses($this->bearer($token), why: 'a grant at a level that does not exist is withdrawn', query: ['market' => 'KW']);
    }

    public function test_every_route_that_changes_anything_changes_a_session_or_this_phone_and_never_business_data(): void
    {
        $writing = array_values(array_map(
            static fn (RoutingRoute $route): string => (string) $route->getName(),
            array_filter($this->platformRoutes(), static fn (RoutingRoute $route): bool => array_values(array_diff($route->methods(), ['HEAD'])) !== ['GET']),
        ));
        sort($writing);
        $declared = array_merge(self::SESSION_AND_DEVICE_WRITES, self::everyAct());
        sort($declared);

        $this->assertSame($declared, $writing, 'a route of this API that writes something else is an act no owner has authorized');

        // And the two lists stay apart: a route that changes a session is not an act of daily operations, and an act is not filed as a session write
        // to escape the three things an act has to carry.
        $this->assertSame(
            [],
            array_values(array_intersect(self::SESSION_AND_DEVICE_WRITES, self::everyAct())),
            'a route is a session write or an act of daily operations, never both',
        );
    }

    public function test_a_write_route_that_is_not_one_of_those_has_to_prove_the_second_factor_again(): void
    {
        $missing = [];

        foreach ($this->platformRoutes() as $route) {
            $writes = array_values(array_diff($route->methods(), ['HEAD'])) !== ['GET'];
            $stepsUp = in_array(DailyManagementRoutes::stepUpOf(route: (string) $route->getName()), $route->gatherMiddleware(), true);

            if ($writes && !in_array($route->getName(), self::SESSION_AND_DEVICE_WRITES, true) && !$stepsUp) {
                $missing[] = $route->methods()[0] . ' ' . $route->uri();
            }
        }

        $this->assertSame([], $missing, 'these change something that is not a session and ask for no fresh second factor: ' . implode(', ', $missing));
    }

    /**
     * One answer of `GET /me` without the three members that name the account that asked. Everything else -- the markets, the capabilities, the second
     * factor, the contract and anything added later -- must be the same for two admins whose grants differ only in a level nothing implements.
     *
     * @param array<string, mixed> $profile
     *
     * @return array<string, mixed>
     */
    private function withoutWhoAsked(array $profile): array
    {
        unset($profile['admin_id'], $profile['name'], $profile['level'], $profile['token_expires_at']);

        return $profile;
    }

    /**
     * An admin of Kuwait holding every capability, whose grant row carries the level given -- written straight into the table, the way a restored
     * dump or a SQL client would write it, because the console refuses every level but one and this is the row it refuses to make.
     *
     * @return array<string, mixed>
     */
    private function atLevel(int $level): array
    {
        return $this->platformAdmin(
            countries: ['KW'],
            grantOverrides: ['capabilities' => json_encode(PlatformAdminGrant::CAPABILITIES), 'level' => $level],
        );
    }

    public function test_the_step_up_middleware_is_on_a_route_so_the_ratchet_above_is_not_vacuous(): void
    {
        $carrying = array_values(array_filter(
            $this->platformRoutes(),
            static fn (RoutingRoute $route): bool => in_array(DailyManagementRoutes::stepUpOf(route: (string) $route->getName()), $route->gatherMiddleware(), true),
        ));

        $this->assertNotEmpty($carrying, 'if nothing carries the step-up the ratchet proves nothing: it would hold for a reason that is not the rule');
        $this->assertSame(
            ['platform_admin.exports.orders', ...self::everyAct()],
            array_map(static fn (RoutingRoute $route): string => (string) $route->getName(), $carrying),
            'the export, because it takes a market\'s rows off the platform, and every act of daily operations, because it changes business data',
        );
    }
}
