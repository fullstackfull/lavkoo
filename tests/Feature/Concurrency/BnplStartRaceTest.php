<?php

namespace Tests\Feature\Concurrency;

use App\Models\BnplPaymentAttempt;
use App\Models\PaymentRequest;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAPayLaterCheckout;
use Tests\Support\Concurrency\ConcurrentRunner;

/**
 * One pay-later payment opened by separate processes at the same instant, over its real address: a customer with two tabs, or a page that is
 * opened again while its provider is slow (D2-09, first criterion).
 *
 * Needs a real MySQL or MariaDB: what is measured is a lock on the payment's own row and what a second process reads after waiting for it, and
 * SQLite in memory is private to one process.
 */
class BnplStartRaceTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;

    private const HELD = 300_000;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->buildAPayLaterCheckout();
    }

    /**
     * All four have read that nobody tried this payment yet, and each keeps the payment for a moment after reading which number is next, so a
     * second one that did not wait for the first would ask for its promise under the first one's name.
     */
    public function test_four_that_open_one_payment_together_each_have_an_attempt_under_a_name_of_its_own(): void
    {
        $payment = $this->aStartedPayment();

        $answers = $this->opened(array_map(fn (int $tab): array => [
            'payment' => $payment->id, 'holds_the_payment_for' => self::HELD, 'reads_with' => ["tab-{$tab}", 'tab-1', 'tab-2', 'tab-3', 'tab-4'],
        ], range(1, 4)));

        $attempts = BnplPaymentAttempt::query()->orderBy('attempt_number')->get();
        $this->assertSame([1, 2, 3, 4], $attempts->pluck('attempt_number')->map(static fn (mixed $number): int => (int) $number)->all());
        $this->assertEqualsCanonicalizing(
            $attempts->pluck('external_identifier')->all(),
            array_merge(...array_column($answers, 'asked')),
            'the provider was asked for each of them once, under its own name',
        );
        foreach ($answers as $answer) {
            $this->assertSame(302, $answer['status']);
            $this->assertStringStartsWith('https://checkout.provider.example/session/', $answer['location'], 'and each customer is on their way to it');
        }
    }

    /** The notification of an earlier attempt is marking the payment paid and has not committed that yet. */
    public function test_a_payment_that_is_being_marked_paid_is_waited_for_and_no_second_promise_is_asked_for(): void
    {
        $payment = $this->aStartedPayment();

        $answers = $this->opened([
            ['op' => 'bnpl.pay_meanwhile', 'payment' => $payment->id, 'then' => 'paid', 'until' => 'opened', 'holds_the_payment_for' => self::HELD],
            ['payment' => $payment->id, 'after' => 'paid', 'at_the_payment' => 'opened'],
        ]);

        $this->assertSame(1, (int) PaymentRequest::query()->findOrFail($payment->id)->is_paid);
        $this->assertSame([], $answers[1]['asked']);
        $this->assertSame(0, BnplPaymentAttempt::query()->count());
        $this->assertStringContainsString('/payment-success', (string) $answers[1]['location'], 'and what is paid is not called a failure');
    }

    /**
     * @param list<array<string, mixed>> $openings
     * @return list<array{status: int, location: ?string, asked: list<string>}|null>
     */
    private function opened(array $openings): array
    {
        $reports = ConcurrentRunner::run('bnpl.open', array_map(static fn (array $opening): array => $opening + ['config' => config('gcc')], $openings));

        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'they ran at the same time');
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "process {$index} let an exception escape: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }

        return array_column($reports, 'result');
    }
}
