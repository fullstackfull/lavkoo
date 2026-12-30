<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;

/**
 * The chain of the panel's audit trail. Each run ties the lines since the last one together, with their numbers, and ties itself to the run before:
 * a line taken out, put in or moved is seen, and so is the end of the trail being cut off. Writing a line is never made to wait for it.
 *
 * The lines of the last hour are left for the next run, because one of them may belong to an action that is still going on.
 */
final class TrailLinks
{
    private const TRAIL = 'audit_logs';

    private const LINKS = 'audit_log_links';

    private const READ_SIZE = 1000;

    public static function areThere(): bool
    {
        return Schema::hasTable(self::LINKS) && Schema::hasColumn(self::TRAIL, TrailSeal::COLUMN);
    }

    /** @return int how many lines the new link ties; none when nothing is old enough */
    public function link(): int
    {
        return DB::transaction(function (): int {
            $before = DB::table(self::LINKS)->orderByDesc('id')->lockForUpdate()->first();
            $from = (int) ($before->last_line_id ?? 0);
            $tooYoung = DB::table(self::TRAIL)->where('id', '>', $from)->where('created_at', '>=', now()->subHour())->min('id');
            $until = $tooYoung === null ? (int) DB::table(self::TRAIL)->max('id') : (int) $tooYoung - 1;

            if ($until <= $from) {
                return 0;
            }

            [$lines, $digest] = $this->digestOf(from: $from, until: $until);
            if ($lines === 0) {
                return 0;
            }

            DB::table(self::LINKS)->insert([
                'last_line_id' => $until,
                'lines' => $lines,
                'seal' => TrailSeal::over(text: $this->textOf(before: $before?->seal, until: $until, lines: $lines, digest: $digest)),
                'created_at' => now(),
            ]);

            return $lines;
        });
    }

    /**
     * What is wrong with the trail, in sentences for the owner; none when it holds.
     *
     * @return array{broken: list<string>, unknown_key: int, tied: int, sealed: int}
     */
    public function verify(): array
    {
        $found = ['broken' => [], 'unknown_key' => 0, 'tied' => 0, 'sealed' => 0];
        $before = null;

        foreach (DB::table(self::LINKS)->orderBy('id')->get() as $link) {
            $from = (int) ($before->last_line_id ?? 0);
            [$lines, $digest] = $this->digestOf(from: $from, until: (int) $link->last_line_id, eachLine: function (object $row) use (&$found): void {
                $this->read(row: $row, found: $found);
            });
            $holds = TrailSeal::isOver(seal: $link->seal, text: $this->textOf(before: $before?->seal, until: (int) $link->last_line_id, lines: $lines, digest: $digest));
            $found['tied'] += $lines;
            $found['unknown_key'] += $holds === null ? 1 : 0;

            if ($holds === false) {
                $found['broken'][] = "Between line {$from} and line {$link->last_line_id} the trail is not what it was on {$link->created_at}: {$link->lines} lines were tied then, {$lines} are there now.";
            }

            $before = $link;
        }

        foreach ($this->rows(from: (int) ($before->last_line_id ?? 0), until: PHP_INT_MAX) as $row) {
            $this->read(row: $row, found: $found);
        }

        return $found;
    }

    /** @param array{broken: list<string>, unknown_key: int, tied: int, sealed: int} $found */
    private function read(object $row, array &$found): void
    {
        $holds = TrailSeal::holds(row: $row);
        $found['sealed'] += $holds === true ? 1 : 0;
        $found['unknown_key'] += $holds === null && filled($row->seal) ? 1 : 0;

        if ($holds === false) {
            $found['broken'][] = "Line {$row->id} ({$row->action}) was changed after it was written.";
        }
    }

    /**
     * @param callable(object): void|null $eachLine
     * @return array{int, string}
     */
    private function digestOf(int $from, int $until, ?callable $eachLine = null): array
    {
        $digest = hash_init('sha256');
        $lines = 0;

        foreach ($this->rows(from: $from, until: $until) as $row) {
            hash_update($digest, $row->id . '|' . TrailSeal::textOf(row: $row) . "\n");
            $lines++;
            $eachLine === null || $eachLine($row);
        }

        return [$lines, hash_final($digest)];
    }

    private function rows(int $from, int $until): LazyCollection
    {
        return DB::table(self::TRAIL)->where('id', '>', $from)->where('id', '<=', $until)->lazyById(self::READ_SIZE);
    }

    private function textOf(?string $before, int $until, int $lines, string $digest): string
    {
        return implode('|', [$before ?? 'the beginning', $until, $lines, $digest]);
    }
}
