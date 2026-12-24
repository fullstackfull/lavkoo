<?php

namespace App\Services\Pos;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * What the seller app may post as a cart, asked before anything is priced.
 *
 * The app reads a 200 that names no order as a refusal, shows its sentence and keeps the cart. It reads every other status as a server it never
 * reached, so a cart that ended in a 500 was put away as a sale already made and sent again ten times, with nobody told why it is refused.
 */
final class SellerAppCart
{
    /** What the sale reads off a line of `modified_cart` beside its product. A line of the posted `cart` is asked for its product alone. */
    private const KEYS_OF_A_PRICED_LINE = ['quantity', 'variant', 'variation'];

    /**
     * Whether the posted `cart` can be walked: a list in which whatever looks like a line names a product. It may be empty, because what is sold
     * is in `modified_cart`, and what else a client puts among its keys is nobody's to read.
     */
    public static function isAListOfLines(mixed $cart): bool
    {
        return is_array($cart) && self::linesOf(cart: $cart)->every(self::namesAProduct(...));
    }

    /** Whether the posted `modified_cart` holds the lines that are to be sold: at least one, and each with everything the sale reads off it. */
    public static function holdsPricedLines(mixed $cart): bool
    {
        return self::isAListOfLines(cart: $cart)
            && self::linesOf(cart: $cart)->isNotEmpty()
            && self::linesOf(cart: $cart)->every(self::isAPricedLine(...));
    }

    /**
     * Whether a line of a digital product that is sold in variations names one of them.
     *
     * The price of such a line is its variation's, and a line that named none was sold at the product's own `unit_price`: a file priced 900 went
     * for 10 to a client that misspelt its key, or whose catalogue was older than the shelf. A physical line needs no such question, because the
     * stock of a product with variants is taken from the one the line names and a line that names none takes nothing.
     */
    public static function namesAVariationOnTheShelf(array $line, Product $product): bool
    {
        if ($product['product_type'] !== 'digital' || $product['digitalVariation']->isEmpty()) {
            return true;
        }

        $variantKey = $line['variant_key'] ?? null;

        return !empty($variantKey) && $product['digitalVariation']->contains('variant_key', '===', $variantKey);
    }

    private static function linesOf(array $cart): Collection
    {
        return collect($cart)->filter(static fn (mixed $line): bool => is_array($line));
    }

    private static function namesAProduct(array $line): bool
    {
        $productId = $line['id'] ?? null;

        return !is_bool($productId) && filter_var($productId, FILTER_VALIDATE_INT) !== false;
    }

    private static function isAPricedLine(array $line): bool
    {
        return array_diff(self::KEYS_OF_A_PRICED_LINE, array_keys($line)) === []
            && ($line['variant'] === null || is_string($line['variant']) || is_int($line['variant']));
    }
}
