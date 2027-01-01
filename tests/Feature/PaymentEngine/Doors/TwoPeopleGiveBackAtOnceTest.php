<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\RefundState;
use App\Models\CancellationReturn;
use App\Models\PaymentAttemptRefund;
use App\Services\Refund\MoneyOwedAfterACancellation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Payments\OpensTheRefundDeskOnTheEngine;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** Two employees press at the same moment, in separate processes and through the routes of the panel. Needs a real MySQL or MariaDB. */
class TwoPeopleGiveBackAtOnceTest extends TestCase
{
    use OpensTheRefundDeskOnTheEngine;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            self::markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->rememberLanguageFiles();
        $this->openTheRefundDeskOnTheEngine();
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_refund_two_people_press_together_is_sent_once(): void
    {
        $sent = $this->atOnce([$this->desk('digitally_paid'), $this->desk('digitally_paid'), $this->desk('digitally_paid'), $this->desk('digitally_paid')]);

        self::assertSame([1, 1], [$sent, DB::table('payment_attempt_refunds')->count()]);
        self::assertLessThanOrEqual(1, DB::table('refund_transactions')->count());
    }

    public function test_a_refund_sent_by_one_and_put_into_the_wallet_by_the_other_goes_back_once(): void
    {
        $sent = $this->atOnce([$this->desk('digitally_paid'), $this->desk('customer_wallet'), $this->desk('digitally_paid'), $this->desk('customer_wallet')]);

        self::assertSame(100.0, $sent * 100 + $this->inTheWallet());
    }

    public function test_the_money_of_a_cancelled_order_two_people_press_for_together_goes_back_once(): void
    {
        DB::table('refund_requests')->delete();
        $this->theOrderIsCancelled();

        $sent = $this->atOnce([
            $this->list(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID), $this->list(MoneyOwedAfterACancellation::INTO_THE_WALLET),
            $this->list(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID), $this->list(MoneyOwedAfterACancellation::INTO_THE_WALLET),
        ]);

        self::assertSame(100.0, $sent * 100 + $this->inTheWallet());
        self::assertLessThanOrEqual(1, CancellationReturn::query()->count());
    }

    public function test_the_desk_and_the_list_of_cancelled_orders_pressed_together_give_back_once(): void
    {
        $this->theOrderIsCancelled();

        $sent = $this->atOnce([
            $this->desk('digitally_paid'), $this->list(MoneyOwedAfterACancellation::INTO_THE_WALLET),
            $this->desk('customer_wallet'), $this->list(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID),
        ]);

        self::assertSame(100.0, $sent * 100 + $this->inTheWallet());
        self::assertSame($sent, PaymentAttemptRefund::query()->where('state', RefundState::GIVEN_BACK)->count());
    }

    private function theOrderIsCancelled(): void
    {
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['order_status' => 'canceled', 'payment_status' => 'paid']);
    }

    private function inTheWallet(): float
    {
        return (float) DB::table('wallet_transactions')->sum('credit');
    }

    /** @return array{uri: string, data: array<string, mixed>} */
    private function desk(string $paidBy): array
    {
        return ['uri' => self::UPDATE_REFUND_STATUS, 'data' => [
            'id' => RefundFlows::REFUND_ID, 'refund_status' => 'refunded', 'payment_method' => $paidBy, 'payment_info' => 'sent back', 'approved_note' => 'agreed',
        ]];
    }

    /** @return array{uri: string, data: array<string, mixed>} */
    private function list(string $way): array
    {
        return ['uri' => '/admin/refund-section/refund/cancelled-orders/' . RefundFlows::ORDER_ID . '/give-back', 'data' => ['way' => $way, 'note' => 'agreed', ...$this->theirPassword()]];
    }

    /** @param list<array{uri: string, data: array<string, mixed>}> $presses @return int how often the gateway was asked */
    private function atOnce(array $presses): int
    {
        $reports = ConcurrentRunner::run('payment_engine.press', array_map(static fn (array $press, int $place): array => [
            ...$press, 'admin' => $place % 2 === 0 ? self::THE_ONE_WHO_ASKS : self::THEIR_COLLEAGUE, 'config' => config('gcc'),
        ], $presses, array_keys($presses)));
        foreach ($reports as $report) {
            self::assertTrue($report['ok'], ($report['error'] ?? '') . ' ' . ($report['message'] ?? '') . ' ' . implode(' ', $report['where'] ?? []));
            self::assertContains($report['result']['status'], [200, 302]);
        }
        self::assertTrue(ConcurrentRunner::ranAtTheSameTime($reports));

        return (int) array_sum(array_column(array_column($reports, 'result'), 'sent'));
    }
}
