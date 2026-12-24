<?php

namespace App\Services\Migrations;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs this programme's pending migrations on a disposable copy, one at a time, and says what each of them did to the structure (`m:997`).
 *
 * Each one is applied, compared with what it was meant to add, taken back, and applied again. The first that fails ends the run: what comes
 * after it was not rehearsed and the report says so.
 *
 * It works on the default connection of the moment, which its command sets to the copy. Its answers hold names, times and engine only, and
 * the message of a failed statement is replaced by its code, because a database repeats the refused row in it.
 */
final class MigrationRehearsal
{
    public const PASSED = 'passed';

    public const FAILED = 'failed';

    /** Its `down()` refused, on purpose, to throw away what the copy already holds: the way back was not walked. */
    public const REFUSES_TO_GO_BACK = 'refuses to go back';

    private static bool $isRunning = false;

    public function __construct(
        private readonly Migrator $migrator,
        private readonly ProgrammeMigrations $migrations,
        private readonly DatabaseStructure $structure,
    ) {
    }

    /** Whether the migration being run now is run by a rehearsal, which is what makes a rehearsal record possible and so cannot wait for one. */
    public static function isRunning(): bool
    {
        return self::$isRunning;
    }

    /**
     * @param callable(array{migration: string, result: string, seconds: float, added: list<string>, note: string}): void $tell
     * @return list<array{migration: string, result: string, seconds: float, added: list<string>, note: string}>
     */
    public function run(callable $tell): array
    {
        $steps = [];
        self::$isRunning = true;

        try {
            foreach ($this->migrations->pending($this->migrator->getRepository()->getRan()) as $migration) {
                $steps[] = $step = $this->rehearse($migration);
                $tell($step);

                if ($step['result'] === self::FAILED) {
                    break;
                }
            }
        } finally {
            self::$isRunning = false;
        }

        return $steps;
    }

    /** @return array{migration: string, result: string, seconds: float, added: list<string>, note: string} */
    private function rehearse(string $migration): array
    {
        $before = $this->structure->now();
        $started = hrtime(true);

        try {
            $this->apply($migration);
        } catch (Throwable $failure) {
            return $this->step($migration, self::FAILED, $started, [], 'going forward: ' . $this->withoutTheRow($failure));
        }

        $seconds = $this->secondsSince($started);
        $after = $this->structure->now();
        $made = $this->structure->difference($before, $after);
        $added = [...$made['added'], ...array_map(static fn (string $what): string => "changed {$what}", $made['changed'])];

        if ($made['gone'] !== []) {
            $added = [...$added, ...array_map(static fn (string $what): string => "gone {$what}", $made['gone'])];
        }

        if ($added === [] && $this->migrations->hasToAddSomething($migration)) {
            return $this->step($migration, self::FAILED, $seconds, [], 'it ran without an error and added nothing, so the database is not the one it was written for');
        }

        try {
            $this->takeBack($migration);
        } catch (Throwable $refusal) {
            return $refusal instanceof QueryException
                ? $this->step($migration, self::FAILED, $seconds, $added, 'going back: ' . $this->withoutTheRow($refusal))
                : $this->step($migration, self::REFUSES_TO_GO_BACK, $seconds, $added, class_basename($refusal));
        }

        $left = $this->structure->difference($before, $this->structure->now());

        try {
            $this->apply($migration);
        } catch (Throwable $failure) {
            return $this->step($migration, self::FAILED, $seconds, $added, 'going forward a second time: ' . $this->withoutTheRow($failure));
        }

        $differs = array_merge(...array_values($this->structure->difference($after, $this->structure->now())));

        return $differs === []
            ? $this->step($migration, self::PASSED, $seconds, $added, $this->whatStayed($left))
            : $this->step($migration, self::FAILED, $seconds, $added, 'applied a second time it leaves another structure: ' . implode(', ', $differs));
    }

    private function apply(string $migration): void
    {
        $this->migrator->run([$this->pathOf($migration)], ['step' => true]);
    }

    private function takeBack(string $migration): void
    {
        $this->migrator->rollback([$this->pathOf($migration)], ['step' => 1]);
    }

    private function pathOf(string $migration): string
    {
        return database_path("migrations/{$migration}.php");
    }

    /** @param array{added: list<string>, changed: list<string>, gone: list<string>} $left */
    private function whatStayed(array $left): string
    {
        $stayed = array_merge(...array_values($left));

        return $stayed === [] ? '' : 'its way back leaves: ' . implode(', ', $stayed);
    }

    private function withoutTheRow(Throwable $failure): string
    {
        return $failure instanceof QueryException
            ? 'the database refused a statement, code ' . implode(' ', array_filter([$failure->errorInfo[0] ?? null, $failure->errorInfo[1] ?? null]))
            : class_basename($failure) . ': ' . Str::limit($failure->getMessage(), 300);
    }

    private function secondsSince(int $started): float
    {
        return round((hrtime(true) - $started) / 1e9, 3);
    }

    /**
     * @param list<string> $added
     * @return array{migration: string, result: string, seconds: float, added: list<string>, note: string}
     */
    private function step(string $migration, string $result, int|float $timing, array $added, string $note): array
    {
        return ['migration' => $migration, 'result' => $result, 'seconds' => is_int($timing) ? $this->secondsSince($timing) : $timing, 'added' => $added, 'note' => $note];
    }

    /** The engine and its version, which the record of a rehearsal names. */
    public static function engine(): string
    {
        return DB::getDriverName() . ' ' . DB::connection()->getServerVersion();
    }
}
