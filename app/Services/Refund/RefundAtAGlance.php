<?php

namespace App\Services\Refund;

use App\Models\RefundRequest;
use App\Services\Orders\OrderAtAGlance;
use App\Utils\OrderManager;

/** What is read of a refund request beside its list. Nothing here writes: a request is decided on its own page. */
final class RefundAtAGlance
{
    /** What {@see self::of()} reads of the request, loaded with it. */
    public const RELATIONS = ['orderDetails.productAllStatus', 'order', 'customer'];

    /** @return array{refund: RefundRequest, line: array<string, mixed>, summary: array<string, int|float>} */
    public function of(RefundRequest $refund): array
    {
        return [
            'refund' => $refund,
            'line' => OrderAtAGlance::lineOf($refund->orderDetails),
            'summary' => OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund->orderDetails->id),
        ];
    }
}
