<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformCouponDrafts;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Coupons prepared from the phone and switched off (F-036). */
class CouponDraftController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformCouponDrafts $coupons,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The platform\'s coupons of one market that are switched off, newest first',
        description: 'For ONE market (`market`, required). None of them gives a discount to anybody.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->page(request: $request, market: $market, module: PlatformPanelHand::MARKETING, rows: 'coupons', read: fn (PlatformPagination $page): array => $this->coupons->ofMarket(
            market: $market,
            offset: $page->offset(),
            limit: $page->perPage,
        ));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Prepare a coupon that is switched off',
        description: 'For ONE market (`market`, required): a discount for everybody that the platform bears. The body is `title`, `code`, `discount_type`, `discount`, `min_purchase`, `max_discount` with a percentage, `limit`, `start_date` and `expire_date`, by the panel\'s rules and in the market\'s money. It cannot be redeemed until it is switched on, which is an act of its own (`coupons/{id}/state`).',
        idempotent: false,
    )]
    public function store(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($request, $market): PlatformAdminAct {
            $new = PlatformFormCheck::of(request: $request, rules: $this->coupons->rulesOfANewOne());
            $coupon = $this->coupons->draft(market: $market, new: $new);

            return new PlatformAdminAct(market: $market, answer: $coupon, before: ['state' => null, 'code' => null], after: ['state' => $coupon['state'], 'code' => $coupon['code']], detail: ['coupon_id' => $coupon['id']]);
        });
    }
}
