<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformCoupons;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\Management\PlatformRowStamp;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The platform's coupons of one market, changed and switched from the phone (F-048). */
class CouponController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformCoupons $coupons,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The platform\'s coupons of one market, newest first',
        description: 'For ONE market (`market`, required), switched on (`active`) and off (`draft`); `state` asks for one of the two. Amounts are text in the money of the market. `may_change` is false for a coupon that names a seller or a customer: it is switched here and changed on the web. `stamp` is sent back with a change.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $state = in_array($request->query('state'), PlatformCoupons::STATES, true) ? $request->query('state') : null;

        return $this->page(request: $request, market: $market, module: PlatformPanelHand::MARKETING, rows: 'coupons', read: fn (PlatformPagination $page): array => $this->coupons->ofMarket(
            market: $market,
            state: $state,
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
        summary: 'Change what one of the platform\'s coupons gives',
        description: 'For ONE market (`market`, required). The body is `stamp` and every field of a new coupon, by the panel\'s rules and in the market\'s money. A coupon that changed since it was read is 409 `coupon_changed` with `current`. Whether it is on does not change, and neither does an order that used it.',
        idempotent: true,
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: PlatformRowStamp::LIMIT);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($request, $market, $id, $stamp): PlatformAdminAct {
            $new = PlatformFormCheck::of(request: $request, rules: $this->coupons->rulesOfAChange(couponId: $id));
            $done = $this->coupons->change(market: $market, couponId: $id, stamp: $stamp, new: $new);

            return PlatformAdminAct::ofChanges(market: $market, answer: $done['coupon'], before: $done['before'], after: $done['after'], typed: ['title', 'code'], detail: ['coupon_id' => $id]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Switch one of the platform\'s coupons on or off',
        description: 'For ONE market (`market`, required). The body is `stamp` and `state`: `active` or `draft`. A coupon whose last day has passed is not switched on.',
        idempotent: true,
    )]
    public function switch(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: PlatformRowStamp::LIMIT);
        $state = PlatformAdminBody::oneOf(request: $request, field: 'state', allowed: PlatformCoupons::STATES);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($market, $id, $stamp, $state): PlatformAdminAct {
            $done = $this->coupons->switch(market: $market, couponId: $id, stamp: $stamp, state: $state);

            return new PlatformAdminAct(market: $market, answer: $done['coupon'], before: ['state' => $done['from']], after: ['state' => $done['to']], detail: ['coupon_id' => $id]);
        });
    }
}
