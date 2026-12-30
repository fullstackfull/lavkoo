<?php

namespace App\Services\Audit;

use Generator;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use Throwable;

/**
 * The chain of the panel's audit trail. Each run ties the lines since the last one together, with their numbers, and ties itself to the run before:
 * a line taken out, put in or moved is seen, and so is the end of the trail being cut off. Writing a line is never made to wait for it.
 *
 * The lines of the last hour are left for the next run, because one of them may belong to an action that is still going on.
 */
final class TrailLinks
{
    use DetectsConcurrencyErrors;

    private const TRAIL = 'audit_logs';

    private const LINKS = 'audit_log_links';

    private const READ_SIZE = 1000;

    /** Where the cache is not shared, two checks at once may stand in each other's way in the database. */
    private const ATTEMPTS = 5;

    private const SECONDS_OF_A_TURN = 600;

    private const SECONDS_TO_WAIT = 30;

    public function __construct(private readonly TiesKeptOutside $outside)
    {
    }

    public static function areThere(): bool
    {
        return Schema::hasTable(self::LINKS) && Schema::hasColumn(self::TRAIL, TrailSeal::COLUMN);
    }

    /** @return int how many lines the new link ties; none when nothing is old enough, or while another check ties them */
    public function link(): int
    {
        try {
            $turn = $this->takeATurn();
        } catch (LockTimeoutException) {
            return 0;
        }

        try {
            return $this->linkInTurn();
        } catch (Throwable $exception) {
            // Two that could not take turns, and the other one ties the lines.
            return $turn === null && $this->causedByConcurrencyError($exception) ? 0 : throw $exception;
        } finally {
            rescue(static fn () => $turn?->release(), report: false);
        }
    }

    /** A store without locks, or one whose table is not there, does not keep the lines from being tied. */
    private function takeATurn(): ?Lock
    {
        try {
            $turn = Cache::lock(self::LINKS, self::SECONDS_OF_A_TURN);
            $turn->block(self::SECONDS_TO_WAIT);

            return $turn;
        } catch (LockTimeoutException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('audit_trail.tied_without_taking_turns', ['cache' => config('cache.default'), 'why' => $exception::class]);

            return null;
        }
    }

