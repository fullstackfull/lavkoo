<?php

namespace App\Services\Orders;

use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\DiscountShares\DiscountTerms;
use Illuminate\Support\Facades\Schema;

/**
 * What a set took off one line of an order. It is part of the line's `discount`, and recorded beside it, because an edit works out the
 * product's own discount again and could not tell the rest of the figure from a discount that has ended.
 */
final class BundleDiscountOfALine
{
    public const COLUMN = 'bundle_discount';

    /** What the basket worked out for this line, and never more than is left of the line's price. A line that is no row of a basket has none. */
    public static function ofTheBasket(mixed $cartLine, float $leftOfThePrice): float
    {
        return $cartLine instanceof Cart ? min($cartLine->bundleDiscount, max(0.0, $leftOfThePrice)) : 0.0;
    }

    /**
     * The same figure, set by set, with the terms of each.
     *
     * @return list<array{discount: float, terms: DiscountTerms|null}>
     */
    public static function ofEachSet(mixed $cartLine, float $discount): array
    {
        if (!$cartLine instanceof Cart || $discount <= 0) {
            return [];
        }

        $kept = $discount / $cartLine->bundleDiscount;

        return array_map(static fn (array $set): array => ['discount' => $set['discount'] * $kept] + $set, $cartLine->savingsOfItsSets);
    }

    /** @return array<string, float> the column to write, or nothing in a shop that has not run its migration and places orders all the same */
    public static function toRecord(float $discount): array
    {
        return Schema::hasColumn('order_details', self::COLUMN) ? [self::COLUMN => $discount] : [];
    }

    /**
     * A line of an order being edited, with what the set took off the units it was sold with. Units an edit adds were never part of the set
     * and get nothing; units it takes away take their share with them.
     *
     * @param array<string, mixed> $editedLine a line whose `discount` and `discounted_price` are those of the product alone
     * @return array<string, mixed>
     */
    public static function keptThroughAnEdit(Order $order, array $editedLine): array
    {
        $sold = empty($editedLine['product_id']) ? null : $order->details->first(static fn (OrderDetail $detail): bool => (int) $detail->product_id === (int) $editedLine['product_id']
            && (string) $detail->variant === (string) $editedLine['variant']);
        $discount = (float) ($sold?->getAttributes()[self::COLUMN] ?? 0);
        $units = (int) $editedLine['qty'];
        if ($discount <= 0 || $units <= 0) {
            return $editedLine;
        }

        $kept = min(
            $discount * min(1, $units / $sold->qty),
            max(0.0, ($editedLine['price'] - $editedLine['discount']) * $units),
        );

        return [
            'discount' => $editedLine['discount'] + $kept / $units,
            'discounted_price' => $editedLine['discounted_price'] - $kept / $units,
            self::COLUMN => $kept,
        ] + $editedLine;
    }

    /**
     * The same line before {@see keptThroughAnEdit}, so that it can be asked again for another number of units.
     *
     * @param array<string, mixed> $editedLine
     * @return array<string, mixed>
     */
    public static function withoutIt(array $editedLine): array
    {
        $ofAUnit = (float) ($editedLine[self::COLUMN] ?? 0) / max(1, (int) $editedLine['qty']);

        return [
            'discount' => $editedLine['discount'] - $ofAUnit,
            'discounted_price' => $editedLine['discounted_price'] + $ofAUnit,
            self::COLUMN => 0.0,
        ] + $editedLine;
    }
}
