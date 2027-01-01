<?php

namespace App\Services\Odoo\StockAndOrders\Stock;

/** What one read of Odoo says of one product at one location. Units, whole ones; a part of a unit is not for sale. */
final readonly class ShelfFigure
{
    /**
     * @param int|null $free units nobody was promised, fit for sale; null where Odoo gave no evidence of the product at all
     * @param array<int, array{units: int, left: int}> $counted what it had taken off by then for each sale, by the number of the sale in Odoo
     * @param list<array{lot: string, units: int, expires_on: string|null, is_fit: bool}> $lots soonest first
     */
    public function __construct(
        public ?int $free,
        public int $reserved,
        public int $unfit,
        public int $total,
        public array $counted,
        public array $lots,
        public ?string $writtenAt,
    ) {
    }
}
