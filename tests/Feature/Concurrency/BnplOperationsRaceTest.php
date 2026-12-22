<?php

namespace Tests\Feature\Concurrency;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplOperationResult;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\DrivesABnplPayment;
use Tests\TestCase;

/**
 * Captures, refunds and a cancel of one buy-now-pay-later promise, asked by separate processes at the same instant (D2-09).
 *
 * What must hold whatever order they land in: the provider is never asked for more than was authorised, nor to send back more than was
 * captured, and never both to take the money and to give the promise up. The amounts are added up over what each process's own provider
 * was ASKED, not over what the attempt says afterwards, because a request that has left cannot be taken back.
 *
 * Needs a real MySQL or MariaDB: the guarantee is a row lock and what a second process reads after waiting for it, and SQLite in memory
 * is private to one process.
 */
class BnplOperationsRaceTest extends TestCase
{
    use DrivesABnplPayment;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->buildBnplSchema();
    }

    /**
     * The one interleaving, arranged rather than hoped for: the second capture is asked while the first is AT the provider, which is
     * the whole of the window, and answered before the first comes back.
     */
    public function test_a_capture_asked_while_another_is_at_the_provider_is_measured_against_what_is_left(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');

        [$first, $second] = $this->raced([
            ['method' => 'capture', 'amount' => '60.000', 'key' => 'first', 'at_the_provider' => 'first-is-out', 'until' => 'second-is-answered'],
            ['method' => 'capture', 'amount' => '60.000', 'key' => 'second', 'after' => 'first-is-out', 'then' => 'second-is-answered'],
        ], $attempt);

        $this->assertTrue($first['moved']);
        $this->assertSame(0, $second['asked'], 'sixty of a hundred was out: the provider is not asked for another sixty');
        $this->assertSame(BnplOperationResult::MORE_THAN_AUTHORISED, $second['refusal']);
        $this->assertSame('60.000', $attempt->refresh()->captured_amount);
    }

    public function test_simultaneous_captures_never_ask_for_more_than_was_authorised(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');

        $answers = $this->raced($this->sixTimes(method: 'capture', amount: '30.000'), $attempt);

        $this->assertSame(3, array_sum(array_column($answers, 'asked')), 'three thirties fit in a hundred and a fourth does not');
        $this->assertCount(3, array_filter($answers, static fn (array $answer): bool => $answer['refusal'] === BnplOperationResult::MORE_THAN_AUTHORISED));
        $this->assertSame('90.000', $attempt->refresh()->captured_amount);
        $this->assertSame('90.000', $attempt->settledTotalOf(Operation::Capture), 'and the rows say the same as the total');
        $this->assertSame('0.000', $attempt->heldTotalOf(Operation::Capture));
    }

    public function test_simultaneous_refunds_never_send_back_more_than_was_captured(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000', overrides: ['status' => AttemptStatus::Captured->value, 'captured_amount' => '100.000']);

        $answers = $this->raced($this->sixTimes(method: 'refund', amount: '30.000'), $attempt);

        $this->assertSame(3, array_sum(array_column($answers, 'asked')));
        $this->assertSame('90.000', $attempt->refresh()->refunded_amount);
        $this->assertSame('10.000', $attempt->refundableRemainder());
    }

    public function test_one_capture_asked_by_six_processes_is_asked_of_the_provider_once(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');

        $answers = $this->raced(array_fill(0, 6, ['method' => 'capture', 'amount' => '100.000', 'key' => 'one-press']), $attempt);

        $this->assertSame(1, array_sum(array_column($answers, 'asked')));
        $this->assertCount(5, array_filter($answers, static fn (array $answer): bool => $answer['already']), 'the other five are told it was already asked');
        $this->assertSame(1, BnplAttemptOperation::query()->count());
        $this->assertSame('100.000', $attempt->refresh()->captured_amount);
    }

    public function test_the_money_is_taken_or_the_promise_is_given_up_and_never_both(): void
    {
        $attempt = $this->anAuthorisedAttempt('100.000');

        [$capture, $cancel] = $this->raced([
            ['method' => 'capture', 'amount' => '100.000', 'key' => 'ship', 'at_the_provider' => 'capture-is-out', 'until' => 'cancel-is-answered'],
            ['method' => 'cancel', 'key' => 'give-up', 'after' => 'capture-is-out', 'then' => 'cancel-is-answered'],
        ], $attempt);

        $this->assertTrue($capture['moved']);
        $this->assertSame(0, $cancel['asked']);
        $this->assertSame(BnplOperationResult::CAPTURE_UNANSWERED, $cancel['refusal']);
        $this->assertSame(AttemptStatus::Captured, $attempt->refresh()->statusEnum());

        // Off the barrier with nothing arranged: whichever lands first is asked, and the other finds it there.
        $another = $this->anAuthorisedAttempt('100.000');
        $answers = $this->raced([
            ['method' => 'capture', 'amount' => '100.000', 'key' => 'ship'],
            ['method' => 'cancel', 'key' => 'give-up-1'],
            ['method' => 'capture', 'amount' => '100.000', 'key' => 'ship-again'],
            ['method' => 'cancel', 'key' => 'give-up-2'],
        ], $another);
        $this->assertSame(1, array_sum(array_column($answers, 'asked')), 'one of the four was asked of the provider');
        $this->assertTrue($another->refresh()->statusEnum()->isTerminal());
    }

    /** @return list<array<string, string>> */
    private function sixTimes(string $method, string $amount): array
    {
        return array_map(static fn (int $worker): array => ['method' => $method, 'amount' => $amount, 'key' => "{$method}-{$worker}"], range(1, 6));
    }

    /**
     * @param list<array<string, string>> $questions
     * @return list<array{asked: int, moved: bool, already: bool, refusal: ?string}>
     */
    private function raced(array $questions, BnplPaymentAttempt $attempt): array
    {
        $reports = ConcurrentRunner::run(
            'bnpl.ask',
            array_map(static fn (array $question): array => $question + ['attempt' => $attempt->getKey()], $questions),
        );

        $this->assertCount(count($questions), array_unique(array_column($reports, 'pid')), 'each question was asked by a process of its own');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'and they ran at the same time');
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "process {$index} let an exception escape: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }

        return array_column($reports, 'result');
    }
}
