<?php

namespace Tests\Support\Concurrency;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What a worker process does in the races over the acts of the platform admin API (tests/Feature/Concurrency/PlatformAdminActsConcurrencyTest.php).
 *
 * One operator is held right after their act has read what it replaces, and the other one sends theirs while the first is held there: the moment at which a
 * reader that waits for nobody would take the same state for the one before its own act.
 */
final class PlatformAdminActOperations
{
    private const FIRST_HAS_READ = 'the-first-act-has-read-what-it-replaces';

    private const OUTSIDER_HAS_WRITTEN = 'the-outsider-has-written-the-row';

    /**
     * One act through its route, as the phone of an operator sends it.
     *
     * @param array{path: string, body: array<string, mixed>, token: string, reads?: string, reads_to_write?: bool, hold_microseconds?: int, after?: string} $args `reads` names the table
     *                                                                                                      whose read holds this process, and `after` the point it waits for;
     *                                                                                                      with `reads_to_write` only a read that takes the row counts
     *
     * @return array{status: int, body: mixed}
     */
    public static function act(array $args): array
    {
        config(['gcc.platform_admin.enabled' => true, 'gcc.platform_admin.mfa.required' => false]);

        if (isset($args['reads'])) {
            self::holdAfterTheFirstReadOf(table: (string) $args['reads'], microseconds: (int) ($args['hold_microseconds'] ?? 0), toWrite: (bool) ($args['reads_to_write'] ?? false));
        }

        if (isset($args['after'])) {
            Rendezvous::waitFor((string) $args['after']);
        }

        $response = app(HttpKernel::class)->handle(Request::create(
            uri: $args['path'],
            method: 'POST',
            server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $args['token']],
            content: json_encode($args['body'], JSON_THROW_ON_ERROR),
        ));

        return ['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getContent(), true)];
    }

    /**
     * Somebody who is not an act of this API gives the issue to an employee, in a transaction that ends a moment after it wrote the row.
     *
     * @param array{issue: int, employee: int, hold_microseconds: int} $args
     *
     * @return array{moved: int}
     */
    public static function moveTheIssueFromOutside(array $args): array
    {
        return DB::transaction(static function () use ($args): array {
            $moved = DB::table('support_tickets')->where('id', $args['issue'])->update(['assigned_admin_id' => $args['employee']]);
            Rendezvous::mark(self::OUTSIDER_HAS_WRITTEN);
            usleep($args['hold_microseconds']);

            return ['moved' => $moved];
        });
    }

    private static function holdAfterTheFirstReadOf(string $table, int $microseconds, bool $toWrite): void
    {
        $held = false;
        DB::listen(static function (QueryExecuted $query) use (&$held, $table, $microseconds, $toWrite): void {
            if ($held || !str_starts_with($query->sql, 'select') || !str_contains($query->sql, "from `{$table}`") || ($toWrite && !str_contains($query->sql, 'for update'))) {
                return;
            }

            $held = true;
            Rendezvous::mark(self::FIRST_HAS_READ);
            usleep($microseconds);
        });
    }
}
