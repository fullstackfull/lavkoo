<?php

namespace App\Http\Controllers\Admin\Commerce;

use App\Http\Controllers\Controller;
use App\Models\ExperienceCampaign;
use App\Services\Commerce\CampaignCoupons;
use App\Services\Commerce\CampaignMarkets;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponEligibleItems;
use App\Services\Storefront\CouponCountry;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeDelivery;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Which coupons a campaign offers in each of its markets (i:357).
 *
 * The screen links coupons that exist and shows what they are. It changes no figure of theirs: those are typed on the coupon screens.
 */
class CampaignCouponController extends Controller
{
    public function __construct(
        private readonly CampaignCoupons $coupons,
        private readonly CampaignMarkets $markets,
        private readonly ThemeDelivery $delivery,
        private readonly StorefrontThemeRenderer $renderer,
    ) {
    }

    public function index(string|int $id): View
    {
        $campaign = $this->campaignOfTheEmployee(id: $id);
        $offered = $this->coupons->offeredFor(campaign: $campaign);

        return view('admin-views.commerce.campaign-coupons', [
            'campaign' => $campaign,
            'couponsOfMarket' => $offered->groupBy(CampaignCoupons::marketOf(...)),
            'marketsOfTheCampaign' => $this->coupons->marketsOf(campaign: $campaign),
            'linked' => $this->coupons->idsOf(campaign: $campaign),
            'waiting' => $this->coupons->waitingAmong(coupons: $offered),
            'amounts' => CouponCountry::amountsOfEach(coupons: $offered),
            'spending' => $this->spendingOf(coupons: $offered),
            'items' => $offered->mapWithKeys(static fn ($coupon): array => [$coupon->id => CouponEligibleItems::ruleOf(coupon: $coupon)])->all(),
        ]);
    }

    public function update(Request $request, string|int $id): RedirectResponse
    {
        $campaign = $this->campaignOfTheEmployee(id: $id);

        if (config('app.mode') === 'demo') {
            ToastMagic::error(translate('you_can_not_update_this_on_demo_mode'));

            return back();
        }

        $request->validate(['coupons' => ['nullable', 'array'], 'coupons.*' => ['integer']]);
        $this->coupons->replace(campaign: $campaign, chosen: $request->input('coupons', []));
        CampaignCoupons::forgetTheCachedLists();
        $this->delivery->flush();
        $this->renderer->flush();

        ToastMagic::success(translate('campaign_updated_successfully'));

        return back();
    }

    /** A campaign the employee is shown on the campaign screen, on an installation where campaigns have coupons at all. */
    private function campaignOfTheEmployee(string|int $id): ExperienceCampaign
    {
        abort_unless($this->coupons->mayLink(), 404);

        return $this->markets->listedFor(ExperienceCampaign::query()->whereKey($id)->get())->first() ?? abort(404);
    }

    /** @return array<int, array{spent: string, budget: string, uses: int, cap: ?int}|null> */
    private function spendingOf(Collection $coupons): array
    {
        return $coupons->mapWithKeys(static fn ($coupon): array => [$coupon->id => CouponAllowance::spendOf(coupon: $coupon)])->all();
    }
}
