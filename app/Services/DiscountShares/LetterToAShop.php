<?php

namespace App\Services\DiscountShares;

use App\Models\Coupon;
use App\Services\Storefront\CouponCountry;

/** What an offer of the platform's costs, as a letter to the shop says it: one sale, a hundred, or the fee of a delivery, and who pays which part of it. */
final class LetterToAShop
{
    public const PIECE = 'a_piece';

    public const AMOUNT = 'an_amount';

    public const DELIVERY = 'a_delivery';

    /**
     * A percentage is counted on a piece sold for a hundred, a fixed amount and the fee of a delivery on themselves. `weight` is the part of the whole, in
     * percent; `written` is what the reader sees.
     *
     * @return array{of: string, parts: list<array{who: string, weight: float, written: string}>, most: string|null} `most` is the largest amount one order can cost the shop
     */
    public static function costsOf(DiscountTerms $terms, ?Coupon $coupon): array
    {
        $share = $terms->shopPercent;
        $percent = static fn (float $figure): string => ($figure + 0) . '%';

        if (($terms->details['coupon_type'] ?? null) === 'free_delivery') {
            return ['of' => self::DELIVERY, 'parts' => self::parts(shop: $share, platform: 100 - $share, write: $percent), 'most' => null];
        }

        if ($terms->percentOff !== null) {
            $shop = (float) $terms->theShopsPartOfAHundred();
            $limit = (float) ($terms->details['max_discount'] ?? 0);

            return [
                'of' => self::PIECE,
                'parts' => self::parts(shop: $shop, platform: round($terms->percentOff - $shop, 2), write: static fn (float $figure): string => (string) ($figure + 0), customer: round(100 - $terms->percentOff, 2)),
                'most' => $coupon !== null && $limit > 0 ? self::money(amount: $limit * $share / 100, coupon: $coupon) : null,
            ];
        }

        $discount = (float) $terms->details['discount'];

        return [
            'of' => self::AMOUNT,
            'parts' => self::parts(shop: $share, platform: 100 - $share, write: static fn (float $weight): string => self::money(amount: $discount * $weight / 100, coupon: $coupon)),
            'most' => null,
        ];
    }

    /** @return list<array{who: string, weight: float, written: string}> without the parts nobody pays */
    private static function parts(float $shop, float $platform, callable $write, float $customer = 0): array
    {
        return collect(['the_customer' => $customer, 'the_platform' => $platform, 'your_shop' => $shop])
            ->filter(static fn (float $weight): bool => $weight > 0)
            ->map(static fn (float $weight, string $who): array => ['who' => $who, 'weight' => $weight, 'written' => $write($weight)])
            ->values()->all();
    }

    private static function money(float $amount, ?Coupon $coupon): string
    {
        return CouponCountry::inMoneyOf(
            coupon: $coupon,
            callback: static fn (): string => (string) setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode()),
        );
    }
}
