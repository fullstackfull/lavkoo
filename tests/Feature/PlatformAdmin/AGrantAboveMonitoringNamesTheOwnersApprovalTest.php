<?php

namespace Tests\Feature\PlatformAdmin;

use App\Exceptions\PlatformAdminGrantRefusedException;
use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAdminGrantService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A grant above monitoring is made on the server, by a person who says where the owner's approval of it is written (GCC-20, L-15 criterion 5).
 *
 * The rule has three halves and one class: nothing is written without the approval, whatever the countries are; the approval goes on the audit line
 * of the grant, so a reader of the trail can go and read it; and level 3 is refused with an approval exactly as without one, because no approval of
 * it exists. That only the console can do any of this is the fourth: {@see \Tests\Unit\Architecture\OnlyTheConsoleMakesAPlatformAdminGrantTest} holds
 * the tree to it, and the walk below holds the API to it.
 */
class AGrantAboveMonitoringNamesTheOwnersApprovalTest extends PlatformAdminTestCase
{
    private const WHERE_IT_IS_WRITTEN = 'docs/gcc/DECISIONS.md, "Level 2 only", 2026-12-20';

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function grantsAtLevelTwo(): array
    {
        return [
            'one country' => [['--countries' => 'KW']],
            'several countries' => [['--countries' => 'KW,AE']],
            'every market, the owner confirmed' => [['--confirm-owner' => true]],
            'one act of the class alone' => [['--countries' => 'KW', '--capabilities' => 'support_assignment']],
        ];
    }

    #[DataProvider('grantsAtLevelTwo')]
    public function test_a_level_two_grant_without_an_approval_is_refused_and_nothing_is_written(array $scope): void
    {
        $admin = $this->makeAdmin();

        foreach ([[], ['--owner-approval' => ''], ['--owner-approval' => "  \t "]] as $approval) {
            [$exit, $said] = $this->grantCommand(['admin_id' => $admin['id'], '--level' => '2'] + $scope + $approval);

            $this->assertSame(1, $exit);
            $this->assertStringContainsString('--owner-approval', $said, 'the refusal names the option that is missing');
        }

        $this->assertNothingWasWritten();
    }

    #[DataProvider('grantsAtLevelTwo')]
    public function test_with_the_approval_named_the_grant_is_written_and_the_reference_is_on_its_audit_line(array $scope): void
    {
        $admin = $this->makeAdmin();

        [$exit, $said] = $this->grantCommand(['admin_id' => $admin['id'], '--level' => '2', '--owner-approval' => '  ' . self::WHERE_IT_IS_WRITTEN . ' '] + $scope);

        $this->assertSame(0, $exit, $said);
        $this->assertSame(PlatformAdminGrant::LEVEL_DAILY_OPERATIONS, (int) DB::table('platform_admin_grants')->where('admin_id', $admin['id'])->value('level'));
        $line = $this->lastGrantLine();
        $this->assertSame('grant.created', $line['action']);
        $this->assertSame(self::WHERE_IT_IS_WRITTEN, $line['context']['owner_approval'], 'where the approval is written, as the operator wrote it');
        $this->assertSame(2, $line['context']['after']['level']);
        $this->assertSame('console', $line['context']['source']);
    }

    public function test_every_market_at_level_two_needs_both_words_and_one_does_not_stand_for_the_other(): void
    {
        $admin = $this->makeAdmin();

        [$exit, $said] = $this->grantCommand(['admin_id' => $admin['id'], '--level' => '2', '--confirm-owner' => true]);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--owner-approval', $said, '--confirm-owner says every market is meant, and nothing about the level');

        [$exit, $said] = $this->grantCommand(['admin_id' => $admin['id'], '--level' => '2', '--owner-approval' => self::WHERE_IT_IS_WRITTEN]);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--confirm-owner', $said, 'an approval of the level says nothing about which markets');

        $this->assertNothingWasWritten();
    }

    public function test_a_monitor_is_not_raised_and_a_level_two_grant_is_not_rewritten_without_an_approval(): void
    {
        $admin = $this->makeAdmin();
        $this->grantCommand(['admin_id' => $admin['id'], '--countries' => 'KW']);
        $asMonitor = $this->stored(adminId: $admin['id']);

        [$exit] = $this->grantCommand(['admin_id' => $admin['id'], '--countries' => 'KW', '--level' => '2']);

        $this->assertSame(1, $exit);
        $this->assertSame($asMonitor, $this->stored(adminId: $admin['id']), 'the grant that was there is as it was');

        $this->grantCommand(['admin_id' => $admin['id'], '--countries' => 'KW', '--level' => '2', '--owner-approval' => self::WHERE_IT_IS_WRITTEN]);
        $atLevelTwo = $this->stored(adminId: $admin['id']);
        [$exit] = $this->grantCommand(['admin_id' => $admin['id'], '--countries' => 'KW,AE', '--level' => '2']);

        $this->assertSame(1, $exit, 'widening a level 2 grant is a level 2 grant, and is approved for itself');
        $this->assertSame($atLevelTwo, $this->stored(adminId: $admin['id']));
        $this->assertSame(['grant.created', 'grant.updated'], DB::table('platform_admin_audit_logs')->orderBy('id')->pluck('action')->all(), 'one line per grant that was made');
    }

