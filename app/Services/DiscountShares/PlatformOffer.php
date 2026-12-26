<?php

namespace App\Services\DiscountShares;

use App\Models\Coupon;
use App\Models\DiscountAgreement;
use App\Services\Storefront\CouponCountry;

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

    /**
     * The amounts of a coupon in the money of the store it is given in, for a reader that cannot tell which that is. A percentage and a free delivery have no
     * amount of their own.
     *
     * @return array{discount: string|null, maximum_discount: string|null, minimum_purchase: string}|null null for a set, which is a percentage of its goods
     */
    public function amounts(): ?array
    {
        if ($this->coupon === null) {
            return null;
        }

        $written = CouponCountry::amountsOfEach([$this->coupon])[$this->coupon->id];
        $isAnAmount = $this->terms->percentOff === null && $this->coupon->coupon_type !== 'free_delivery';

        return [
            'discount' => $isAnAmount ? $written['discount'] : null,
            'maximum_discount' => $this->terms->percentOff === null ? null : $written['maximumDiscount'],
            'minimum_purchase' => $written['minimumPurchase'],
        ];
    }

    public function theShopPaysNow(): bool
    {
        return in_array($this->state, [self::AGREED, self::AGREED_BEFOREHAND], true);
    }
}
