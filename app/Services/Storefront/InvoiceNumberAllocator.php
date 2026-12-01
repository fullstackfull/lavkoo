<?php

namespace App\Services\Storefront;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
 * market the order was sold in where the order carries one.
 */
final class InvoiceNumberAllocator
{
    private const TABLE = 'legal_entity_invoice_numbers';

    private const MAXIMUM_PRINTED_LENGTH = 64;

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

        // `attempts: 5`, because the FIRST invoice of a series is a deadlock on any InnoDB engine: the locking read of the highest number
        // finds no row, so it holds the GAP of the unique key on (series_key, number) rather than a record, and two allocations inserting
        // into each other's gap are a deadlock rather than a wait. A deadlock here is transient and the work is idempotent -- the retry
        // re-reads the order's own row first and then the highest number of the series, both of which the winner has by then committed --
        // so the loser takes the next number instead of failing an invoice. Measured by InvoiceNumberConcurrencyTest on a real engine.
        return DB::transaction(function () use ($orderId, $series, $format, $order): ?string {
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
        }, attempts: 5);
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
            [$series, (string) $number, $year, is_string($country) ? strtoupper($country) : ''],
            $text,
        );

        $text = trim($text);

        return $text === '' || mb_strlen($text) > self::MAXIMUM_PRINTED_LENGTH ? null : $text;
    }
}
