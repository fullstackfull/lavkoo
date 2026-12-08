<?php

namespace App\Services\Marketplace;

use App\Models\WithdrawalMethod;
use App\Services\Identity\PlainRowId;
use Illuminate\Database\Eloquent\Builder;

/**
 * The withdrawal method a vendor may file a request against, out of the id their device sent (G-14, E-05).
 *
 * A withdrawal method is `is_active` -- an admin may switch one off -- and `vendor_status` -- an admin decides which of them vendors are
 * offered at all. The seller app's own listing read that pair (`ofStatus(1)->where('vendor_status', 1)`) and so did the seller app's
 * payment-information screen (`['is_active' => 1, 'vendor_status' => 1]`).
 *
 * No write path asked either. The seller API looked the id up with `WithdrawalMethod::find()` and checked only that a row existed, so a
 * request could be filed against a method an admin had switched off or one never offered to vendors -- and the request keeps that method's
 * `method_name` and field set, which is what an admin then approves and pays against. The vendor panel asked less still: its form request
 * validated `withdraw_method` as `required` and nothing more, so a number naming no row at all reached
 * `WithdrawRequestService::getWithdrawRequestData()`, whose `object $withdrawMethod` parameter then made it a 500.
 *
 * ONE PRODUCT-VISIBLE NARROWING, said plainly: the vendor PANEL's two withdraw screens listed `['is_active' => 1]` and did not read
 * `vendor_status` at all, so the panel offered what the seller app refused -- the platform disagreeing with itself about one vendor's
 * options. They read `OFFERED_TO_VENDORS` now, which is the stronger rule and the one the field's own name means. A method carried over
 * from before the column is unaffected: `UpdateClass` (16.3) turns `vendor_status` on for every method offered to NOBODY, which is every
 * row the migration defaulted to 0. What the panel stops showing is a method an admin has marked customer-only, or switched off for
 * vendors, which is the whole purpose of the column and what the seller app has always done.
 *
 * Refusing here is refusing to CREATE or CHANGE a request. A request already filed is untouched: what the platform owes a vendor is not
 * withdrawn because an admin later retired the method it was filed under.
 */
final class VendorWithdrawalMethod
{
    /**
     * The one rule, as a repository filter, so a screen that lists through a repository asks exactly what a write path asks.
     *
     * @var array<string, int>
     */
    public const OFFERED_TO_VENDORS = ['is_active' => 1, 'vendor_status' => 1];

    /** The method with this id that a vendor may file against, or null when the id names none they may. */
    public function offeredToVendors(mixed $methodId): ?WithdrawalMethod
    {
        $id = PlainRowId::in($methodId);

        return $id === null ? null : $this->listForVendors()->whereKey($id)->first();
    }

    /**
     * Every method vendors are offered.
     *
     * @return Builder<WithdrawalMethod>
     */
    public function listForVendors(): Builder
    {
        return WithdrawalMethod::query()->where(self::OFFERED_TO_VENDORS);
    }
}
