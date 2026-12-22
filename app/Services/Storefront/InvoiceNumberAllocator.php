<?php

namespace App\Services\Storefront;

use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The invoice number of an order, inside the series of the company that issued it (GCC-13, D1-03).
 *
 * The platform prints the order's id on its invoice, and six markets share that one sequence. A tax authority reads a company's invoice
 * series as the company's own: unbroken, gapless, and not interleaved with five other markets' invoices. So a company with a series key
 * gets a series, and an order gets one number from it, once.
 *
 * **What is the owner's and is NOT decided here.** The FORMAT (`gcc.invoice.series.format`) has no default, deliberately: an invoice
 * number's shape is a legal and fiscal choice, and inventing one would put a made-up identifier on a tax document. With no format there is
 * no allocation and the invoice prints the order id, as it does today. The MOMENT of assignment is the owner's too; this allocates at
 * issuance -- the first time an invoice of that order is rendered -- which is the usual reading, and the whole mechanism is off until the
 * owner turns it on.
 *
 * **Saudi Arabia is unchanged.** `gcc.invoice.series.enabled` ships false, so nothing is written and nothing is read; every invoice prints
 * what it printed before, and `of()` answers null on every path that is not fully configured.
 *
 * Available tokens of the format, each replaced once: `{series}` the company's series key, `{number}` the number, `{number:N}` the number
 * padded with zeros to N digits, `{year}` the four-digit year the order was placed in (its `created_at`, not today), `{country}` the
 * country the order was sold in where the order carries a market. The country and not the shop, because the series is the company's and a
 * company has one in its country: two shops there number their invoices in one sequence, and the sequence reads the same whichever sold.
 */
final class InvoiceNumberAllocator
{
    use DetectsConcurrencyErrors;

    private const TABLE = 'legal_entity_invoice_numbers';

    private const MAXIMUM_PRINTED_LENGTH = 64;

    /**
     * How many times one allocation may be tried. Eight rather than five, which CI exhausted, and bounded rather than endless: an
     * allocation that cannot get a number after eight tries with a growing pause is pathological contention, and failing is more honest
     * than a number nobody can account for.
     */
    private const TRIES = 8;

    /** The floor of the pause between tries, in microseconds. The pause is random, between this and a ceiling that doubles with every try. */
    private const LEAST_PAUSE_MICROSECONDS = 2000;

    /** The number this order's invoice prints, or null when the invoice prints the order id as it always has. Reads; never writes. */
    public function of(mixed $order): ?string
    {
        $orderId = (int) data_get($order, 'id');

        if ($orderId <= 0 || !$this->isUsable()) {
            return null;
        }

        $formatted = DB::table(self::TABLE)->where('order_id', $orderId)->value('formatted');

        return is_string($formatted) && $formatted !== '' ? $formatted : null;
    }

    /**
     * The number of this order's invoice, allocating it if the order has none yet. Idempotent: an order that already has a number keeps
     * it, whatever the format says now.
     *
     * Returns null, writing nothing, when the series is off, no format is configured, the table has not been migrated, or the order
     * carries no company with a series key -- which is every order of today's platform.
     */
    public function allocate(mixed $order): ?string
    {
        $orderId = (int) data_get($order, 'id');
        $series = $this->seriesKeyOf($order);
        $format = $this->format();

        if ($orderId <= 0 || $series === null || $format === null || !$this->isUsable()) {
            return null;
        }

        $existing = $this->of($order);

        if ($existing !== null) {
            return $existing;
        }

        return $this->retryingTheDeadlockThatTheFirstNumberOfASeriesIs(fn (): ?string => DB::transaction(function () use ($orderId, $series, $format, $order): ?string {
            // Asked again inside the transaction: two requests for one order's invoice can arrive together, and the second must find the
            // first one's row rather than take a second number. The unique key on order_id is the floor under this, not the check.
            $taken = DB::table(self::TABLE)->where('order_id', $orderId)->lockForUpdate()->value('formatted');

            if (is_string($taken) && $taken !== '') {
                return $taken;
            }

            // The last number OF THIS SERIES, locked, so a concurrent allocation in the same series waits instead of reading the same
            // highest number. Another company's series is not locked by it: a Kuwaiti invoice does not wait for a Saudi one.
            $highest = (int) DB::table(self::TABLE)->where('series_key', $series)->lockForUpdate()->max('number');
            $number = $highest + 1;
            $formatted = $this->render(format: $format, series: $series, number: $number, order: $order);

            if ($formatted === null) {
                return null;
            }

            DB::table(self::TABLE)->insert([
                'series_key' => $series,
                'number' => $number,
                'order_id' => $orderId,
                'legal_entity_id' => $this->entityIdOf($order),
                'formatted' => $formatted,
                'allocated_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $formatted;
        }));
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

    /** Whether a series may be read or written at all: the switch is on and the table is there. */
    private function isUsable(): bool
    {
        return (bool) config('gcc.invoice.series.enabled', false) && Schema::hasTable(self::TABLE);
    }

    /** The configured format, or null when the owner has not chosen one -- in which case nothing is numbered. */
    private function format(): ?string
    {
        $format = config('gcc.invoice.series.format');

        if (!is_string($format)) {
            return null;
        }

        $format = trim($format);

        return $format === '' || !str_contains($format, '{number') ? null : $format;
    }

    /**
     * The series key frozen on the order, from the company's record it carries. Read from the ORDER's own copy and never from the registry
     * as it is today: an invoice reissued after the company changed its series must print the number it was given.
     */
    private function seriesKeyOf(mixed $order): ?string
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

    /** The text the invoice prints, or null when the format produced nothing usable -- an invoice gets no half-rendered identifier. */
    private function render(string $format, string $series, int $number, mixed $order): ?string
    {
        $placedAt = data_get($order, 'created_at');
        $year = $placedAt === null ? date('Y') : date('Y', strtotime((string) $placedAt) ?: time());
        $country = data_get($order, 'storefront_country');

        $text = preg_replace_callback(
            '/\{number:(\d{1,2})\}/',
            static fn (array $match): string => str_pad((string) $number, (int) $match[1], '0', STR_PAD_LEFT),
            $format,
        ) ?? $format;

        $text = str_replace(
            ['{series}', '{number}', '{year}', '{country}'],
            [$series, (string) $number, $year, is_string($country) ? StorefrontCountry::of($country) : ''],
            $text,
        );

        $text = trim($text);

        return $text === '' || mb_strlen($text) > self::MAXIMUM_PRINTED_LENGTH ? null : $text;
    }
}
