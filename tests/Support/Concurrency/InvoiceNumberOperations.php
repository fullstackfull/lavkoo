<?php

namespace Tests\Support\Concurrency;

use App\Services\Storefront\InvoiceNumberAllocator;

/**
 * What a worker process does in the invoice-series race: one allocation through the real {@see InvoiceNumberAllocator}.
 *
 * The order is built here rather than read from `orders`, because the allocator takes anything a number can be read off -- it asks for an
 * id, the company record frozen on the order and the date it was placed -- and the race is about the SERIES table, which is real.
 */
final class InvoiceNumberOperations
{
    /**
     * @param array{order: int, series: string, format: string, entity?: int|null, placed_at?: string} $args
     * @return array{order: int, formatted: ?string}
     */
    public static function allocate(array $args): array
    {
        // Configuration is per PROCESS: the test's own config() call does not reach a worker, and the series ships off.
        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => (string) $args['format']]);

        $order = (object) [
            'id' => (int) $args['order'],
            'legal_entity_id' => $args['entity'] ?? 7,
            'entity_snapshot' => json_encode(['legal_name' => 'A shop', 'invoice_series_key' => (string) $args['series']]),
            'storefront_country' => 'SA',
            'created_at' => (string) ($args['placed_at'] ?? '2026-01-02 03:04:05'),
        ];

        return ['order' => (int) $args['order'], 'formatted' => app(InvoiceNumberAllocator::class)->allocate($order)];
    }
}
