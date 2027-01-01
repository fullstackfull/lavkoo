<?php

namespace App\Services\Payments\Panel\Data;

/** One product as it would be paid for, priced by the server. Delivery and tax are not in it. */
final readonly class PreviewedBasket
{
    /** @param string|null $couponSaid why the coupon takes nothing off, in words, null where it does or where none was typed */
    public function __construct(
        public int $productId,
        public string $name,
        public int $quantity,
        public string $price,
        public string $amount,
        public ?string $coupon = null,
        public ?string $couponTakes = null,
        public ?string $couponSaid = null,
    ) {
    }
}
