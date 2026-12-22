<?php

namespace Tests\Feature\Concurrency;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAdminAuditVerifier;
use Illuminate\Support\Facades\DB;
use Tests\Feature\PlatformAdmin\PlatformAdminTestCase;
use Tests\Support\BuildsPlatformStaffWorld;
use Tests\Support\Concurrency\ConcurrentRunner;

/**
 * Two operators at the same moment, against a real engine: what the second one records as the state before is what the first one left.
 *
 * The first operator is held right after their act has read what it replaces, and the second sends theirs while the first is held there. Without a turn to
 * wait for, both read the same state and the trail says twice that nothing stood before. The trail's own row is what they take turns on, from the first read
 * to the last write; the issue's row is held besides, for a writer that is not an act of this API.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so there is nobody to race.
 */
class PlatformAdminActsConcurrencyTest extends PlatformAdminTestCase
{
    use BuildsPlatformStaffWorld;

    private const MARKET = 'KW';

    private const SHOP = 10;

    private const PRODUCT = 400;

    private const HOLD_MICROSECONDS = 900000;

    private int $issue;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two acts cannot race.');
        }

        $this->buildStaffCountryTable();
        DB::table('sellers')->insert(['id' => self::SHOP, 'f_name' => 'Shop', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('products')->insert([
            'id' => self::PRODUCT, 'name' => 'Lamp', 'added_by' => 'seller', 'user_id' => self::SHOP, 'product_type' => 'physical', 'status' => 1,
            'request_status' => 1, 'current_stock' => 3, 'storefront_country' => self::MARKET,
        ]);
        $this->issue = (int) DB::table('support_tickets')->insertGetId([
            'customer_id' => 1, 'subject' => 'Late', 'type' => 'delivery', 'priority' => 'medium', 'description' => 'Written by the customer', 'status' => 'open',
            'storefront_country' => self::MARKET, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_two_assignments_at_once_record_who_the_issue_really_went_from(): void
    {
        [$first, $second] = [$this->makeAdmin()['id'], $this->makeAdmin()['id']];

        $reports = $this->race(
            path: "support-issues/{$this->issue}/assignee",
            reads: 'support_tickets',
            bodies: [['assignee_id' => $first], ['assignee_id' => $second]],
        );

        $this->assertSame([200, 200], $this->statusesOf($reports));
        $this->assertSame(
            [[['assigned_to' => null], ['assigned_to' => $first]], [['assigned_to' => $first], ['assigned_to' => $second]]],
            $this->movesOf('support_issues.assign'),
            'the second operator took the issue from the employee the first one had just given it to',
        );
        $this->assertSame($second, (int) DB::table('support_tickets')->where('id', $this->issue)->value('assigned_admin_id'));
        $this->assertTrue(app(PlatformAdminAuditVerifier::class)->verify()->intact);
    }

    /** What stands is the newest row of a log here, so there is no row whose lock would say that a newer one is on its way. */
    public function test_two_changes_of_one_setting_at_once_record_the_change_each_one_replaced(): void
    {
        $reports = $this->race(
            path: 'market-settings?market=' . self::MARKET,
            reads: 'platform_market_settings',
            bodies: [['setting' => 'delivery_window', 'value' => 'The same day'], ['setting' => 'delivery_window', 'value' => 'Tomorrow']],
        );

        $this->assertSame([200, 200], $this->statusesOf($reports));
        [$older, $newer] = DB::table('platform_market_settings')->orderBy('id')->pluck('id')->all();
        $this->assertSame(
            [[['change_id' => null], ['change_id' => (int) $older]], [['change_id' => (int) $older], ['change_id' => (int) $newer]]],
            $this->movesOf('market_settings.write'),
        );
        $this->assertSame('The same day', $reports[1]['result']['body']['data']['from'], 'and the second operator is told what they replaced');
    }

    public function test_two_decisions_about_one_task_at_once_record_the_decision_each_one_replaced(): void
    {
        $task = ['seller_id' => self::SHOP, 'task' => 'payouts.request'];

        $reports = $this->race(
            path: 'seller-task-approvals?market=' . self::MARKET,
            reads: 'platform_seller_task_approvals',
            bodies: [$task + ['decision' => 'approved'], $task + ['decision' => 'withheld']],
        );

        $this->assertSame([200, 200], $this->statusesOf($reports));
        $this->assertSame(
            [[['decision' => null], ['decision' => 'approved']], [['decision' => 'approved'], ['decision' => 'withheld']]],
            $this->movesOf('seller_task_approvals.decide'),
        );
    }

    /** One open ask to a product is the rule of this act, and two operators at once are the case it is about. */
    public function test_two_asks_about_one_product_at_once_open_one_review(): void
    {
        $reports = $this->race(
            path: 'stock-reviews',
            reads: 'platform_stock_reviews',
            bodies: [['product_id' => self::PRODUCT], ['product_id' => self::PRODUCT]],
        );

        $this->assertSame([200, 409], $this->statusesOf($reports));
        $this->assertSame('stock_review_already_open', $reports[1]['result']['body']['errors'][0]['code']);
        $this->assertSame(1, DB::table('platform_stock_reviews')->count());
    }

    public function test_an_assignment_waits_for_whoever_is_writing_the_issue_and_records_what_they_left(): void
    {
        [$outsider, $mine] = [$this->makeAdmin()['id'], $this->makeAdmin()['id']];

        $reports = ConcurrentRunner::run('platform_admin.act', [
            ['op' => 'platform_admin.move_the_issue_from_outside', 'issue' => $this->issue, 'employee' => $outsider, 'hold_microseconds' => self::HOLD_MICROSECONDS],
            $this->act(path: "support-issues/{$this->issue}/assignee", body: ['assignee_id' => $mine], after: 'the-outsider-has-written-the-row'),
        ]);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(200, $reports[1]['result']['status']);
        $this->assertSame([[['assigned_to' => $outsider], ['assigned_to' => $mine]]], $this->movesOf('support_issues.assign'));
    }

    /**
     * Two operators, each with a session of their own, send one act each: the first is held once it has read `$reads`, and the second begins there.
     *
     * @param array{0: array<string, mixed>, 1: array<string, mixed>} $bodies
     *
     * @return list<array<string, mixed>>
     */
    private function race(string $path, string $reads, array $bodies): array
    {
        $reports = ConcurrentRunner::run('platform_admin.act', [
            $this->act(path: $path, body: $bodies[0]) + ['reads' => $reads, 'hold_microseconds' => self::HOLD_MICROSECONDS],
            $this->act(path: $path, body: $bodies[1], after: 'the-first-act-has-read-what-it-replaces'),
        ]);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');

        return $reports;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function act(string $path, array $body, ?string $after = null): array
    {
        $admin = $this->platformAdmin([self::MARKET], grantOverrides: [
            'level' => PlatformAdminGrant::LEVEL_DAILY_OPERATIONS,
            'capabilities' => json_encode(PlatformAdminGrant::CAPABILITIES),
        ]);

        return ['path' => self::PREFIX . '/' . $path, 'body' => $body, 'token' => $this->mintToken($admin)] + ($after === null ? [] : ['after' => $after]);
    }

    /** @return list<array{0: array<string, mixed>, 1: array<string, mixed>}> what each line of one action says stood before and stands after, in the order of the chain */
    private function movesOf(string $action): array
    {
        return DB::table('platform_admin_audit_logs')->where('action', $action)->orderBy('id')->pluck('context')->map(static function (string $context): array {
            $line = json_decode($context, true);

            return [$line['before'], $line['after']];
        })->all();
    }

    /** @param list<array<string, mixed>> $reports @return list<int> */
    private function statusesOf(array $reports): array
    {
        return array_map(static fn (array $report): int => (int) $report['result']['status'], $reports);
    }

    /** @param list<array<string, mixed>> $reports @return list<string> what went wrong in each worker that did not finish, or nothing */
    private function problemsOf(array $reports): array
    {
        $problems = [];
        foreach ($reports as $index => $report) {
            if (!($report['ok'] ?? false)) {
                $problems[] = "worker {$index}: " . (string) ($report['error'] ?? '?') . ' ' . (string) ($report['message'] ?? '');
            }
        }

        return $problems;
    }
}