    private function linkInTurn(): int
    {
        return DB::transaction(function (): int {
            $before = DB::table(self::LINKS)->orderByDesc('id')->lockForUpdate()->first();
            $from = (int) ($before->up_to_line ?? 0);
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
                'up_to_line' => $until,
                'lines' => $lines,
                'seal' => TrailSeal::over(text: $this->textOf(before: $before?->seal, until: $until, lines: $lines, digest: $digest)),
                'created_at' => now(),
            ]);

            return $lines;
        }, attempts: self::ATTEMPTS);
    }

    /**
     * The owner has looked: the ties kept before are not asked for, and the lines that have no seal by now, each by its number, are no alarm any more.
     *
     * A line that was tied once and whose tie does not hold or is gone may have lost its seal since, and stays an alarm.
     *
     * @return array{accepted: list<object>, refused: int} the accepted lines, with their number, action and time
     */
    public function beginAnew(): array
    {
        $accepted = [];
        $refused = 0;
        $sealsBegan = false;
        $ofThisStretch = [];
        $kept = $this->outside->all();
        $look = static function (object $row) use (&$sealsBegan, &$ofThisStretch): void {
            if ($sealsBegan && blank($row->seal)) {
                $ofThisStretch[] = (object) ['id' => (int) $row->id, 'action' => $row->action, 'created_at' => $row->created_at];
            }
            $sealsBegan = $sealsBegan || filled($row->seal);
        };

        $from = 0;
        foreach ($this->stretches(eachLine: $look) as $stretch) {
            // One that cannot be read, because its key is not known, is asked for in what was kept outside.
            $isTrusted = $stretch->holds ?? ($kept[$stretch->link->id] ?? $stretch->link->seal) === $stretch->link->seal;
            if ($isTrusted) {
                array_push($accepted, ...$ofThisStretch);
            } else {
                $refused += count($ofThisStretch);
            }
            $ofThisStretch = [];
            $from = (int) $stretch->link->up_to_line;
        }

        foreach ($this->rows(from: $from, until: PHP_INT_MAX) as $row) {
            $look($row);
        }
        [$tiedOnce, $neverTied] = collect($ofThisStretch)->partition('id', '<=', $this->outside->reach());
        array_push($accepted, ...$neverTied);

        $this->outside->beginAnew(accepted: LineNumbers::of(numbers: array_column($accepted, 'id')));

        return ['accepted' => $accepted, 'refused' => $refused + $tiedOnce->count()];
    }

    public function newest(): ?object
    {
        return DB::table(self::LINKS)->orderByDesc('id')->first();
    }

    /**
     * What is wrong with the trail, in sentences for the owner; none when it holds.
     *
     * @return array{broken: list<string>, unknown_key: int, tied: int, sealed: int, other_clock: int, accepted_unsealed: int, untied_since: ?string}
     */
    public function verify(): array
    {
        $found = ['broken' => [], 'unknown_key' => 0, 'tied' => 0, 'sealed' => 0, 'other_clock' => 0, 'accepted_unsealed' => 0, 'untied_since' => null, 'seals_began' => false, 'accepted' => $this->outside->accepted()];
        $before = null;
        $links = DB::table(self::LINKS)->orderBy('id')->get();

        foreach ($this->outside->all() as $number => $seal) {
            $here = $links->firstWhere('id', $number)?->seal;
            if ($here !== $seal) {
                $found['broken'][] = $here === null
                    ? "Tie number {$number} was kept outside the database and is not in it any more."
                    : "Tie number {$number} is not the one that was kept outside the database.";
            }
        }

        $eachLine = function (object $row) use (&$found): void {
            $this->read(row: $row, found: $found);
        };
        foreach ($this->stretches(eachLine: $eachLine) as $stretch) {
            $link = $stretch->link;
            $found['tied'] += $stretch->lines;
            $found['unknown_key'] += $stretch->holds === null ? 1 : 0;

            if ($stretch->holds === false) {
                $found['broken'][] = "Between line {$stretch->from} and line {$link->up_to_line} the trail is not what it was on {$link->created_at}: {$link->lines} lines were tied then, {$stretch->lines} are there now.";
            }

            $before = $link;
        }

        $yesterday = now()->subDay()->toDateTimeString();
        foreach ($this->rows(from: (int) ($before->up_to_line ?? 0), until: PHP_INT_MAX) as $row) {
            $this->read(row: $row, found: $found);
            $found['untied_since'] ??= filled($row->seal) && $row->created_at < $yesterday ? $row->created_at : null;
        }
        unset($found['seals_began'], $found['accepted']);

        return $found;
    }

    /**
     * Reads the tied lines, one tie after the other, and says of each whether it holds, or null where its key is not known.
     *
     * @param callable(object): void $eachLine
     * @return Generator<int, object{link: object, from: int, lines: int, holds: ?bool}>
     */
    private function stretches(callable $eachLine): Generator
    {
        $before = null;
        foreach (DB::table(self::LINKS)->orderBy('id')->get() as $link) {
            $from = (int) ($before->up_to_line ?? 0);
            [$lines, $digest] = $this->digestOf(from: $from, until: (int) $link->up_to_line, eachLine: $eachLine);
            $holds = TrailSeal::isOver(seal: $link->seal, text: $this->textOf(before: $before?->seal, until: (int) $link->up_to_line, lines: $lines, digest: $digest));

            yield (object) ['link' => $link, 'from' => $from, 'lines' => $lines, 'holds' => $holds];
            $before = $link;
        }
    }

    /** @param array<string, mixed> $found */
    private function read(object $row, array &$found): void
    {
        $holds = TrailSeal::holds(row: $row);
        $found['sealed'] += $holds === true ? 1 : 0;
        $found['unknown_key'] += $holds === null && filled($row->seal) ? 1 : 0;

        $found['other_clock'] += $holds === true && TrailSeal::secondsOff(row: $row) !== 0 ? 1 : 0;

        if ($holds === false) {
            $found['broken'][] = "Line {$row->id} ({$row->action}) was changed after it was written.";
        }
        $isMissing = $found['seals_began'] && blank($row->seal);
        $isAccepted = $isMissing && $found['accepted']->has((int) $row->id);
        $found['accepted_unsealed'] += $isAccepted ? 1 : 0;
        if ($isMissing && !$isAccepted) {
            $found['broken'][] = "Line {$row->id} ({$row->action}) has no seal, though lines before it have one: it was changed or put in past the application, or written by a program that was still running from before the update.";
        }
        $found['seals_began'] = $found['seals_began'] || filled($row->seal);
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
            hash_update($digest, $row->id . '|' . $row->seal . '|' . TrailSeal::textOf(row: $row) . "\n");
            $lines++;
            $eachLine === null || $eachLine($row);
        }

        return [$lines, hash_final($digest)];
    }

    private function rows(int $from, int $until): LazyCollection
    {
        return DB::table(self::TRAIL)->select('*')
            // Without this the time would be told by the time zone the database has today.
            ->when(in_array(DB::getDriverName(), ['mysql', 'mariadb'], true), static fn ($lines) => $lines->selectRaw('UNIX_TIMESTAMP(created_at) as ' . TrailSeal::MOMENT))
            ->where('id', '>', $from)->where('id', '<=', $until)->lazyById(self::READ_SIZE);
    }

    private function textOf(?string $before, int $until, int $lines, string $digest): string
    {
        return implode('|', [$before ?? 'the beginning', $until, $lines, $digest]);
    }
}
