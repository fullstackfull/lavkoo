<?php

namespace Tests\Unit\SalesChannels;

use App\Services\SalesChannels\Exceptions\ChannelRateLimitedException;
use App\Services\SalesChannels\Support\ChannelRateLimiter;
use Carbon\Carbon;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Sleep;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * The module's only rate guard, which until this file had no test of its own anywhere.
 *
 * `ChannelHttp` is the single way out to a channel and it calls `acquire()` before every send, so whatever this class admits is what leaves
 * the host. One case in ChannelHttpTest drove it -- one call allowed, the second handed back -- and nothing drove the window's edge, a cache
 * that cannot count, or the number the caller is told to wait. Two of those three were wrong.
 *
 * Every window here is driven by the clock rather than by sleeping: the limiter asks `now()`, so `setTestNow` puts it anywhere in a window.
 */
class ChannelRateLimiterHoldsTheLineTest extends TestCase
{
    private const WINDOW = 60;

    private const MAX = 4;

    /** A timestamp exactly on a window boundary, so "the start of a window" means what it says. */
    private const START = '2026-12-04 10:00:00';

    private ChannelRateLimiter $limiter;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array', 'sales_channels.http.max_wait_seconds' => 0]);
        Cache::store('array')->flush();
        $this->at(0);
        $this->limiter = new ChannelRateLimiter();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Puts the clock this many seconds past the start of a window, which is where the limiter reads it from. */
    private function at(int $seconds): void
    {
        Carbon::setTestNow(Carbon::parse(self::START)->addSeconds($seconds));
    }

    /** @return int the number admitted before one was refused */
    private function spend(int $calls, string $bucket = 'account-1:trendyol.orders_list', int $max = self::MAX, int $perSeconds = self::WINDOW): int
    {
        $admitted = 0;

        for ($call = 0; $call < $calls; $call++) {
            try {
                $this->limiter->acquire($bucket, $max, $perSeconds);
                $admitted++;
            } catch (ChannelRateLimitedException) {
                break;
            }
        }

        return $admitted;
    }

    private function refusalOf(string $bucket = 'account-1:trendyol.orders_list', int $max = self::MAX, int $perSeconds = self::WINDOW): ChannelRateLimitedException
    {
        try {
            $this->limiter->acquire($bucket, $max, $perSeconds);
        } catch (ChannelRateLimitedException $refusal) {
            return $refusal;
        }

        $this->fail('the call was admitted where a refusal was expected');
    }

    /** @return list<array{string, string, array<string, mixed>}> */
    private function linesWrittenWhile(callable $work): array
    {
        $lines = [];
        Event::listen(MessageLogged::class, function (MessageLogged $logged) use (&$lines): void {
            $lines[] = [$logged->level, $logged->message, $logged->context];
        });

        $work();

        return $lines;
    }

    public function test_a_bucket_spends_its_budget_and_the_next_call_is_handed_back(): void
    {
        $this->assertSame(self::MAX, $this->spend(self::MAX + 3));
    }

    /**
     * The defect this file was written for. A fixed window counts per calendar interval, so the budget of two windows can be spent either
     * side of one instant; measured on this class before it was changed, at 3 calls per second, SIX calls went out in 0.261 seconds. The
     * window that matters is the one that has just passed, not the one the calendar is in.
     */
    public function test_the_window_before_this_one_still_weighs_on_this_one(): void
    {
        $this->assertSame(self::MAX, $this->spend(self::MAX), 'the first window is spent');

        $this->at(self::WINDOW);

        $this->assertSame(0, $this->spend(self::MAX), 'a new calendar window is not a new budget while the last one is still warm');
        $this->assertSame(15, $this->refusalOf()->retryAfterSeconds, 'a quarter of the window frees a quarter of its calls');
    }

    /**
     * Room comes back as the last window ages, a part at a time: a quarter of a window gone is a quarter of its calls free.
     *
     * Each row is its own bucket and its own spent window, so no row depends on what the row before it left behind.
     */
    public function test_the_carry_over_decays_so_room_returns_a_part_at_a_time(): void
    {
        foreach ([0 => 0, 15 => 1, 30 => 2, 45 => 3, 59 => 3] as $secondsIn => $free) {
            $bucket = 'account-1:decay-' . $secondsIn;

            $this->at(0);
            $this->assertSame(self::MAX, $this->spend(self::MAX, $bucket), 'the window before is spent in full');

            $this->at(self::WINDOW + $secondsIn);
            $this->assertSame($free, $this->spend(self::MAX, $bucket), $secondsIn . 's into the next window');
        }
    }

    /**
     * A window spent OVER its budget is not freed by its own end. Four per minute with five already sent means the fifth has to age out
     * before a sixth may go, which is twelve seconds into the next window -- not its start, which is what the old code answered.
     */
    public function test_a_window_spent_over_its_budget_waits_past_the_next_windows_start(): void
    {
        config(['sales_channels.http.max_wait_seconds' => 1000]);
        Sleep::fake();

        $this->spend(self::MAX);
        $this->limiter->acquire('account-1:trendyol.orders_list', self::MAX, self::WINDOW);

        Sleep::assertSlept(fn (\DateInterval $slept): bool => $slept->s === 72, 1);
    }

