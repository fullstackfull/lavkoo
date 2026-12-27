<?php

namespace App\Providers;

use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Put into the copy of the code a test world runs by `mark.php`, and nowhere else. Every answer says in three headers what the request did:
 * `X-Wrote` holds the rows it inserted, changed and deleted, with their values, and the work it queued; `X-Showed` holds the records it read
 * and how many of them can be found in the answer; `X-Asked` holds the questions to the database that carry a word the request brought. Tables of the machinery (sessions, caches, traces) are left out.
 */
class ShowsWhatItDid extends ServiceProvider
{
    private const MACHINERY = '/^(sessions|cache|jobs|failed_jobs|telemetry_|monitoring_|analytics_|visitor|admin_wallet_histories$|oauth_|personal_access_tokens|recent_searches|error_logs|audit_logs|.*_audits?$)/';

    /** @var array<int, string> */
    public static array $wrote = [];

    /** @var array<int, string> */
    public static array $asked = [];

    /** @var array<int, string> */
    public static array $brought = [];

    /** @var array<string, array<int, Model>> */
    public static array $read = [];

    public function boot(): void
    {
        if ($this->app->runningInConsole() || $this->app->environment() === 'production') {
            return;
        }
        DB::listen(static function (QueryExecuted $query): void {
            if (preg_match('/^\s*(insert (?:ignore )?into|update|delete from|replace into)\s+`?(\w+)/i', $query->sql, $found) && !preg_match(self::MACHINERY, $found[2])) {
                self::$wrote[] = self::written(sql: $query->sql, values: $query->bindings);
            } elseif (self::$brought !== [] && count(self::$asked) < 40) {
                $carried = array_filter($query->bindings, static fn (mixed $value): bool => is_scalar($value) && in_array(mb_strtolower(trim((string) $value, '%')), self::$brought, true));
                if ($carried !== [] && preg_match('/from\s+`?(\w+)/i', $query->sql, $found)) {
                    self::$asked[] = $found[1] . ': ' . implode(', ', array_unique($carried)) . (str_contains($query->sql, 'count(') ? ' (counted)' : '');
                }
            }
        });
        Event::listen('eloquent.retrieved: *', static function (string $name, array $models): void {
            $kind = class_basename($models[0]);
            if (count(self::$read[$kind] ?? []) < 200) {
                self::$read[$kind][] = $models[0];
            }
        });
        Event::listen(JobQueued::class, static function (JobQueued $event): void {
            self::$wrote[] = 'queued ' . class_basename(is_object($event->job) ? ($event->job->class ?? $event->job) : (string) $event->job);
        });
        $this->app->instance(self::class, $this);
        $this->app->make(Kernel::class)->prependMiddleware(self::class);
    }

    public function handle(Request $request, Closure $next): mixed
    {
        [self::$wrote, self::$read, self::$asked] = [[], [], []];
        self::$brought = array_values(array_filter(array_map(static fn (mixed $value): string => mb_strtolower(trim((string) $value)), array_filter(Arr::flatten($request->all()), 'is_scalar')), static fn (string $value): bool => $value !== '' && strlen($value) < 60));
        $answer = $next($request);
        $wrote = preg_replace('/[^\x20-\x7E]+/', '?', json_encode(array_slice(array_values(array_unique(self::$wrote)), 0, 14), JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '[]');
        $answer->headers->set('X-Wrote', substr($wrote, 0, 5000));
        $answer->headers->set('X-Showed', substr(json_encode(self::shown((string) $answer->getContent())), 0, 1500));
        $answer->headers->set('X-Asked', substr(preg_replace('/[^\x20-\x7E]+/', '?', json_encode(array_values(array_unique(self::$asked)), JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '[]'), 0, 1200));

        return $answer;
    }

    /** @return array<string, string> the kind of a record => how many of those read are in the answer, `12/15` */
    private static function shown(string $answer): array
    {
        $text = html_entity_decode(preg_replace('/\\\\u([0-9a-f]{4})/i', '&#x$1;', $answer), ENT_QUOTES);
        $shown = [];
        foreach (self::$read as $kind => $models) {
            $found = 0;
            foreach ($models as $model) {
                $words = array_filter(array_intersect_key($model->getAttributes(), array_flip(['name', 'title', 'f_name', 'email', 'phone', 'code', 'slug', 'transaction_id', 'order_group_id', 'comment', 'message', 'description', 'address', 'order_amount', 'amount', 'id'])), static fn (mixed $value): bool => is_scalar($value) && strlen((string) $value) > 2);
                foreach ($words as $word) {
                    if (str_contains($text, (string) $word)) {
                        $found++;
                        break;
                    }
                }
            }
            $shown[$kind] = $found . '/' . count($models);
        }

        return $shown;
    }

    /** @param array<int, mixed> $values */
    private static function written(string $sql, array $values): string
    {
        foreach ($values as $value) {
            $said = $value === null ? 'null' : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : mb_strimwidth((string) $value, 0, 60, '~'));
            $sql = preg_replace('/\?/', str_replace(['\\', '$', '?'], ['\\\\', '\\$', '¿'], $said), $sql, 1);
        }

        return mb_strimwidth(preg_replace(['/`/', '/\s+/'], ['', ' '], $sql), 0, 420, '~');
    }
}
