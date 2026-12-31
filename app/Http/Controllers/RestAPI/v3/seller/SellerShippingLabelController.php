<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\SellerCenter\Lists\OrderList;
use App\Services\SellerCenter\ShippingLabels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SellerShippingLabelController extends Controller
{
    private const MOST_ON_ONE_ROLL = 100;

    public function __construct(
        private readonly OrderList $orders,
        private readonly ShippingLabels $labels,
    ) {
    }

    #[ApiDoc(
        summary: 'The labels a shop sticks on its parcels',
        description: 'One PDF with a page of 10 x 15 cm for each of the named orders that waits to be packed and carried: the paper the '
            . "Seller Center prints. An order that has left, that was sold at the till, that goes nowhere or that is not this seller's has "
            . 'no page; where none is left the answer is 422.',
        audience: ApiDoc::VENDOR_APP,
        stability: ApiDoc::STABLE,
        since: 'v3',
        idempotent: true,
        group: 'vendors',
    )]
    public function __invoke(Request $request): Response|JsonResponse
    {
        $asked = $request->validate([
            'order_ids' => ['required', 'array', 'max:' . self::MOST_ON_ONE_ROLL],
            'order_ids.*' => ['integer'],
        ]);

        $orders = $this->orders->waitingAmong(
            sellerId: $request->seller->id,
            orderIds: array_map('intval', array_values($asked['order_ids'])),
        );
        if ($orders->isEmpty()) {
            $message = translate('no_order_on_this_page_is_waiting_to_be_shipped');

            return response()->json(['message' => $message, 'errors' => [['code' => 'orders', 'message' => $message]]], 422);
        }

        return response($this->labels->pdf($orders), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="shipping-labels.pdf"',
        ]);
    }
}
