<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformOfflinePayments;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The transfer a customer wrote down for an order, and confirming that it arrived. */
class OfflinePaymentController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformOfflinePayments $payments,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'What a customer wrote about their transfer',
        description: 'The amount of the order, what the customer filled in when they paid, and `stamp`, which stands for both.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $order = $this->payments->read(principal: $this->principal(request: $request), orderId: $id);

        return $this->answer(request: $request, market: $order['market'], module: PlatformPanelHand::ORDERS, read: static fn (): array => $order);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Confirm that a transfer arrived',
        description: 'The body is `stamp`, as it was read. The order is written paid as the panel writes it, with its line in the audit. Taking it back is done in the panel.',
        idempotent: false,
    )]
    public function confirm(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->payments->read(principal: $principal, orderId: $id)['market'];
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp');

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::ORDERS, act: function () use ($principal, $id, $stamp): PlatformAdminAct {
            $confirmed = $this->payments->confirm(principal: $principal, orderId: $id, stamp: $stamp);

            return new PlatformAdminAct(market: $confirmed['market'], answer: $confirmed, before: ['payment' => 'unpaid'], after: ['payment' => 'paid'], detail: ['order_id' => $id]);
        });
    }
}
