<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Throwable;

/**
 * Work nobody has to wait for: during a request it runs once the answer has been sent, and everywhere else (a queue worker, a command) at once.
 *
 * The queue is the first choice for slow work. This is for what remains: a shop on the `sync` driver runs a "queued" job on the spot, which in a
 * checkout means the customer waits for a mail server or a courier. What fails here is reported and stops nothing else.
 */
final class AfterTheAnswer
{
    public static function run(callable $work): void
    {
        $guarded = static function () use ($work): void {
            try {
                $work();
            } catch (Throwable $failure) {
                report($failure);
            }
        };

        self::anAnswerIsBeingMade() ? app(Application::class)->terminating($guarded) : $guarded();
    }

    private static function anAnswerIsBeingMade(): bool
    {
        $kernel = app(Kernel::class);

        return method_exists($kernel, 'requestStartedAt') && $kernel->requestStartedAt() !== null;
    }
}
