<?php

namespace App\Services\Catalogue;

/**
 * How many units are on a shelf, when what was posted is a number of them.
 *
 * Four doors write `products.current_stock` from a figure a caller posted, and before this they gave four different answers. Measured
 * against one in-house product whose shelf stood at 10, on SQLite:
 *
 *     posted      v3 updateProductQuantity   v3 updateRestockQuantity   vendor panel        admin panel
 *     'banana'    200, wrote 'banana'        200, wrote 'banana'        wrote 'banana'      wrote 'banana'
 *     '-5'        200, wrote -5              403, shelf unchanged       refused             refused
 *     '4.7'       200, wrote 4.7             200, wrote 4.7             wrote 4.7           wrote 4.7
 *     ''          200, wrote ''              403, shelf unchanged       refused             refused
 *     '0'         200, wrote 0               200, wrote 0               wrote 0             wrote 0
 *
 * Three of them asked `$posted >= 0`, and `'banana' >= 0` is TRUE in PHP 8, so the one comparison they had refused a negative and let a
 * word and a fraction through. `updateProductQuantity` asked nothing at all, which is why it is the only one that stored -5: a shelf of
 * minus five units, which every `current_stock > 0` read in the catalogue then treats as out of stock while the restock screens show a
 * figure no count can produce.
 *
 * What lands in the column is an engine question, not a PHP one. `products.current_stock` is an INTEGER column: SQLite stores the string
 * as it stands, so the row comes back as 'banana' and the model's `integer` cast reads it as 0; MySQL and MariaDB in strict mode refuse
 * the UPDATE outright, which is a 500 for the operator and an unhandled error for the app. Same posted figure, three different outcomes,
 * decided by which database the installation runs.
 *
 * The six product forms -- `ProductService::getAddProductData` and `getUpdateProductData`, and the add and edit paths of seller API v2 and
 * v3 -- are the stock screens' other half, and they are bounded by `rulesForThePostedFigures()` below rather than by this method, because
 * a form posts a figure PER VARIANT as well as a total, under a field name it invents from the option names (`qty_Red-S`). Before that,
 * measured on the panel's own two writers:
 *
 *     posted      getAddProductData   getUpdateProductData
 *     'banana'    0                   0
 *     '-5'        5                   5
 *     '4.7'       4                   4
 *     ''          0                   0
 *     '1e3'       1000                1000
 *
 * `abs((int) $posted)` is the whole of it, so a word became an empty shelf silently and a posted -5 became a shelf of FIVE. With variants
 * the figure is the sum of the posted per-variant quantities instead, and there `abs()` was reached with the posted string itself: a
 * variant quantity of `'banana'` or `''` was `abs(): Argument #1 ($num) must be of type int|float, string given` -- a 500 on the form, at
 * all six paths (the two seller API add paths reach it through `0 + 'banana'`, `Unsupported operand types`, first). A variant quantity of
 * `-5` was stored as `+5` in the variation JSON and counted as +5 in the total.
 *
 * The two EDIT paths of seller API v2 and v3 computed that sum and then discarded it, writing the posted top-level figure raw. So one
 * form saved twice gave the shelf two definitions: an add wrote the sum of the variants, an edit of the same product wrote whatever the
 * top-level box held. Both apps disable that box while variants exist and fill it with their own computed sum
 * (`variation_controller.dart::calculateVariationQuantity()`), so a shipped client sent the same figure either way and the divergence
 * never showed; a plain POST sets the two independently.
 *
 * The rule here is the one the tree already uses for a number of units: `filter_var($value, FILTER_VALIDATE_INT)`, as
 * `CartManager::wholeUnitsACustomerMayOrder()` asks it of a cart line and `ProductBarcodeSheetService::isAllowedQuantity()` asks it of a
 * sheet of labels. The floor is 0 rather than 1, because an empty shelf is a real answer where an order of nothing is not. It refuses
 * `'012'`, `'1e3'` and `'2.0'`, which the raw write used to accept; the seller apps post a Dart `int` through a numeric keyboard
 * (`restock_repository.dart` sends `"current_stock": currentStock` from `int.parse()`), so none of those three is a figure any shipped
 * caller sends.
 */
final class ShelfQuantity
{
    /** The shelf as a whole number of units, or null when what was posted is not one. */
    public static function unitsOnTheShelf(mixed $value): ?int
    {
        $units = filter_var($value, FILTER_VALIDATE_INT);

        return $units === false || $units < 0 ? null : $units;
    }

    /**
     * What the six product forms ask of every figure that becomes a shelf: the top-level total, and each variant's own quantity.
     *
     * A variant's field name is invented by the form from the option names it was given -- `qty_Red-S`, `qty_XL` -- so these rules can
     * only be stated by reading what was posted, which is why this takes the field names. `StoredFileNames::forColorImages()` asks the
     * colour images the same way, for the same reason.
     *
     * `numeric|min:0` and no more. It refuses a word and a figure below zero, which is what the four stock doors refuse as of
     * `049e383d`, and it is what stops `abs()` and `+` ever meeting a string. It does NOT refuse a fraction: both apps' quantity boxes
     * are built with `isAmount: true`, whose formatter is `FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))`, so a seller can type
     * `4.7` on a shipped screen today and the server stores 4. Refusing that is a change to what a seller may type, not a defect in how
     * a figure is read, and it is not this commit's to make. `nullable` keeps a form that posts no figure at all passing, as a digital
     * product's does.
     *
     * @param list<string> $fields the field names the request carries
     * @return array<string, string>
     */
    public static function rulesForThePostedFigures(array $fields): array
    {
        $rules = ['current_stock' => 'nullable|numeric|min:0'];
        foreach ($fields as $field) {
            if (is_string($field) && str_starts_with($field, 'qty_')) {
                $rules[$field] = 'nullable|numeric|min:0';
            }
        }

        return $rules;
    }
}
