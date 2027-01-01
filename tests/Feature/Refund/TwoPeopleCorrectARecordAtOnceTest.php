<?php

namespace Tests\Feature\Refund;

use App\Models\MoneyNotHandedOver;
use App\Services\Refund\MoneyOwedAfterACancellation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Payments\SendsMoneyBackFromThePageOfMyFatoorah;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** People press at the same moment, in separate processes and through the routes of the panel. Needs a real MySQL or MariaDB. */
class TwoPeopleCorrectARecordAtOnceTest extends TestCase
{
    use RestoresLanguageFiles;
    use SendsMoneyBackFromThePageOfMyFatoorah;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            self::markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->rememberLanguageFiles();
        $this->theOrderWasPaidThroughMyFatoorah();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_two_who_correct_one_record_send_its_money_once(): void
    {
        $this->theDeskWrote(100, 'cash');

        $this->atOnce(array_map(fn (int $person): array => $this->thePage(100, ['refund-' . RefundFlows::REFUND_ID], 'person ' . $person), range(1, 4)));

        self::assertSame([[100.0], 1], [$this->sentBack(), MoneyNotHandedOver::query()->count()]);
    }

    public function test_cash_and_the_gateway_pressed_together_come_to_what_was_paid(): void
    {
        $this->theOrderIsCancelled();
        $cash = ['uri' => '/admin/refund-section/refund/cancelled-orders/' . RefundFlows::ORDER_ID . '/give-back', 'data' => [
            'way' => MoneyOwedAfterACancellation::IN_CASH, 'note' => 'agreed', ...$this->theirPassword(),
        ]];

        $this->atOnce([$cash, $this->thePage(100, [], 'one'), $cash, $this->thePage(100, [], 'two')]);

        self::assertSame(100.0, array_sum($this->sentBack()) + (float) DB::table('cancellation_returns')->where('way', MoneyOwedAfterACancellation::IN_CASH)->sum('amount'));
    }

    /** @param list<string> $ticked @return array{uri: string, data: array<string, mixed>} */
    private function thePage(float $amount, array $ticked, string $comment): array
    {
        return ['uri' => $this->thePageOfTheRefund(), 'data' => $this->typedOnThePage($amount, $ticked, $ticked === [] ? null : 'Nobody came for it', $comment)];
    }

    /** @param list<array{uri: string, data: array<string, mixed>}> $presses */
    private function atOnce(array $presses): void
    {
        $reports = ConcurrentRunner::run('myfatoorah.press', array_map(static fn (array $press): array => [
            ...$press, 'admin' => 1, 'config' => ['gcc' => config('gcc'), 'myfatoorah' => config('myfatoorah')],
        ], $presses));
        foreach ($reports as $report) {
            self::assertTrue($report['ok'], ($report['error'] ?? '') . ' ' . ($report['message'] ?? '') . ' ' . implode(' ', $report['where'] ?? []));
            self::assertSame(302, $report['result']['status']);
        }
        self::assertTrue(ConcurrentRunner::ranAtTheSameTime($reports));
    }
}