    /**
     * The failure that was already running in CI before any of this was changed, pinned as a case.
     *
     * `ChannelHttpTest::test_our_own_limiter_makes_a_short_wait_and_hands_back_a_long_one` sets a limit of ONE call per 3600 seconds and
     * asserts the second call is handed back. It FAILED in run 735's strict-mode MariaDB job -- *"Failed asserting that exception of type
     * ChannelRateLimitedException is thrown"* -- the one failure in 9697 tests and 805,009 assertions. The progress block carrying that
     * `F` was printed at 10:00:23 and the one before it at 09:59:18, so the test ran inside a 65-second interval containing 10:00:00,
     * which for a window of 3600 seconds is the only instant at which the window turns over. The first call fell in the 09:00 window and
     * the second in the 10:00 one, the count began again at one, and `1 <= 1` let it through.
     *
     * **Not the engine's doing**, whatever the job is called: this class reads no database at all, and the other 56 jobs of that same
     * commit passed. The boundary defect, in the wild, on an hourly quota -- which is exactly the quota Amazon publishes for
     * `orders_search`. A test nobody could explain had been telling the truth.
     *
     * One second apart, across that boundary, and the call is refused -- for 3600 seconds, because with a budget of one and one call
     * already made, no room returns until that window has fully aged out.
     */
    public function test_the_hour_boundary_that_failed_in_ci_still_refuses_the_second_call(): void
    {
        $bucket = 'account-1:amazon.orders_search';

        Carbon::setTestNow(Carbon::parse('2026-12-04 10:59:59'));
        $this->assertSame(1, $this->spend(1, $bucket, max: 1, perSeconds: 3600), 'the hour\'s one call');

        Carbon::setTestNow(Carbon::parse('2026-12-04 11:00:00'));
        $this->assertSame(3600, $this->refusalOf($bucket, max: 1, perSeconds: 3600)->retryAfterSeconds);
    }

    public function test_two_buckets_do_not_share_a_budget(): void
    {
        $this->assertSame(self::MAX, $this->spend(self::MAX + 1, 'account-1:trendyol.orders_list'));
        $this->assertSame(self::MAX, $this->spend(self::MAX + 1, 'account-1:trendyol.claims_list'));
        $this->assertSame(self::MAX, $this->spend(self::MAX + 1, 'account-2:trendyol.orders_list'));
    }

    public function test_a_short_wait_is_slept_through_and_a_long_one_is_handed_back(): void
    {
        config(['sales_channels.http.max_wait_seconds' => 15]);
        Sleep::fake();

        $this->spend(self::MAX);
        $this->at(self::WINDOW);

        $this->limiter->acquire('account-1:trendyol.orders_list', self::MAX, self::WINDOW);
        Sleep::assertSlept(fn (\DateInterval $slept): bool => $slept->s === 15, 1);

        // Thirty, not fifteen: the call above SLEPT, which means it went out, so it holds its slot and the next call waits out two.
        // And the two refusals answer the same number as each other, which is the whole point of handing a refused slot back -- a queue
        // that keeps asking is not told a longer wait each time for calls that never left.
        config(['sales_channels.http.max_wait_seconds' => 29]);
        $this->assertSame(30, $this->refusalOf()->retryAfterSeconds);
        $this->assertSame(30, $this->refusalOf()->retryAfterSeconds);
    }

    /**
     * `CACHE_DRIVER=null` is a configuration, not a fault, and on it every channel rate limit on the host was off: `Cache::increment()`
     * answers `false` there, `(int) false` is a count of zero, and zero is under every limit. Nothing was thrown, so the catch never saw
     * it, and no line was written anywhere. The call still goes through -- a cache outage must not stop every sync on the host -- but it is
     * no longer silent.
     */
    public function test_a_store_that_cannot_count_lets_the_call_through_and_writes_a_line_for_each(): void
    {
        config(['cache.default' => 'null']);

        $lines = $this->linesWrittenWhile(fn () => $this->assertSame(10, $this->spend(10), 'a limit of four admitted ten'));

        $this->assertCount(10, $lines, 'one line per call that was not counted: during an outage their rate is the measurement');
        $this->assertSame('warning', $lines[0][0]);
        $this->assertStringContainsString('was not applied', $lines[0][1]);
        $this->assertSame('account-1:trendyol.orders_list', $lines[0][2]['bucket'] ?? null);
    }

    public function test_a_store_that_throws_lets_the_call_through_and_writes_a_line(): void
    {
        Cache::shouldReceive('add')->andThrow(new RuntimeException('Connection refused [tcp://127.0.0.1:6379]'));

        $lines = $this->linesWrittenWhile(fn () => $this->limiter->acquire('account-1:trendyol.orders_list', self::MAX, self::WINDOW));

        $this->assertCount(1, $lines);
        $this->assertSame('warning', $lines[0][0]);
        $this->assertStringContainsString('Connection refused', $lines[0][2]['reason'] ?? '');
    }

    /** The line names the bucket, which is an account id and an operation, and carries nothing else from the call. */
    public function test_the_line_it_writes_carries_no_secret(): void
    {
        config(['cache.default' => 'null']);

        $lines = $this->linesWrittenWhile(fn () => $this->limiter->acquire('account-1:amazon.lwa_token', 1, 10));

        $this->assertSame(['bucket', 'reason'], array_keys($lines[0][2]));
    }

    protected function tearDownMockery(): void
    {
        Mockery::close();
    }
}
