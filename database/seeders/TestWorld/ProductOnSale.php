<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

/** A product while the sales of its market are being made: what is left of it on the shelf goes down with every line and is written at the end. */
final class ProductOnSale
{
    /** @param array<string, mixed> $row the row of `products`, without its stock
     *  @param list<array{type: string, label: string, price: int, sku: string, stock: int}> $choices empty for a product that comes in one shape */
    public function __construct(
        public readonly array $row,
        public readonly int $price,
        public readonly int $discount,
        public array $choices,
        public int $stock,
        public readonly int $seller,
        public readonly bool $isOnSale,
        public readonly string $choiceTitle,
        public readonly string $copyForAnOrder,
    ) {
    }

    public function id(): int
    {
        return $this->row['id'];
    }
}
