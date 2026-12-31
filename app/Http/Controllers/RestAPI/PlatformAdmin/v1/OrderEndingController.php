<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformOrderEnding;
use App\Services\PlatformAdmin\Management\PlatformOrderSteps;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The two ends of an order that are written from the phone: it reached its customer, or it is called off. Each is behind a capability of its own. */
class OrderEndingController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformOrderEnding $ending,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Whether an order can be marked delivered from here',
        description: 'What the operator reads before it: the status, how it is paid, whether its money was received, and `why_not` where it cannot be done.',
        idempotent: true,
    )]
    public function delivery(Request $request, int $id): JsonResponse
    {
        return $this->read(request: $request, id: $id, end: PlatformOrderEnding::DELIVERED);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Mark an order delivered',
        description: 'The body is `from`, the status the operator was looking at. It is the panel\'s own action with its stock, points, courier and messages. An order that is not paid in cash waits until its money was confirmed.',
        idempotent: false,
    )]
    public function deliver(Request $request, int $id): JsonResponse
    {
        return $this->end(request: $request, id: $id, end: PlatformOrderEnding::DELIVERED);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Whether an order can be called off from here',
        description: 'As the reading before a delivery. An order whose money was received is called off in the panel, where its refund is decided.',
        idempotent: true,
    )]
    public function cancellation(Request $request, int $id): JsonResponse
    {
        return $this->read(request: $request, id: $id, end: PlatformOrderEnding::CANCELLED);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Call an order off',
        description: 'The body is `from`, the status the operator was looking at. It is the panel\'s own action: what the order held of the stock goes back and its people are told.',
        idempotent: false,
    )]
    public function cancel(Request $request, int $id): JsonResponse
    {
        return $this->end(request: $request, id: $id, end: PlatformOrderEnding::CANCELLED);
    }

    private function read(Request $request, int $id, string $end): JsonResponse
    {
        $order = $this->ending->read(principal: $this->principal(request: $request), orderId: $id, end: $end);

        return $this->answer(request: $request, market: $order['market'], module: PlatformPanelHand::ORDERS, read: static fn (): array => $order);
    }

    private function end(Request $request, int $id, string $end): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->ending->read(principal: $principal, orderId: $id, end: $end)['market'];
        $from = PlatformAdminBody::oneOf(request: $request, field: 'from', allowed: PlatformOrderSteps::STEPS);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::ORDERS, act: function () use ($request, $principal, $id, $from, $end): PlatformAdminAct {
            $ended = $this->ending->end(request: $request, principal: $principal, orderId: $id, from: $from, end: $end);

            return new PlatformAdminAct(market: $ended['market'], answer: $ended, before: ['status' => $from], after: ['status' => $ended['status']], detail: ['order_id' => $id]);
        });
    }
}
