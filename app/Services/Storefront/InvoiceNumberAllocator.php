<?php

namespace App\Services\Storefront;

use App\Models\LegalEntity;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The invoice number of an order, inside the series of the company that sold it (GCC-13, D1-03; the owner's decision 1 of 2026-12-24).
 *
 * The platform prints the order's id on its invoice, and six markets share that one sequence. A tax authority reads a company's invoices as the company's own:
 * one after another, and not interleaved with five other markets'. So each company has a series of its own, an order of it takes one number from it, once, and
 * the order's id stays beside it as what a customer, a courier and the support screens quote.
 *
 * **When.** At the sale: once the order is paid or delivered, whichever comes first ({@see isDue()}). Whoever opens the invoice after that finds its number or
 * gives it, and a scheduled run gives it to the sale whose paper nobody opens. An order that is neither is no sale yet, or never became one: its paper carries
 * the order's id alone, and looking at it takes nothing out of a company's series.
 *
 * **From which day.** A company numbers the orders placed from the day it names (`legal_entities.invoices_numbered_from`), and one that names none numbers
 * nothing. An order placed before that day keeps the invoice its customer holds.
 *
 * **In which shape.** The company's own (`legal_entities.invoice_number_format`) where its country asks for one, and the platform's
 * (`gcc.invoice.series.format`) where it has none. A paper keeps the number it was given: a shape changed later changes none that was handed out. The tokens of
 * a shape are listed in {@see CompanyNumberSeries}; `{year}` is the year the order was placed in, and `{country}` the country it was sold in.
 *
 * **Saudi Arabia is unchanged.** `gcc.invoice.series.enabled` ships false, so nothing is written and nothing is read, and every invoice prints what it printed.
 *
 * What a country's tax law asks of an invoice beyond a number of its own series and the day it was issued is a tax adviser's to say, for each country.
 */
final class InvoiceNumberAllocator
{
    private const TABLE = 'legal_entity_invoice_numbers';

    private const ORDERS_READ_AT_A_TIME = 500;

    public function __construct(private readonly CompanyNumberSeries $series)
    {
    }

    /** The number this order's invoice prints, or null when the invoice prints the order id as it always has. Reads; never writes. */
    public function of(mixed $order): ?string
    {
        $formatted = $this->rowOf($order)?->formatted;

        return is_string($formatted) && $formatted !== '' ? $formatted : null;
    }

    /** When the invoice of this order was issued, which is when it was given its number, or null while it has none. */
    public function issuedAt(mixed $order): ?Carbon
    {
        $allocatedAt = $this->rowOf($order)?->allocated_at;

        return $allocatedAt === null ? null : Carbon::parse($allocatedAt);
    }

    /**
     * The number of this order's invoice, given to it now when it is due one and has none. An order that has a number keeps it, whatever became of the order,
     * of the company's day or of its shape since.
     *
     * Null, with nothing written, while the series is off or its table is not there, before the order is a sale, for an order placed before its company
     * numbered its invoices, and for one that records no company with a series -- which is every order of today's platform.
     */
    public function allocate(mixed $order): ?string
    {
        $orderId = (int) data_get($order, 'id');
        $series = $this->series->keyOf($order);

        if ($orderId <= 0 || $series === null || !$this->isUsable()) {
            return null;
        }

        $given = $this->of($order);

        if ($given !== null || !self::isDue($order)) {
            return $given;
        }

        $format = $this->formatFor($order);

        return $format === null ? null : $this->series->take(
            table: self::TABLE,
            paper: ['order_id' => $orderId],
            series: $series,
            format: $format,
            order: $order,
            dated: data_get($order, 'created_at'),
        );
    }

    /** Whether the order is a sale, which is when its invoice is issued: its money was received or its goods were handed over, whichever came first. */
    public static function isDue(mixed $order): bool
    {
        return data_get($order, 'payment_status') === 'paid' || data_get($order, 'order_status') === 'delivered';
    }

    /**
     * Gives its number to every invoice that is due one and has none, the oldest order first, and names the orders it numbered.
     *
     * A number that cannot be given now is reported and leaves the others theirs: the next run asks again.
     *
     * @return list<int>
     */
    public function allocateWhatIsDue(): array
    {
        if (!$this->isUsable()) {
            return [];
        }

        $numbered = [];

        foreach ($this->dueWithoutANumber()->lazyById(self::ORDERS_READ_AT_A_TIME, 'orders.id', 'id') as $order) {
            try {
                if ($this->allocate($order) !== null) {
                    $numbered[] = (int) $order->id;
                }
            } catch (Throwable $failure) {
                report($failure);
            }
        }

        return $numbered;
    }

    /** What the first number of this company reads, for the operator who is about to start its series, or null when it can draw none. */
    public function firstNumberOf(LegalEntity $company): ?string
    {
        $format = $this->formatOf($company);
        $series = trim((string) $company->invoice_series_key);

        return $format === null || $series === ''
            ? null
            : $this->series->draw(format: $format, series: $series, number: 1, soldIn: $company->country, dated: $company->invoices_numbered_from);
    }

    /** The shape of the number this order takes, or null when it takes none: its company names no day, or the order was placed before it. */
    private function formatFor(mixed $order): ?string
    {
        $company = LegalEntity::query()->find(data_get($order, 'legal_entity_id'));
        $placedAt = data_get($order, 'created_at');

        return $company?->invoices_numbered_from === null || $placedAt === null || Carbon::parse($placedAt)->lt($company->invoices_numbered_from)
            ? null
            : $this->formatOf($company);
    }

    /** The company's own shape, or the platform's when it has none. One that was typed and cannot be used is not replaced by the platform's: nothing is numbered. */
    private function formatOf(LegalEntity $company): ?string
    {
        $own = trim((string) $company->invoice_number_format);

        return $own === '' ? $this->series->formatOf('gcc.invoice.series.format') : $this->series->usable($own);
    }

    /** {@see isDue()} asked of the table, for the orders their companies number. */
    private function dueWithoutANumber(): Builder
    {
        return DB::table('orders')
            ->join('legal_entities', 'legal_entities.id', '=', 'orders.legal_entity_id')
            ->whereColumn('orders.created_at', '>=', 'legal_entities.invoices_numbered_from')
            ->where(static fn (Builder $sale): Builder => $sale->where('orders.payment_status', 'paid')->orWhere('orders.order_status', 'delivered'))
            ->whereNotExists(static fn (Builder $numbered): Builder => $numbered->from(self::TABLE)->whereColumn(self::TABLE . '.order_id', 'orders.id'))
            ->select([
                'orders.id', 'orders.legal_entity_id', 'orders.entity_snapshot', 'orders.storefront_country', 'orders.created_at',
                'orders.payment_status', 'orders.order_status',
            ]);
    }

    private function rowOf(mixed $order): ?object
    {
        $orderId = (int) data_get($order, 'id');

        return $orderId <= 0 || !$this->isUsable() ? null : DB::table(self::TABLE)->where('order_id', $orderId)->first(['formatted', 'allocated_at']);
    }

    /** Whether a series may be read or written at all: the switch is on and the table is there. */
    private function isUsable(): bool
    {
        return (bool) config('gcc.invoice.series.enabled', false) && Schema::hasTable(self::TABLE);
    }
}
