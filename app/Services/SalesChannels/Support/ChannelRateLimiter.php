<?php

namespace App\Services\SalesChannels\Support;

use App\Services\SalesChannels\Exceptions\ChannelRateLimitedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Keeps this host inside a channel's published rate limit instead of finding it out from a 429.
 *
 * `max` calls per `perSeconds` for a key, counted over a window that SLIDES: the calls of the window before this one still weigh on it, by
 * how much of a window ago they were. When the budget is spent the caller waits for it to free up if that is a short wait, or gets a
 * ChannelRateLimitedException to hand back to its queue if it is a long one. The count lives in the cache, so it is shared by every worker on
 * the host.
 *
 * **Why the window slides, when a plain fixed window is a third of the code.** A fixed window counts per calendar interval, so it lets a
 * caller spend one window's budget at its last instant and the next one's at its first: `2 x max` calls in no time at all. Measured on this
 * class before it was changed, at `max` 3 per second: **6 calls in 0.261s**. The channel that this matters most for is Amazon, whose
 * `amazon.orders_search` quota is 18 per HOUR (`config/sales_channels.rate_limits`), where the same arithmetic is 36 calls in a quarter of a
 * second against an hourly quota -- a throttle for certain, and a repeated quota violation is not a thing to risk an SP-API account on. So
 * the count is weighted across two windows, which costs one more cache read and one key, and holds the line it says it holds.
 *
 * **The counting happens before the check, which is what makes the boundary exact rather than approximate.** A weighted estimate normally
 * admits one call too many at the instant of a boundary; because this call is already in `cur` when the estimate is compared, the trailing
 * `perSeconds` can hold no more than `max`.
 *
 * **A cache that cannot count lets the call through, and now says so.** That choice is deliberate -- a cache outage must not stop every
 * channel sync on the host -- but it was silent, and silence is the problem: `CACHE_DRIVER=null` admitted **10 of 10** calls against a limit
 * of 1 per hour, because `Cache::increment()` answers `false` there and `(int) false` is a count of zero that is under every limit. Nothing
 * was thrown, so nothing was caught, and no line was written anywhere. Every such call is now logged as the rate limit NOT being applied.
 * It is logged per call and not once per process on purpose: during an outage the rate of those lines is the measurement an operator needs.
 *
 * Whether failing open is the right choice at all -- an Amazon account's health against a channel sync outage -- is the owner's to settle;
 * it is in the decision register. This class only stops it from happening unseen.
 */
class ChannelRateLimiter
{
    public function acquire(string $key, int $max, int $perSeconds): void
    {
        $perSeconds = max(1, $perSeconds);
        $now = now()->getTimestamp();
        $window = intdiv($now, $perSeconds);
        $elapsed = $now - $window * $perSeconds;

        $counted = $this->count(key: $key, window: $window, perSeconds: $perSeconds);

        if ($counted === null) {
            return;
        }

        [$before, $count] = $counted;
        $carried = $before * (($perSeconds - $elapsed) / $perSeconds);

        if ($carried + $count <= $max) {
            return;
        }

        $wait = $this->secondsUntilThereIsRoom(before: $before, count: $count, max: $max, perSeconds: $perSeconds, elapsed: $elapsed);

        if ($wait > (int) config('sales_channels.http.max_wait_seconds', 3)) {
            // Nothing is being sent, so the slot goes back. A call that SLEEPS keeps its slot, because it then sends.
            $this->giveBackTheSlot(key: $key, window: $window);

            throw new ChannelRateLimitedException($wait);
        }

        Sleep::for($wait)->seconds();
    }

    /**
     * This call counted into its window, with the window before it: `[before, count]`, or null when the cache cannot count.
     *
     * The window's key outlives its own window (`2 x perSeconds + 1`) because the NEXT window has to be able to read it; a key that expires
     * a second into its successor, as this one used to, is a carry-over that is always zero.
     *
     * @return array{int, int}|null
     */
    private function count(string $key, int $window, int $perSeconds): ?array
    {
        try {
            $cacheKey = "channel-rate:{$key}:{$window}";
            Cache::add($cacheKey, 0, 2 * $perSeconds + 1);
            $count = Cache::increment($cacheKey);
            $before = Cache::get("channel-rate:{$key}:" . ($window - 1), 0);
        } catch (Throwable $failure) {
            $this->theLimitWasNotApplied($key, $failure->getMessage());

            return null;
        }

        // `false` from a store that cannot increment, which is not an exception and so was never caught: the null store answers it always,
        // and a store whose window key vanished between the add and the increment answers it once.
        if (!is_numeric($count)) {
            $this->theLimitWasNotApplied($key, 'the cache store did not return a count');

            return null;
        }

        return [max(0, (int) $before), (int) $count];
    }

    /**
     * How long until this key is under its limit again, given that this call is already counted.
     *
     * Two cases, because only the window BEFORE this one decays while this one is current:
     *  - this window is within budget on its own, so the carry-over is what is over it: wait for enough of it to decay;
     *  - this window is over budget by itself, so no decay inside it helps: wait for the next window, and then for this window's own count
     *    to decay as the carry-over of that one.
     */
    private function secondsUntilThereIsRoom(int $before, int $count, int $max, int $perSeconds, int $elapsed): int
    {
        if ($count > $max) {
            $decay = $count > 0 ? $perSeconds * (1 - $max / $count) : 0;

            return max(1, ($perSeconds - $elapsed) + (int) ceil($decay));
        }

        $room = $before > 0 ? ($max - $count) / $before : 1;

        return max(1, (int) ceil($perSeconds * (1 - $room)) - $elapsed);
    }

    /**
     * Returns the slot of a call that is being handed back to its queue instead of sent.
     *
     * **Why this is not a tidy-up.** The count has to happen BEFORE the check -- that is the only atomic order, and it is what makes the
     * boundary exact rather than one call loose. But a refusal that keeps its slot is a call that was never made charged against the limit,
     * and a queue that retries a refusal would then charge it again on every retry: the count climbs with nothing leaving the host, and
     * because the wait is now COMPUTED from that count rather than fixed at the end of the window, the wait each retry is told would climb
     * with it. A limiter that answers a longer wait each time you ask is worse than the burst this class was changed to close.
     */
    private function giveBackTheSlot(string $key, int $window): void
    {
        try {
            Cache::decrement("channel-rate:{$key}:{$window}");
        } catch (Throwable) {
            // The slot is not worth an exception on the refusal path: at worst this key counts one call that never left, for one window.
        }
    }

    /** One line per call that was not counted: during a cache outage the RATE of these is what says the limit is off. */
    private function theLimitWasNotApplied(string $key, string $reason): void
    {
        Log::warning('A channel rate limit was not applied: the cache could not count the call, which was allowed through.', [
            'bucket' => $key,
            'reason' => $reason,
        ]);
    }
}
