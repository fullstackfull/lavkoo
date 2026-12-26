<?php

namespace App\Services\DiscountShares;

use App\Models\Coupon;
use App\Models\DiscountAgreement;

/** One discount of the platform's that asks a shop to pay, as that shop finds it: the terms, the goods of the shop it is on, and what the shop said. */
final readonly class PlatformOffer
{
    public const WAITING = 'waiting';

    public const AGREED = 'agreed';

    public const AGREED_BEFOREHAND = 'agreed_beforehand';

    public const REFUSED = 'refused';

    /** @param list<array{id: int, name: string}> $products the goods of the shop in a set; none for a coupon, which is on all it is asked for */
    public function __construct(
        public DiscountTerms $terms,
        public string $state,
        public ?DiscountAgreement $decision,
        public array $products = [],
        public ?Coupon $coupon = null,
    ) {
    }

    /** What names the offer: another set of terms is another offer. */
    public function key(): string
    {
        return $this->terms->hash();
    }

    public function theShopPaysNow(): bool
    {
        return in_array($this->state, [self::AGREED, self::AGREED_BEFOREHAND], true);
    }
}
