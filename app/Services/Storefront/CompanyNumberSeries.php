<?php

namespace App\Services\Storefront;

use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The next number of one series of the company that sold an order: its invoices, and the credit notes of what it gave back (GCC-13, D1-03, R-018).
 *
 * Each kind of paper has a table of its own with `(series_key, number)` unique in it, so the two are counted apart. What makes a number right is the same
 * for both and is here once: it is one more than the highest of its series, taken under a lock, and a paper that has a number keeps it.
 *
 * Tokens of a format, each replaced once: `{series}` the company's series key, `{number}` the number, `{number:N}` the number padded with zeros to N digits,
 * `{year}` the four-digit year the paper is dated in, `{country}` the country the order was sold in where the order carries a market. The country and not the
 * shop, because the series is the company's and a company has one in its country: two shops there number in one sequence, and it reads the same whichever sold.
 */
final class CompanyNumberSeries
{
    use DetectsConcurrencyErrors;

    private const MAXIMUM_PRINTED_LENGTH = 64;

    private const TOKENS_OF_A_FORMAT = '/\{(?:series|year|country|number(?::\d{1,2})?)\}/';

    private const TOKENS_OF_THE_NUMBER = '/\{number(?::\d{1,2})?\}/';

    /**
     * How many times one allocation may be tried. Eight rather than five, which CI exhausted, and bounded rather than endless: an
     * allocation that cannot get a number after eight tries with a growing pause is pathological contention, and failing is more honest
     * than a number nobody can account for.
     */
    private const TRIES = 8;

    /** The floor of the pause between tries, in microseconds. The pause is random, between this and a ceiling that doubles with every try. */
    private const LEAST_PAUSE_MICROSECONDS = 2000;

