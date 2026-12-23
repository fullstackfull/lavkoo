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
 * country the order was sold in where the order carries a market. The country and not the shop, because the series is the company's and a
 * company has one in its country: two shops there number their invoices in one sequence, and the sequence reads the same whichever sold.
 */
final class InvoiceNumberAllocator
{
    private const TABLE = 'legal_entity_invoice_numbers';

    public function __construct(private readonly CompanyNumberSeries $series)
    {
    }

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
        $series = $this->series->keyOf($order);
        $format = $this->series->formatOf('gcc.invoice.series.format');

        if ($orderId <= 0 || $series === null || $format === null || !$this->isUsable()) {
            return null;
        }

        $existing = $this->of($order);

        if ($existing !== null) {
            return $existing;
        }

        return $this->series->take(
            table: self::TABLE,
            paper: ['order_id' => $orderId],
            series: $series,
            format: $format,
            order: $order,
            dated: data_get($order, 'created_at'),
        );
    }

    /** Whether a series may be read or written at all: the switch is on and the table is there. */
    private function isUsable(): bool
    {
        return (bool) config('gcc.invoice.series.enabled', false) && Schema::hasTable(self::TABLE);
    }
}
