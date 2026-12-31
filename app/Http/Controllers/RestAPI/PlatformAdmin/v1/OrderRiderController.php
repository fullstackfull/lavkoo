<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformOrderRider;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Who carries an order, and appointing them. */
class OrderRiderController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformOrderRider $rider,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Who carries an order, and who could',
        description: 'The rider on it now and the riders the panel offers for it, each by id and name. `why_not` says why none is offered.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $order = $this->rider->read(principal: $principal, orderId: $id);

        return $this->answer(request: $request, market: $order['market'], module: PlatformPanelHand::ORDERS, read: static fn (): array => $order);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Appoint the rider of an order',
        description: 'The body is `rider_id`, one of `riders`, and `seen`, the rider the operator saw on the order: 0 for nobody. It is the panel\'s own action and the rider is told as from the panel.',
        idempotent: true,
    )]
    public function appoint(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->rider->read(principal: $principal, orderId: $id)['market'];
        $riderId = PlatformAdminBody::id(request: $request, field: 'rider_id');
        $seen = PlatformAdminBody::count(request: $request, field: 'seen') ?: null;

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::ORDERS, act: function () use ($principal, $id, $riderId, $seen): PlatformAdminAct {
            $appointed = $this->rider->appoint(principal: $principal, orderId: $id, seen: $seen, riderId: $riderId);

            return new PlatformAdminAct(market: $appointed['market'], answer: $appointed, before: ['rider_id' => $appointed['from']], after: ['rider_id' => $appointed['rider_id']], detail: ['order_id' => $id]);
        });
    }
}
