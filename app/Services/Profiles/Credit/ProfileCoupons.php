<?php

namespace App\Services\Profiles\Credit;

use App\Models\Coupon;
use App\Models\Profile\ProfileCoupon;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Profiles\ProfileRefusedException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Whose a coupon is. A coupon of the shop is made, limited and ended where every coupon is; here it is only given to a person or taken from them. */
class ProfileCoupons
{
    private const MOST_TO_CHOOSE_FROM = 200;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** @return Collection<int, Coupon> coupons of the shop itself that belong to nobody and still run */
    public function free(): Collection
    {
        return $this->ofTheShop()->where('expire_date', '>=', now()->toDateString())->latest('id')->limit(self::MOST_TO_CHOOSE_FROM)->get();
    }

    public function give(PublicProfile $profile, int $couponId, ?int $by = null): void
    {
        $coupon = $this->ofTheShop()->find($couponId) ?? throw new ProfileRefusedException(translate('choose_a_coupon_that_belongs_to_nobody_yet'));
        DB::transaction(function () use ($profile, $coupon, $by): void {
            $profile->coupons()->create(['coupon_id' => $coupon->id, 'created_by' => $by]);
            $this->audit->recordOrFail(action: 'profile.coupon_given', subject: $profile, before: [], after: ['coupon' => $coupon->code]);
        });
    }

    /** The coupon stays what it was, and what it brought so far stays credited. */
    public function take(ProfileCoupon $given, PublicProfile $profile): void
    {
        DB::transaction(function () use ($given, $profile): void {
            $this->audit->recordOrFail(action: 'profile.coupon_taken', subject: $profile, before: ['coupon' => $given->coupon?->code ?? $given->coupon_id], after: []);
            $given->delete();
        });
    }

    private function ofTheShop(): Builder
    {
        return Coupon::query()->where(['added_by' => 'admin', 'status' => 1])->whereNotIn('id', ProfileCoupon::query()->select('coupon_id'));
    }
}
