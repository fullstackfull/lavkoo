<?php

namespace App\Services\Pos;

use App\Enums\LedgerActor;

/**
 * Whose products a till may sell: the signed-in seller's own at the vendor panel, and the whole catalogue at the admin panel -- which is
 * what every admin copy of this read asked for by passing no filter at all, `filters` defaulting to `[]`.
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
     * @return array<string, mixed> the repository filter for the panel, which is empty for the admin panel on purpose
     */
    public static function of(LedgerActor $panel): array
    {
        return $panel === LedgerActor::Seller
            ? ['added_by' => 'seller', 'seller_id' => auth('seller')->id()]
            : [];
    }
}