    /**
     * The number this paper has in its series, given to it now when it has none. Null, with nothing written, when the format renders nothing usable.
     *
     * @param array<string, int|string> $paper the columns that name the paper in its table, which are unique there
     * @param array<string, mixed> $andWrite what else the row of a new number keeps
     */
    public function take(string $table, array $paper, string $series, string $format, mixed $order, mixed $dated, array $andWrite = []): ?string
    {
        return $this->retryingTheDeadlockThatTheFirstNumberOfASeriesIs(fn (): ?string => DB::transaction(function () use ($table, $paper, $series, $format, $order, $dated, $andWrite): ?string {
            // Asked again inside the transaction: two requests for one paper can arrive together, and the second must find the first one's row rather than
            // take a second number. The unique key on the paper is the floor under this, not the check.
            $taken = DB::table($table)->where($paper)->lockForUpdate()->value('formatted');

            if (is_string($taken) && $taken !== '') {
                return $taken;
            }

            // The last number OF THIS SERIES, locked, so a concurrent allocation in the same series waits instead of reading the same
            // highest number. Another company's series is not locked by it: a Kuwaiti paper does not wait for a Saudi one.
            $highest = (int) DB::table($table)->where('series_key', $series)->lockForUpdate()->max('number');
            $number = $highest + 1;
            $formatted = $this->draw(format: $format, series: $series, number: $number, soldIn: data_get($order, 'storefront_country'), dated: $dated);

            if ($formatted === null) {
                return null;
            }

            DB::table($table)->insert($paper + $andWrite + [
                'series_key' => $series,
                'number' => $number,
                'legal_entity_id' => $this->entityIdOf($order),
                'formatted' => $formatted,
                'allocated_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $formatted;
        }));
    }

    /** The format configured under this key, or null when no paper can be numbered in it. */
    public function formatOf(string $configKey): ?string
    {
        return $this->usable(config($configKey));
    }

    /** This format, or null when it is none: it names no number, or it holds a brace that is no token, which a paper would print as it stands. */
    public function usable(mixed $format): ?string
    {
        $format = is_string($format) ? trim($format) : '';
        $besideItsTokens = (string) preg_replace(self::TOKENS_OF_A_FORMAT, '', $format);

        return preg_match(self::TOKENS_OF_THE_NUMBER, $format) === 1 && strpbrk($besideItsTokens, '{}') === false ? $format : null;
    }

    /**
     * Runs one allocation, retrying the deadlock that the FIRST number of a series is, with a pause between tries.
     *
     * **Why a deadlock at all.** The locking read of the highest number of a series finds no row when the series is empty, so it holds the
     * GAP of the unique key on (series_key, number) rather than a record -- and the gaps of two series are adjacent in that index, so a
     * Kuwaiti allocation and a Saudi one inserting their first number can each wait for the other's gap. The read is still right: it is
     * what makes two invoices of ONE series take two numbers instead of the same one. What is wrong is retrying in lockstep.
     *
     * **Why not `DB::transaction(..., attempts: 5)`, which this was.** Laravel's own retry is immediate, so two colliding allocations
     * collide again at once, and five immediate tries is five collisions rather than five chances: CI run 46874463062 exhausted them on
     * MariaDB 11.4.2 and failed an invoice, while eight runs of the same case on MariaDB 10.11.14 passed. A failed invoice is not a
     * tolerable outcome of two orders being paid at the same moment, and the engine's timing is not something this code gets to choose.
     *
     * So each try waits a short RANDOM time before the next -- a few milliseconds, growing -- which is what breaks the lockstep: the two
     * losers of a collision come back at different moments and one finds the other's row committed. The budget is deliberate rather than
     * large: an allocation that cannot get a number after this many tries is a genuinely pathological contention and a failure is the
     * honest answer, not a number nobody can account for.
     *
     * **Why the span doubles.** One that grows by a step ends after about a tenth of a second in all, which a busy machine outruns: a single
     * try can take longer there, so the losers were still in step at the eighth. Of 3,600 first invoices of eight companies started together
     * on MariaDB 10.11.14, at a load of about 60 on four processors, 107 got no number. With a span that doubles, 9 did.
     *
     * The work is idempotent, which is what makes a retry safe: each try re-reads the order's own row first (and returns the number the
     * winner wrote, if there is one) and then the highest number of the series, both of which the winner has committed by then.
     *
     * @param callable(): ?string $allocate
     */
    private function retryingTheDeadlockThatTheFirstNumberOfASeriesIs(callable $allocate): ?string
    {
        $lastFailure = null;

        for ($try = 1; $try <= self::TRIES; $try++) {
            try {
                return $allocate();
            } catch (Throwable $failure) {
                if (!$this->isTheGapLockCollision($failure)) {
                    throw $failure;
                }

                $lastFailure = $failure;

                if ($try < self::TRIES) {
                    usleep(random_int(self::LEAST_PAUSE_MICROSECONDS, self::LEAST_PAUSE_MICROSECONDS * 2 ** $try));
                }
            }
        }

        throw $lastFailure;
    }

    /** Whether this failure is the transient one this retry exists for, and not a schema, data or logic error wearing the same class. */
    private function isTheGapLockCollision(Throwable $failure): bool
    {
        return $failure instanceof QueryException && $this->causedByConcurrencyError($failure);
    }

    /**
     * The series key frozen on the order, from the company's record it carries. Read from the ORDER's own copy and never from the registry
     * as it is today: an invoice reissued after the company changed its series must print the number it was given.
     */
    public function keyOf(mixed $order): ?string
    {
        $record = data_get($order, 'entity_snapshot');

        if (is_string($record)) {
            $record = json_decode($record, associative: true);
        }

        $series = is_array($record) ? ($record['invoice_series_key'] ?? null) : null;

        if (!is_string($series)) {
            return null;
        }

        $series = trim($series);

        return $series === '' ? null : mb_substr($series, 0, 16);
    }

    private function entityIdOf(mixed $order): ?int
    {
        $id = data_get($order, 'legal_entity_id');

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    /** The text a paper of this number prints, or null when the format draws nothing usable -- a paper gets no half-rendered identifier. */
    public function draw(string $format, string $series, int $number, mixed $soldIn, mixed $dated): ?string
    {
        $year = $dated === null ? date('Y') : date('Y', strtotime((string) $dated) ?: time());

        $text = preg_replace_callback(
            '/\{number:(\d{1,2})\}/',
            static fn (array $match): string => str_pad((string) $number, (int) $match[1], '0', STR_PAD_LEFT),
            $format,
        ) ?? $format;

        $text = str_replace(
            ['{series}', '{number}', '{year}', '{country}'],
            [$series, (string) $number, $year, is_string($soldIn) ? StorefrontCountry::of($soldIn) : ''],
            $text,
        );

        $text = trim($text);

        return $text === '' || mb_strlen($text) > self::MAXIMUM_PRINTED_LENGTH ? null : $text;
    }
}
