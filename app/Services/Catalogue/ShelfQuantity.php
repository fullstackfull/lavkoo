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
 * A fifth group of sites -- `ProductService::getAddProductData` and `getUpdateProductData`, and the add paths of seller API v2 and v3 --
 * answers differently again: it casts to `(int)` and then takes `abs()`, so a word becomes 0 silently and a posted -5 becomes a shelf of
 * FIVE. Those are the product add and edit forms rather than the stock screens, they have their own validators to be named in, and they
 * are left for their own commit.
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
}