    /** @return array<string, array{0: string|null}> */
    public static function approvalsOrNone(): array
    {
        return ['with no approval' => [null], 'with an approval named' => [self::WHERE_IT_IS_WRITTEN]];
    }

    #[DataProvider('approvalsOrNone')]
    public function test_level_three_is_refused_with_an_approval_as_without_one(?string $approval): void
    {
        $admin = $this->makeAdmin();
        $arguments = ['admin_id' => $admin['id'], '--countries' => 'KW', '--level' => '3'] + ($approval === null ? [] : ['--owner-approval' => $approval]);

        [$exit, $said] = $this->grantCommand($arguments);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Only levels 1 and 2 may be granted; level 3 is not available.', $said);

        try {
            app(PlatformAdminGrantService::class)->grant(adminId: $admin['id'], countries: ['KW'], level: 3, ownerApproval: $approval);
            $this->fail('the service made a grant at level 3');
        } catch (PlatformAdminGrantRefusedException $refused) {
            $this->assertStringContainsString('Only levels 1 and 2 may be granted', $refused->getMessage());
        }

        $this->assertNothingWasWritten();
    }

    public function test_the_service_asks_for_the_approval_itself_so_no_caller_can_leave_it_out(): void
    {
        $admin = $this->makeAdmin();

        try {
            app(PlatformAdminGrantService::class)->grant(adminId: $admin['id'], countries: ['KW'], level: PlatformAdminGrant::LEVEL_DAILY_OPERATIONS);
            $this->fail('the service made a level 2 grant nobody approved');
        } catch (PlatformAdminGrantRefusedException $refused) {
            $this->assertStringContainsString("needs the owner's approval", $refused->getMessage());
        }

        $this->assertNothingWasWritten();
    }

    public function test_a_reference_is_a_line_and_not_a_document(): void
    {
        $admin = $this->makeAdmin();
        $scope = ['admin_id' => $admin['id'], '--countries' => 'KW', '--level' => '2'];

        [$exit, $said] = $this->grantCommand($scope + ['--owner-approval' => str_repeat('م', PlatformAdminGrantService::OWNER_APPROVAL_LIMIT + 1)]);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString((string) PlatformAdminGrantService::OWNER_APPROVAL_LIMIT, $said);
        $this->assertNothingWasWritten();

        $longest = str_repeat('م', PlatformAdminGrantService::OWNER_APPROVAL_LIMIT);
        [$exit, $said] = $this->grantCommand($scope + ['--owner-approval' => $longest]);
        $this->assertSame(0, $exit, $said);
        $this->assertSame($longest, $this->lastGrantLine()['context']['owner_approval'], 'the trail keeps it whole');
    }

    public function test_monitoring_needs_no_approval_and_refuses_one_that_says_a_higher_level_was_meant(): void
    {
        $admin = $this->makeAdmin();

        [$exit, $said] = $this->grantCommand(['admin_id' => $admin['id'], '--countries' => 'KW', '--owner-approval' => self::WHERE_IT_IS_WRITTEN]);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--level=2', $said);
        $this->assertNothingWasWritten();

        [$exit, $said] = $this->grantCommand(['admin_id' => $admin['id'], '--countries' => 'KW']);
        $this->assertSame(0, $exit, $said);
        $this->assertArrayNotHasKey('owner_approval', $this->lastGrantLine()['context'], 'a monitor\'s line says what it always said');
    }

    /** The other half of "only by console": a signed-in operator of every capability, at level 2, asks every route, and no grant is made or changed. */
    public function test_no_route_of_the_api_makes_or_changes_a_grant(): void
    {
        $operator = $this->platformAdmin(
            countries: null,
            grantOverrides: ['capabilities' => json_encode(PlatformAdminGrant::CAPABILITIES), 'level' => PlatformAdminGrant::LEVEL_DAILY_OPERATIONS],
        );
        $other = $this->makeAdmin();
        $grants = DB::table('platform_admin_grants')->get()->toJson();
        $asked = 0;

        foreach ($this->platformRoutes() as $route) {
            [$method, $uri] = $this->requestTo($route);
            $token = $this->mintToken($operator, ['stepped_up_at' => now()]);

            $this->json($method, $uri . '?market=KW', ['admin_id' => $other['id'], 'level' => 2, 'countries' => ['KW'], 'capabilities' => ['alerts']], $this->bearer($token));
            $asked++;
        }

        $this->assertGreaterThan(30, $asked, 'the walk asked the API and did not skip it');
        $this->assertSame($grants, DB::table('platform_admin_grants')->get()->toJson());
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{0: int, 1: string}
     */
    private function grantCommand(array $arguments): array
    {
        $exit = Artisan::call('gcc:platform-admin:grant', $arguments);

        return [$exit, Artisan::output()];
    }

    private function assertNothingWasWritten(): void
    {
        $this->assertSame(0, DB::table('platform_admin_grants')->count(), 'no grant was written');
        $this->assertSame(0, DB::table('platform_admin_audit_logs')->count(), 'and no line says one was');
    }

    private function stored(int $adminId): string
    {
        return DB::table('platform_admin_grants')->where('admin_id', $adminId)->get()->toJson();
    }

    /** @return array{action: string, context: array<string, mixed>} */
    private function lastGrantLine(): array
    {
        $line = DB::table('platform_admin_audit_logs')->orderByDesc('id')->first();

        return ['action' => (string) $line->action, 'context' => json_decode((string) $line->context, true)];
    }
}
