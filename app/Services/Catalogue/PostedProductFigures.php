<?php

namespace App\Services\Catalogue;

use App\Services\Storefront\StorefrontCurrency;

/**
 * The figures a product form posts under field names it invents, and what may be asked of them.
 *
 * A product form posts a top-level `current_stock` and `unit_price`, which a rule set can name, and then one `qty_<combination>` and one
 * `price_<combination>` per variant, whose names the form builds from the option values it was given -- `qty_Red-S`, `price_XL`. No rule
 * set written in advance can name those, which is why these rules are built by reading the field names the request carries, the way
 * `StoredFileNames::forColorImages()` reads the posted colour-image fields for the same reason.
 *
 * `ShelfQuantity::unitsOnTheShelf()` cannot answer for them either. That judge answers for ONE figure arriving under a name the code
 * knows, and it is still what the four stock doors ask.
 *
 * Measured on the two panel writers, `ProductService::getVariations()` reached through `getAddProductData` and `getUpdateProductData`,
 * with one attribute and one option posted:
 *
 *     posted price_S   stored variant price
 *     'banana'         TypeError: abs(): Argument #1 ($num) must be of type int|float, string given -- 500
 *     ''               the same TypeError
 *     '5abc'           the same TypeError
 *     '-5'             5          the opposite sign, converted and stored as the variant's price
 *     '-0.5'           0.5        likewise
 *     '4.7'            4.7
 *     '12.50'          12.5
 *     '1e3'            1000
 *     '0'              0
 *
 * `abs()` is the whole of it, at seven sites: `ProductService::getVariations()`, the add and edit paths of seller API v2 and v3, and the
 * two panel stock screens, which rebuild the same variation array in a loop of their own. A TypeError is an `Error` and not an
 * `Exception`, so no `catch (Exception)` on any of those paths sees it: the operator gets HTTP 500 and the seller app an unhandled error.
 *
 * `numeric|min:0`, and no more than that. The floor is the one the form itself declares: `_sku-combinations.blade.php` writes the variant
 * price as `<input type="number" min="0" step="0.01">` and the variant quantity as `min="1" max="100000" step="1"`. So zero is a price
 * the screen offers -- a free variant -- where `unit_price` is `gt:0` as of `d9404bfc`, and refusing it here would newly refuse what the
 * screen allows. A fraction is money's own shape and stays, and for the quantity it stays too, because both apps' quantity boxes are
 * built with `isAmount: true`, whose formatter is `FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))`, so a seller can type `4.7` on a
 * shipped screen today and the server stores 4. Refusing that is a change to what a seller may type, not a defect in how a figure is
 * read.
 *
 * The one place the two questions differ is an empty box. The top-level total is `nullable`, because a digital product's form posts no
 * shelf and every writer reads `(int) ''` as 0; a variant's own figure is `required`, because it is read straight into `abs()`, and
 * `abs('')` is the same TypeError as `abs('banana')`. `634457c7`'s rule set was `nullable` for both and left that 500 standing.
 */
final class PostedProductFigures
{
    /**
     * The top-level total may be left empty: a digital product's form posts no shelf, and every writer of the column reads an empty
     * figure as `(int) '' === 0` without arithmetic, so nothing crashes on it.
     */
    private const A_TOTAL_THAT_NEED_NOT_BE_THERE = 'nullable|numeric|min:0';

    /**
     * A variant's own figure may NOT be left empty. It is read straight into `abs()` and into `+=`, and `abs('')` is the same
     * `must be of type int|float, string given` TypeError as `abs('banana')`, so `nullable` here would leave the 500 standing for an
     * empty box. The form says the same: `_sku-combinations.blade.php` marks both the price and the quantity `required`. And a rule is
     * built here only for a field the request actually carried, so this cannot refuse a form that posts no variants at all.
     */
    private const A_FIGURE_EVERY_VARIANT_MUST_CARRY = 'required|numeric|min:0';

    /** The prefixes a product form invents a field name from, one per variant. */
    private const INVENTED_FIELD_NAMES = ['qty_', 'price_'];

    /**
     * What every figure this request posted may be, keyed by the name it was posted under.
     *
     * @param list<string> $fields the field names the request carries
     * @return array<string, string>
     */
    public static function rules(array $fields): array
    {
        return ['current_stock' => self::A_TOTAL_THAT_NEED_NOT_BE_THERE] + self::variantRules(fields: $fields);
    }

    /**
     * The same question about a variant's own figures, without the top-level total.
     *
     * The two panel STOCK screens post `qty_<combination>` and `price_<combination>` as the forms do, but they judge the total
     * themselves, with `ShelfQuantity::unitsOnTheShelf()` and a toast of their own, so a rule set that also named `current_stock`
     * would answer for it twice and in the wrong voice.
     *
     * @param list<string> $fields the field names the request carries
     * @return array<string, string>
     */
    public static function variantRules(array $fields): array
    {
        $rules = [];
        foreach ($fields as $field) {
            if (!is_string($field)) {
                continue;
            }
            foreach (self::INVENTED_FIELD_NAMES as $prefix) {
                if (str_starts_with($field, $prefix)) {
                    $rules[$field] = self::A_FIGURE_EVERY_VARIANT_MUST_CARRY;
                }
            }
        }

        return $rules;
    }

    /**
     * The prices of the variants a form posted, under the names it invented for them.
     *
     * @param array<string, mixed> $posted every field of the request
     * @return array<string, mixed>
     */
    public static function variantPrices(array $posted): array
    {
        return array_filter($posted, static fn (int|string $field): bool => str_starts_with((string) $field, 'price_'), ARRAY_FILTER_USE_KEY);
    }

    /** One posted amount of money as a number that is not below zero, or null when what was posted is not one. */
    public static function amount(mixed $value): ?float
    {
        $amount = filter_var($value, FILTER_VALIDATE_FLOAT);

        return $amount === false || $amount < 0 ? null : $amount;
    }

    /**
     * What a typed amount of money is stored as, once its form's own converter has answered (b:52).
     *
     * A product of a market with its own currency stores what was typed, and the converters already answer that there: no rate stands between
     * a dinar and a dinar. What they do not ask is the scale. So the figure is taken to the decimals that market's currency is written with,
     * three for a dinar and two for a dirham, and no price is stored that the storefront cannot print. Where no market's own money is in
     * force the converter's answer is stored as it always was.
     */
    public static function asStored(float|int $converted): float|int
    {
        $currency = app(StorefrontCurrency::class);
        $currencyCode = $currency->currencyCodeInForce();

        return $currencyCode === null ? $converted : round($converted, $currency->decimalsOf($currencyCode));
    }
}
