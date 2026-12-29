<?php

namespace Tests\Support\Concurrency;

use App\Services\Refund\CreditNotes;
use App\Services\Storefront\CompanyNumberSeries;
use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Support\Str;

/**
 * What a worker process does in the invoice-series race: one allocation through the real {@see InvoiceNumberAllocator}, asked for directly or by the line one of
 * the papers prints the number on.
 *
 * The order is built here rather than read from `orders`, because the allocator takes anything a number can be read off -- it asks for an
 * id, the company frozen on the order, whether it is paid and the date it was placed -- and the race is about the SERIES table, which is real.
 * The companies are the test's own rows of the registry.
 */
final class InvoiceNumberOperations
{
    /**
     * @param array{order: int, series: string, format: string, entity: int, placed_at?: string} $args
     * @return array{order: int, formatted: ?string}
     */
    public static function allocate(array $args): array
    {
        self::switchTheSeriesOn(format: (string) $args['format']);

        return ['order' => (int) $args['order'], 'formatted' => app(InvoiceNumberAllocator::class)->allocate(self::orderOf($args))];
    }

    /**
     * What one paper of the order prints as its number, off the part it prints it with: the number under the name of an invoice, or the line of a till's receipt.
     *
     * @param array{order: int, series: string, format: string, paper: string, entity: int, placed_at?: string} $args `paper` is the view of that part
     * @return array{order: int, formatted: string}
     */
    public static function printOnAPaper(array $args): array
    {
        self::switchTheSeriesOn(format: (string) $args['format']);
        session(['local' => 'en']);

        $paper = Str::of(view((string) $args['paper'], ['order' => self::orderOf($args)])->render());

        return ['order' => (int) $args['order'], 'formatted' => $paper->match('/(?:deed-number"[^>]*|<bdi)>([^<]*)/')->trim()->toString()];
    }

    /**
     * One credit note taken the way {@see CreditNotes} takes it, for one refund of an order that has an invoice.
     *
     * @param array{order: int, refund: int, series: string, format: string, entity: int} $args
     * @return array{order: int, formatted: ?string}
     */
    public static function creditNote(array $args): array
    {
        $order = self::orderOf($args);

        return ['order' => (int) $args['order'], 'formatted' => app(CompanyNumberSeries::class)->take(
            table: CreditNotes::TABLE,
            paper: ['source_type' => 'refund', 'source_id' => (int) $args['refund']],
            series: (string) $args['series'],
            format: (string) $args['format'],
            order: $order,
            dated: $order->created_at,
            andWrite: ['order_id' => $order->id, 'invoice_number' => 'INV-' . $order->id, 'amount' => '1.234', 'currency' => 'KWD'],
        )];
    }

    /** Configuration is per PROCESS: the test's own config() call does not reach a worker, and the series ships off. */
    private static function switchTheSeriesOn(string $format): void
    {
        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => $format]);
    }

    /** @param array{order: int, series: string, entity: int, placed_at?: string} $args */
    private static function orderOf(array $args): object
    {
        return (object) [
            'id' => (int) $args['order'],
            'legal_entity_id' => (int) $args['entity'],
            'entity_snapshot' => json_encode(['legal_name' => 'A shop', 'invoice_series_key' => (string) $args['series']]),
            'storefront_country' => 'SA',
            'payment_status' => 'paid',
            'created_at' => (string) ($args['placed_at'] ?? '2026-01-02 03:04:05'),
        ];
    }
}
