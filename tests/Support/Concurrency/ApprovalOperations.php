<?php

namespace Tests\Support\Concurrency;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What a worker process does in the races over an approval (tests/Feature/Concurrency/AnApprovalCountsOnceConcurrencyTest.php): it sends one form
 * to the panel, through the form's own route and the middleware in front of it, as one administrator.
 *
 * WHERE the two processes meet is arranged and not left to the scheduler ({@see Rendezvous}), in one of two ways. Either one of them has read the
 * request under its lock and holds it while the other sends its form, or both have read the request before either of them has written anything.
 */
final class ApprovalOperations
{
    private const THE_ROW_IS_HELD = 'the-row-is-held';

    /**
     * A little more than a second, by which the second process writes later than the first. A column of times counts in seconds, and MariaDB calls
     * a row that is given the time it already holds unchanged, so within one second a missing condition could not be told from a kept one.
     */
    private const UNTIL_THE_CLOCK_HAS_MOVED = 1_100_000;

    /** The middleware that needs an installation, stood down here as every test of the panel stands it down. */
    private const NEEDS_AN_INSTALLATION = [
        Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
        RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
    ];

    /**
     * @param array{admin: int, uri: string, data?: array<string, mixed>, holds_the_row_for?: int, waits_for_the_row?: bool, meets_the_other?: bool} $args
     * @return array{status: int, told: string, held_for: float}
     */
    public static function sendAForm(array $args, int $index): array
    {
        foreach (self::NEEDS_AN_INSTALLATION as $middleware) {
            app()->instance($middleware, new class {
                public function handle(Request $request, Closure $next): mixed
                {
                    return $next($request);
                }
            });
        }
        auth('admin')->setUser(Admin::query()->findOrFail($args['admin']));

        if (isset($args['holds_the_row_for'])) {
            self::afterTheFirstReadOfARequest(insideATransaction: true, do: static function () use ($args): void {
                Rendezvous::mark(self::THE_ROW_IS_HELD);
                usleep($args['holds_the_row_for']);
            });
        }
        if ($args['meets_the_other'] ?? false) {
            self::afterTheFirstReadOfARequest(insideATransaction: false, do: static function () use ($index): void {
                Rendezvous::mark("read-{$index}");
                Rendezvous::waitFor('read-' . (1 - $index));
                usleep($index * self::UNTIL_THE_CLOCK_HAS_MOVED);
            });
        }
        $heldFor = ($args['waits_for_the_row'] ?? false) ? Rendezvous::waitFor(self::THE_ROW_IS_HELD) : 0.0;

        $answer = app(Kernel::class)->handle(Request::create(
            uri: $args['uri'],
            method: 'POST',
            parameters: $args['data'] ?? [],
            server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
        ));

        return ['status' => $answer->getStatusCode(), 'told' => self::toldBy(content: (string) $answer->getContent()), 'held_for' => $heldFor];
    }

    /** Runs once, when this process has read a request: under the lock of its row, or before it has asked for one. */
    private static function afterTheFirstReadOfARequest(bool $insideATransaction, callable $do): void
    {
        $done = false;
        DB::listen(static function (QueryExecuted $query) use (&$done, $insideATransaction, $do): void {
            $isTheRead = str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from `approval_requests`');

            if ($done || !$isTheRead || (DB::transactionLevel() > 0) !== $insideATransaction) {
                return;
            }

            $done = true;
            $do();
        });
    }

    /** The sentence of a JSON answer, or the toasts a page would have shown. */
    private static function toldBy(string $content): string
    {
        $toasts = array_map(static fn (mixed $toast): string => (string) data_get($toast, 'message'), (array) session('laravel-toaster-magic::messages', []));

        return trim((string) (json_decode($content, true)['message'] ?? '') . ' ' . implode(' ', $toasts));
    }
}
