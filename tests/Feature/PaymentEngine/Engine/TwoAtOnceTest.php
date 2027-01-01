<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use Tests\Support\Concurrency\ConcurrentRunner;

/** The same moment in separate processes. Needs a real MySQL or MariaDB: SQLite in memory is private to one process. */
final class TwoAtOnceTest extends PaymentEngineTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            self::markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
        $this->aShopThatCollects();
    }

    public function test_a_page_opened_four_times_sends_one_payment(): void
    {
        $attempt = $this->anAttempt();

        self::assertSame(1, $this->sum('started', $this->atOnce('start', array_fill(0, 4, ['attempt' => $attempt->id]))));
    }

    public function test_two_payments_for_one_order_opened_together_send_one(): void
    {
        $order = $this->anOrderOf('AE', null);
        $attempts = [$this->anAttempt(order: $order), $this->anAttempt(order: $order)];

        $reports = $this->atOnce('start', array_map(static fn (Attempt $attempt): array => ['attempt' => $attempt->id], $attempts));

        // The one that came later may be sent once the first is known to wait for a customer; never while nobody knows.
        $sent = PaymentAttempt::query()->whereNotNull('sent_at')->orderBy('sent_at')->get();
        self::assertSame($sent->count(), $this->sum('started', $reports));
        self::assertSame(0, PaymentAttempt::query()->where('state', PaymentState::SENT)->count());
        self::assertGreaterThanOrEqual(1, $sent->count());
    }

    public function test_two_ways_for_one_order_opened_together_show_one_thing_to_pay_with(): void
    {
        $order = $this->anOrderOf('AE', null);
        $attempts = [$this->anAttempt(order: $order), $this->anAttempt(order: $order)];

        $this->atOnce('start_shown', array_map(static fn (Attempt $attempt): array => ['attempt' => $attempt->id], $attempts));

        self::assertSame(1, PaymentAttempt::query()->whereNotNull('shown')->count());
        self::assertSame(1, PaymentAttempt::query()->whereNotNull('sent_at')->count());
    }

    public function test_news_of_one_payment_heard_four_times_at_once_is_carried_out_once(): void
    {
        $attempt = $this->aSentOne();

        $reports = $this->atOnce('paid', array_fill(0, 4, ['attempt' => $attempt->id]));

        self::assertSame(1, $this->sum('carried_out', $reports));
        self::assertSame(PaymentState::COLLECTED, PaymentAttempt::query()->sole()->state);
        self::assertNull(PaymentAttempt::query()->sole()->raised);
    }

    public function test_two_attempts_for_one_order_paid_at_the_same_moment_are_carried_out_once_and_shown(): void
    {
        $order = $this->anOrderOf('AE', null);
        $first = $this->aSentOne(order: $order);
        $second = $this->aSentOne(order: $order);

        $reports = $this->atOnce('paid', [['attempt' => $first->id], ['attempt' => $second->id]]);

        self::assertSame(1, $this->sum('carried_out', $reports));
        self::assertSame(2, PaymentAttempt::query()->where('state', PaymentState::COLLECTED)->count(), 'The money of both is written down.');
        self::assertSame(2, PaymentAttempt::query()->where('raised', AttemptRaised::COLLECTED_TWICE)->count(), 'And both are shown.');
    }

    public function test_refunds_asked_at_once_never_come_to_more_than_was_paid(): void
    {
        $paid = $this->aPaidOne();

        $reports = $this->atOnce('give_back', array_map(static fn (int $desk): array => ['attempt' => $paid->id, 'amount' => '60', 'as' => "desk-$desk"], range(1, 4)));
        self::assertSame(1, $this->sum('sent', $reports));
        self::assertSame(1, PaymentAttemptRefund::query()->count());
        self::assertSame(3, count(array_keys(array_column($reports, 'refusal'), 'this_is_more_than_what_is_left_to_give_back', true)));

        $reports = $this->atOnce('give_back', array_fill(0, 3, ['attempt' => $paid->id, 'amount' => '10', 'as' => 'one decision']));
        self::assertSame(1, $this->sum('sent', $reports));
    }

    public function test_of_people_who_publish_at_one_moment_one_is_heard_and_the_others_are_told(): void
    {
        $drafts = array_map(static fn (int $by): PaymentSettingsVersion => app(SettingsVersions::class)->draft(by: $by), range(1, 3));

        $reports = $this->atOnce('publish', array_map(static fn (PaymentSettingsVersion $draft): array => ['draft' => $draft->id], $drafts));

        self::assertSame([1], array_values(array_filter(array_column($reports, 'number'))));
        self::assertSame(2, count(array_filter(array_column($reports, 'stale'))));
        self::assertSame(1, PaymentSettingsVersion::query()->where('state', PaymentSettingsVersion::PUBLISHED)->count());
    }

    private function aSentOne(?int $order = null): PaymentAttempt
    {
        $attempt = $this->anAttempt(order: $order);
        app(AsksTheProvider::class)->start(attemptId: $attempt->id, returnTo: 'https://shop.test/back', notifyAt: '');

        return $this->rowOf($attempt);
    }

    private function aPaidOne(): PaymentAttempt
    {
        $attempt = $this->aSentOne();
        $this->fake->provider->collect($attempt->id);
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        return $attempt->refresh();
    }

    /** @param list<array<string, mixed>> $arguments @return list<array<string, mixed>> */
    private function atOnce(string $operation, array $arguments): array
    {
        $reports = ConcurrentRunner::run("payment_engine.$operation", array_map(static fn (array $one): array => [...$one, 'config' => config('gcc')], $arguments));
        foreach ($reports as $report) {
            self::assertTrue($report['ok'], ($report['error'] ?? '') . ' ' . ($report['message'] ?? '') . ' ' . implode(' ', $report['where'] ?? []));
        }
        self::assertTrue(ConcurrentRunner::ranAtTheSameTime($reports));

        return array_column($reports, 'result');
    }

    /** @param list<array<string, mixed>> $reports */
    private function sum(string $figure, array $reports): int
    {
        return array_sum(array_column($reports, $figure));
    }
}
