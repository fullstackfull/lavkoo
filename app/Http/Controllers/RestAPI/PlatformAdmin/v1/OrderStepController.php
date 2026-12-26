<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformOrderSteps;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One order's place in its daily handling, and the step forward from it (F-036). */
class OrderStepController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformOrderSteps $steps,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Where an order stands, and the steps it can be moved to from here',
        description: 'The status and `next`. Empty when the order is past what is done here: delivering, cancelling, returning and failing an order settle money and are done in the panel. The market is the order\'s.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $order = $this->steps->read(principal: $this->principal(request: $request), orderId: $id);

        return $this->answer(request: $request, market: $order['market'], module: PlatformPanelHand::ORDERS, read: static fn (): array => $order);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Move an order one step forward',
        description: 'The body is `from`, the status the operator was looking at, and `to`, one of `next`. It is the panel\'s own action, with every guard the panel has: what it refuses is refused here with its sentence, and nothing is changed. An order somebody moved meanwhile is not moved again.',
        idempotent: false,
    )]
    public function move(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->steps->read(principal: $principal, orderId: $id)['market'];
        $from = PlatformAdminBody::oneOf(request: $request, field: 'from', allowed: PlatformOrderSteps::STEPS);
        $to = PlatformAdminBody::oneOf(request: $request, field: 'to', allowed: PlatformOrderSteps::STEPS);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::ORDERS, act: function () use ($request, $principal, $id, $from, $to): PlatformAdminAct {
            $moved = $this->steps->move(request: $request, principal: $principal, orderId: $id, from: $from, to: $to);

            return new PlatformAdminAct(market: $moved['market'], answer: $moved, before: ['status' => $moved['from']], after: ['status' => $moved['status']], detail: ['order_id' => $id]);
        });
    }
}
