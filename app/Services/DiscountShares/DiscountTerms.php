<?php

namespace App\Services\DiscountShares;

use App\Models\Coupon;

/**
 * The terms of a discount: who is asked to pay for it, in what parts, and everything that decides how much it can come to.
 *
 * A shop agrees to these terms and to no others, so they are known by the hash of all of them: a discount that is changed in any way that can cost the shop
 * more, or in who pays for it, is another offer and is asked again.
 */
final readonly class DiscountTerms
{
    public const COUPON = 'coupon';

    public const SET = 'set';

    /** What a customer is given for having been referred. Nobody is asked to pay for it: it is always the platform's, and so it has no terms. */
    public const REFERRAL = 'referral';

    /** The discounts somebody may be asked to pay for. */
    public const OFFERS = [self::COUPON, self::SET];

    /** What a shop agrees to beforehand for every offer of the platform's within its bounds. */
    public const STANDING = 'standing';

    public const PLATFORM = 'platform';

    public const SHOP = 'shop';

    public const SHARED = 'shared';

    public const WHO_CAN_PAY = [self::PLATFORM, self::SHOP, self::SHARED];

    /** `coupons.coupon_bearer` and `orders.coupon_discount_bearer` have always spelled the two parties this way. */
    public const BEARER_OF = [self::PLATFORM => 'inhouse', self::SHOP => 'seller', self::SHARED => 'shared'];

    /** @param array<string, mixed> $details what the discount is, for the shop to read and for the hash */
    private function __construct(
        public string $source,
        public ?string $reference,
        public string $whoPays,
        public float $shopPercent,
        public bool $madeByTheShop,
        public ?float $percentOff,
        public array $details,
        public ?string $title = null,
    ) {
    }

    public static function ofCoupon(Coupon $coupon): self
    {
        $whoPays = array_search($coupon->coupon_bearer, self::BEARER_OF, true) ?: self::PLATFORM;
        $madeByTheShop = $coupon->added_by === 'seller';
        if ($madeByTheShop) {
            $whoPays = self::SHOP;
        }
        $isAPercentage = $coupon->discount_type === 'percentage' && $coupon->coupon_type !== 'free_delivery';

        return new self(
            source: self::COUPON,
            reference: (string) $coupon->code,
            whoPays: $whoPays,
            shopPercent: self::percentOf(whoPays: $whoPays, shared: (float) ($coupon->getAttributes()['shop_share_percent'] ?? 0)),
            madeByTheShop: $madeByTheShop,
            percentOff: $isAPercentage ? (float) $coupon->discount : null,
            details: [
                'coupon_id' => (int) $coupon->id,
                'code' => (string) $coupon->code,
                'coupon_type' => (string) $coupon->coupon_type,
                'discount_type' => (string) $coupon->discount_type,
                'discount' => (float) $coupon->discount,
                'max_discount' => (float) $coupon->max_discount,
                'min_purchase' => (float) $coupon->min_purchase,
                'uses_per_customer' => (int) $coupon->limit,
                'uses_in_total' => self::numberOrNull($coupon->getAttributes()['total_uses_limit'] ?? null),
                'budget' => self::numberOrNull($coupon->getAttributes()['budget'] ?? null),
                'eligible_items' => $coupon->getAttributes()['eligible_items'] ?? null,
                'market' => $coupon->getAttributes()['storefront_country'] ?? null,
                'starts' => $coupon->start_date?->toDateString(),
                'ends' => $coupon->expire_date?->toDateString(),
            ],
            title: $coupon->title,
        );
    }

    /**
     * @param array<string, mixed> $settings the settings of a `bundle` section
     * @return self|null null for a set that takes its discount off the platform's own products only
     */
    public static function ofSet(array $settings, ?string $starts = null, ?string $ends = null): ?self
    {
        $whoPays = $settings['who_pays'] ?? null;
        if (!in_array($whoPays, self::WHO_CAN_PAY, true)) {
            return null;
        }

        $products = array_values(array_unique(array_map(intval(...), array_filter(
            is_array($settings['product_ids'] ?? null) ? $settings['product_ids'] : explode(',', (string) ($settings['product_ids'] ?? '')),
        ))));
        sort($products);
        $percentOff = (float) ($settings['discount'] ?? 0);

        return new self(
            source: self::SET,
            reference: null,
            whoPays: $whoPays,
            shopPercent: self::percentOf(whoPays: $whoPays, shared: (float) ($settings['shop_share'] ?? 0)),
            madeByTheShop: false,
            percentOff: $percentOff,
            details: ['product_ids' => $products, 'discount' => $percentOff, 'starts' => $starts, 'ends' => $ends],
            title: ($settings['title'] ?? '') === '' ? null : (string) $settings['title'],
        );
    }

    /** @param array{source: string, reference: string|null, who_pays: string, shop_percent: float|int, percent_off: float|int|null, details: array<string, mixed>, title: string|null} $kept */
    public static function readBack(array $kept): self
    {
        return new self(
            source: $kept['source'],
            reference: $kept['reference'],
            whoPays: $kept['who_pays'],
            shopPercent: (float) $kept['shop_percent'],
            madeByTheShop: false,
            percentOff: $kept['percent_off'] === null ? null : (float) $kept['percent_off'],
            details: $kept['details'],
            title: $kept['title'],
        );
    }

    /** @return array<string, mixed> what {@see readBack} reads: the terms as they are kept with a payment and with a decision */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'reference' => $this->reference,
            'who_pays' => $this->whoPays,
            'shop_percent' => $this->shopPercent,
            'percent_off' => $this->percentOff,
            'details' => $this->details,
            'title' => $this->title,
        ];
    }

    public function hash(): string
    {
        $details = $this->details;
        ksort($details);

        return hash('sha256', (string) json_encode([
            $this->source, $this->whoPays, number_format($this->shopPercent, 2, '.', ''),
            array_map(static fn (mixed $value): mixed => is_int($value) || is_float($value) ? number_format($value, 6, '.', '') : $value, $details),
        ]));
    }

    public function asksTheShopToPay(): bool
    {
        return $this->shopPercent > 0;
    }

    /** What the shop pays when goods of a hundred are sold, for an offer that is a percentage. */
    public function theShopsPartOfAHundred(): ?float
    {
        return $this->percentOff === null ? null : round($this->percentOff * $this->shopPercent / 100, 2);
    }

    private static function percentOf(string $whoPays, float $shared): float
    {
        return match ($whoPays) {
            self::PLATFORM => 0.0,
            self::SHOP => 100.0,
            self::SHARED => max(0.0, min(100.0, round($shared, 2))),
        };
    }

    private static function numberOrNull(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
