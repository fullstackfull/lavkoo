<?php

namespace App\Services\Catalog;

use App\Services\Checkout\WholeCoins;
use Illuminate\Http\Request;

/**
 * The price a customer will read for the figures that stand in a product form and are not saved yet, written by the writers of the shop.
 *
 * The figures are in the money in force, which is that of the product's market ({@see \App\Http\Middleware\ScopeMoneyToMarket}).
 */
final class PriceAsItIsMet
{
    /** @return array{price: string, before: ?string, off: ?string, sign: string} for the figures a product form asks about while somebody is typing */
    public static function askedBy(Request $request): array
    {
        $figures = $request->validate([
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'discount_type' => ['required', 'in:percent,flat'],
        ]);

        return self::of(unitPrice: (float) ($figures['unit_price'] ?? 0), discount: (float) ($figures['discount'] ?? 0), discountType: $figures['discount_type']);
    }

    /** @return array{price: string, before: ?string, off: ?string, sign: string} */
    public static function of(float $unitPrice, float $discount, string $discountType): array
    {
        $currencyCode = getCurrencyCode();
        $taken = WholeCoins::of(amount: getProductDiscount(product: ['discount' => $discount, 'discount_type' => $discountType], price: $unitPrice));
        $isLowered = $taken > 0 && $taken <= $unitPrice;

        return [
            'price' => setCurrencySymbol(amount: $isLowered ? $unitPrice - $taken : $unitPrice, currencyCode: $currencyCode),
            'before' => $isLowered ? setCurrencySymbol(amount: $unitPrice, currencyCode: $currencyCode) : null,
            'off' => $isLowered ? '−' . ($discountType === 'percent' ? percentInFigures(figure: (float) $discount) : setCurrencySymbol(amount: $taken, currencyCode: $currencyCode)) : null,
            'sign' => getCurrencySymbol(currencyCode: $currencyCode),
        ];
    }
}
