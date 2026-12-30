<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use App\Services\Monitoring\EventLog;
use App\Services\Platform\Policy;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Sheet;
use Symfony\Component\HttpFoundation\Response;

/**
 * A list that leaves a panel as a file is written into the audit trail: who took it, which list, with which filters and how many lines. One step for every
 * export of both panels, so that the next one cannot be forgotten. The lists of the sellers' app are written down as well, on the routes that name this step;
 * they have no limit in an hour, because the installed app would save the refusal as if it were the file.
 *
 * What was typed into a search is kept as "yes": it is a name or a telephone number as often as not, and the trail is kept for years.
 */
class RecordWhatIsDownloaded
{
    public const PER_HOUR = 'exports_per_hour';

    public const LARGE = 'export_lines_before_a_warning';

    private const PANELS = ['admin/', 'vendor/'];

    private const SELLERS_APP = 'api/v3/seller/';

    private const SHEETS = ['xlsx', 'xls', 'csv'];

    private const AN_HOUR = 3600;

    private const LONGEST_FILTER = 100;

    private static bool $linesAreCounted = false;

    public function __construct(private readonly Policy $policy, private readonly AuditLogger $audit, private readonly EventLog $diary)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Some addresses that give out a list answer every method.
        $isNamedAnExport = preg_match('/export|excel/i', (string) $request->route()?->uri()) === 1;
        $isOfTheApp = $request->is(self::SELLERS_APP . '*');
        if ((!$isNamedAnExport && !$request->isMethod('GET')) || !($isOfTheApp || $request->is(...array_map(static fn (string $panel): string => $panel . '*', self::PANELS)))) {
            return $next($request);
        }

        if ($isNamedAnExport && !$isOfTheApp && $this->isOverTheLimit(request: $request)) {
            return $this->refusal(request: $request);
        }

        $this->countTheLines(request: $request);
        $response = $next($request);

        if ($this->isAList(response: $response, isNamedAnExport: $isNamedAnExport)) {
            $isOfTheApp || RateLimiter::hit($this->keyOf(request: $request), self::AN_HOUR);
            $this->write(request: $request, response: $response);
        }

        return $response;
    }

    /** The lines of the sheets this request makes, their heads included, are kept on the request itself. */
    private function countTheLines(Request $request): void
    {
        $request->attributes->remove(self::class);

        if (!self::$linesAreCounted) {
            self::$linesAreCounted = true;
            Sheet::listen(AfterSheet::class, static function (AfterSheet $event): void {
                request()->attributes->set(self::class, (int) request()->attributes->get(self::class, 0) + $event->sheet->getDelegate()->getHighestDataRow());
            });
        }
    }

    private function isAList(Response $response, bool $isNamedAnExport): bool
    {
        $file = $this->fileOf(response: $response);

        return $response->isSuccessful() && $file !== null && ($isNamedAnExport || in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::SHEETS, true));
    }

    private function fileOf(Response $response): ?string
    {
        return preg_match('/^attachment.*?filename="?([^";]+)/i', (string) $response->headers->get('Content-Disposition'), $named) === 1 ? $named[1] : null;
    }

    private function write(Request $request, Response $response): void
    {
        $lines = $request->attributes->get(self::class);
        $most = $this->policy->int(self::LARGE);
        $isLarge = $most > 0 && $lines !== null && $lines >= $most;
        // The routes of the app share one name.
        $list = $request->is(self::SELLERS_APP . '*') ? null : $request->route()?->getName();
        $what = ['list' => $list ?? $request->route()?->uri(), 'file' => $this->fileOf(response: $response), 'lines' => $lines];

        $this->audit->record(action: 'export.downloaded', context: $what + ['filters' => $this->filtersOf(request: $request), 'unusually_large' => $isLarge]);

        if ($isLarge) {
            Log::warning('export.unusually_large', $what);
            $this->diary->record(type: EventLog::ALERT, severity: EventLog::WARNING, title: "Large export: {$what['list']}", key: 'export', context: ['lines' => $lines]);
        }
    }

    /** @return array<string, mixed> */
    private function filtersOf(Request $request): array
    {
        return collect($request->except(['_token', '_method']))
            // The sign-in of the app puts the seller among what was asked.
            ->filter(static fn (mixed $value): bool => filled($value) && !is_object($value))
            ->map(static fn (mixed $value, string $name): mixed => preg_match('/search|name|phone|email/i', $name) === 1 ? 'yes' : mb_substr(is_scalar($value) ? (string) $value : json_encode($value), 0, self::LONGEST_FILTER))
            ->all();
    }

    private function isOverTheLimit(Request $request): bool
    {
        $most = $this->policy->int(self::PER_HOUR);

        return $most > 0 && RateLimiter::tooManyAttempts($this->keyOf(request: $request), $most);
    }

    private function refusal(Request $request): Response
    {
        $why = translate('you_have_taken_many_lists_in_the_last_hour_please_wait_a_little');
        if ($request->expectsJson()) {
            return response()->json(['message' => $why], 429);
        }

        ToastMagic::warning($why);

        return back();
    }

    private function keyOf(Request $request): string
    {
        $panel = $request->is('admin/*') ? 'admin' : 'seller';

        return "exports:{$panel}:" . (auth($panel)->id() ?? $request->ip());
    }
}
