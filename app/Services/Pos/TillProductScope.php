<?php

namespace App\Services\Pos;

use App\Enums\LedgerActor;

/**
 * Whose products a till may sell: the signed-in seller's own at the vendor panel, and the IN-HOUSE SHOP's at the admin panel.
 *
 * The admin side of that sentence used to read "the whole catalogue", because that is what every admin copy of this read asked for by
 * passing no filter at all. It was never a decision, and the till's own screens had always said otherwise: `Admin\POS\POSController`'s
 * catalogue forces `$filter['added_by'] = 'in_house'` and its product search filters the same, which the repository turns into
 * `where added_by = 'admin'`. So a request naming a SELLER's product -- one the admin till's own screens never offer -- put it on the
 * in-house counter, and the sale that followed was recorded as two shops' at once: `OrderService::getPOSOrderData()` writes
 * `orders.seller_is = 'admin'` with the admin's id, `OrderDetailsService::getPOSOrderDetailsData()` writes
 * `order_details.seller_id = $product['user_id']`, and the stock came off the seller's product. Measured before the fix: `seller_is`
 * `'admin'`, `seller_id` 1, the line's `seller_id` 7, and the seller's ten units down to eight.
 *
 * `Pos\TheAdminTillSellsOnlyTheInHouseShopsGoodsTest` is that measurement, and it drives all four accepting reads and the sale.
 *
 * One rule, written out four times: once inside {@see TillSaleWriter} and once inside each of the three `Vendor\POS` controllers' own
 * product fetch. A vendor's cart can hold a line for a product that is not theirs, and neither the figures a till quotes nor the sale it
 * writes may include it, so the rule being in four places was four places to correct it in three.
 *
 * `Security\VendorPosOwnershipTest` drives the vendor side of it, at the cart routes and at the sale;
 * `Pos\ASaleRecordsThePanelThatRangItUpTest::test_a_vendor_till_prices_only_its_own_goods` is the statement that refuses an unscoped
 * pricing read.
 */
final class TillProductScope
{
    /**
     * @return array<string, mixed> the repository filter for the panel: the seller's own goods, or the in-house shop's
     */
    public static function of(LedgerActor $panel): array
    {
        return $panel === LedgerActor::Seller
            ? ['added_by' => 'seller', 'seller_id' => auth('seller')->id()]
            : ['added_by' => 'in_house'];
    }

    /**
     * The same rule, in the products table's own column names, for the reads that take a plain `where`.
     *
     * `getListWithScope()` translates `seller_id` into the table's `user_id` and the word `in_house` into `added_by = 'admin'` itself
     * (`ProductTrait::isAddedByInHouse`), which is why {@see of()} is spelled the way the admin panel's own filters are;
     * `getFirstWhere()` hands `params` to `where()` untouched, so a single-product read has to name both the column and the value the
     * column holds. One rule, two spellings of it, and no third place that decides whose goods a till may sell.
     *
     * @return array<string, mixed> the `where` of a single-product read at this panel
     */
    public static function whereOf(LedgerActor $panel): array
    {
        return $panel === LedgerActor::Seller
            ? ['added_by' => 'seller', 'user_id' => auth('seller')->id()]
            : ['added_by' => 'admin'];
    }
}
