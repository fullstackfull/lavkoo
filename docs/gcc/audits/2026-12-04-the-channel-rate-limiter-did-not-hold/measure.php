<?php

/**
 * Measures what `ChannelRateLimiter` admits across a window boundary, beside what the fixed window it replaced admitted.
 *
 * Both numbers come out of ONE run so that neither has to be taken on trust: the shipped class is the real one, loaded from
 * `app/`, and `FixedWindowAsItWas` below is the algorithm it replaced, copied from commit history and kept here only so the
 * two can be driven side by side. Run it:
 *
 *   php docs/gcc/audits/2026-12-04-the-channel-rate-limiter-did-not-hold/measure.php
 */

use App\Services\SalesChannels\Exceptions\ChannelRateLimitedException;
use App\Services\SalesChannels\Support\ChannelRateLimiter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('CACHE_DRIVER=array');

require __DIR__ . '/../../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'sales_channels.http.max_wait_seconds' => 0]);

/** The fixed window this class used until 2026-12-04, kept for comparison only. Not production code and not called by anything. */
final class FixedWindowAsItWas
{
    public function acquire(string $key, int $max, int $perSeconds): void
    {
        $window = intdiv(time(), max(1, $perSeconds));
        $cacheKey = "was:{$key}:{$window}";

        try {
            Cache::add($cacheKey, 0, $perSeconds + 1);
            $count = (int) Cache::increment($cacheKey);
        } catch (\Throwable) {
            return;
        }
        if ($count <= $max) {
            return;
        }

        $wait = max(1, ($window + 1) * $perSeconds - time());
        if ($wait > (int) config('sales_channels.http.max_wait_seconds', 3)) {
            throw new ChannelRateLimitedException($wait);
        }
    }
}

/** Spends a budget at the end of one second and again at the start of the next, and says how many calls got out and how fast. */
function acrossTheBoundary(object $limiter, string $label, int $max): array
{
    Cache::store('array')->flush();
    do {
        usleep(20000);
    } while (microtime(true) - floor(microtime(true)) < 0.80);

    $started = microtime(true);
    $admitted = 0;
    $lastGotOut = $started;
    for ($phase = 0; $phase < 2; $phase++) {
        if ($phase > 0) {
            usleep(260000);
        }
        for ($call = 0; $call < $max; $call++) {
            try {
                $limiter->acquire($label, $max, 1);
                $admitted++;
                // The clock stops at the last call that got OUT, not at the end of the loop: a trailing wait is not a rate.
                $lastGotOut = microtime(true);
            } catch (ChannelRateLimitedException) {
                break;
            }
        }
    }

    return [$admitted, $lastGotOut - $started];
}

$max = 3;
printf("A limit of %d calls per second, spent either side of one window boundary:\n\n", $max);

foreach ([
    'the fixed window, as it was' => new FixedWindowAsItWas(),
    'the window it has now' => new ChannelRateLimiter(),
] as $label => $limiter) {
    [$admitted, $elapsed] = acrossTheBoundary($limiter, 'boundary', $max);
    printf("  %-30s %d calls in %.3fs\n", $label, $admitted, $elapsed);
}

printf("\nA store that cannot count (CACHE_DRIVER=null), against a limit of 1 call per hour:\n\n");

config(['cache.default' => 'null']);
$lines = 0;
// Attached ONCE. Attaching it inside the loop counted each line as many times as there had been iterations, and reported
// twenty lines for ten calls.
app('events')->listen(\Illuminate\Log\Events\MessageLogged::class, function () use (&$lines): void {
    $lines++;
});

foreach ([
    'the fixed window, as it was' => new FixedWindowAsItWas(),
    'the window it has now' => new ChannelRateLimiter(),
] as $label => $limiter) {
    $lines = 0;
    $admitted = 0;
    for ($call = 0; $call < 10; $call++) {
        try {
            $limiter->acquire('null-store', 1, 3600);
            $admitted++;
        } catch (ChannelRateLimitedException) {
            break;
        }
    }
    printf("  %-30s %d of 10 admitted, %d written down\n", $label, $admitted, $lines);
}
