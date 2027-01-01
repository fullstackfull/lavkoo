<?php

namespace App\Services\Profiles\Credit;

use App\Models\Coupon;
use App\Models\Profile\ProfileCoupon;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Coupon\CouponsByTheirDays;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Whose a coupon is. A coupon of the shop is made, limited and ended where every coupon is; here it is only given to a person or taken from them. */
class ProfileCoupons
{
    private const MOST_TO_CHOOSE_FROM = 200;

    public function __construct(private readonly AuditLogger $audit, private readonly ProfileSettings $settings, private readonly ProfileLinks $links, private readonly OpenedLink $opened)
    {
    }

    /** @return Collection<int, Coupon> coupons of the shop itself that belong to nobody and still run */
    public function free(): Collection
    {
        return CouponsByTheirDays::notOver($this->ofTheShop())->latest('id')->limit(self::MOST_TO_CHOOSE_FROM)->get();
    }

    public function give(PublicProfile $profile, int $couponId, ?int $by = null): void
    {
        $coupon = $this->ofTheShop()->find($couponId) ?? throw new ProfileRefusedException(translate('choose_a_coupon_that_belongs_to_nobody_yet'));
        DB::transaction(function () use ($profile, $coupon, $by): void {
            $profile->coupons()->create(['coupon_id' => $coupon->id, 'created_by' => $by]);
            $this->audit->recordOrFail(action: 'profile.coupon_given', subject: $profile, before: [], after: ['coupon' => $coupon->code], country: $coupon->storefront_country ?? null);
        });
    }

    /** The coupon stays what it was, and what it brought so far stays credited. */
    public function take(ProfileCoupon $given, PublicProfile $profile): void
    {
        DB::transaction(function () use ($given, $profile): void {
            $this->audit->recordOrFail(action: 'profile.coupon_taken', subject: $profile, before: ['coupon' => $given->coupon?->code ?? $given->coupon_id], after: [], country: $given->coupon?->storefront_country);
            $given->delete();
        });
    }

    /**
     * The coupon of whoever's link this visitor opened last, to stand in the field of the basket. The customer applies it, and every rule of the coupon is asked then.
     *
     * @return array{code: string, name: string}|null
     */
    public function ofTheOpenedLink(Request $request, int $customerId): ?array
    {
        $profile = $this->links->areOn() && $this->settings->get('links.enter_code') ? $this->opened->of($request)['link']->profile ?? null : null;
        $today = DayOfTheMarket::today();
        $coupon = $profile === null ? null : Coupon::query()->whereIn('id', $profile->coupons()->reorder()->select('coupon_id'))->offeredTo(customerId: $customerId)->where('status', 1)->whereIn('customer_id', [0, $customerId])
            ->whereDate('start_date', '<=', $today)->whereDate('expire_date', '>=', $today)->latest('id')->first();

        return $coupon === null ? null : ['code' => (string) $coupon->code, 'name' => $profile->displayName()];
    }

    private function ofTheShop(): Builder
    {
        return Coupon::query()->offeredTo(customerId: null)->where(['added_by' => 'admin', 'status' => 1])->whereNotIn('id', ProfileCoupon::query()->select('coupon_id'));
    }
}
