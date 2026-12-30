<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Throwable;

/**
 * Work nobody has to wait for: during a request it runs once the answer has been sent, and everywhere else (a queue worker, a command) at once.
 *
 * The queue is the first choice for slow work. This is for what remains: a shop on the `sync` driver runs a "queued" job on the spot, which in a
 * checkout means the customer waits for a mail server or a courier. Where the server cannot close the answer first, see {@see WorkForTheClock}. What fails here is reported and stops nothing else.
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

        self::isWhereSomebodyWaits() ? app(Application::class)->terminating($guarded) : $guarded();
    }

    /** PHP-FPM and LiteSpeed can; mod_php and the built-in server hold the connection until the process is through. */
    public static function canCloseTheAnswerFirst(): bool
    {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    public static function isWhereSomebodyWaits(): bool
    {
        $kernel = app(Kernel::class);

        return method_exists($kernel, 'requestStartedAt') && $kernel->requestStartedAt() !== null;
    }
}
