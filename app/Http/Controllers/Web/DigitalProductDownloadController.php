<?php

namespace App\Http\Controllers\Web;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DigitalProductDownloadController extends Controller
{

    public function __construct(
        private readonly OrderRepositoryInterface $orderRepo,
        private readonly OrderDetailRepositoryInterface $orderDetailRepo,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        return $this->getListView($request);
    }

    public function getListView(Request $request): View
    {
        $order = $this->orderRepo->getFirstWhere(params: ['id' => $request['order_id']], relations: ['customer', 'orderDetails.product']);
        $orderDetails = $this->orderDetailRepo->getListWhere(
            filters: ['order_id' => $request['order_id']],
            relations: ['order.customer', 'product'],
            dataLimit: 'all'
        );

        if ($request->filled('email') && $order?->customer && $order->customer['email'] === $request['email']) {

            $isDigitalProductReadyCount = 0;
            $isDigitalProductExist = 0;
            foreach($orderDetails as $orderDetail) {
                // A product taken off the shelf since then is still what was bought: the order keeps its own description.
                $asItWasBought = json_decode($orderDetail->product_details, true) ?? [];
                if (($orderDetail->product?->product_type ?? $asItWasBought['product_type'] ?? null) != 'digital') {
                    continue;
                }
                $isDigitalProductExist++;
                $digitalProductType = $orderDetail->product?->digital_product_type ?? $asItWasBought['digital_product_type'] ?? null;
                if ($digitalProductType == 'ready_product' || ($digitalProductType == 'ready_after_sell' && $orderDetail->digital_file_after_sell)) {
                    $isDigitalProductReadyCount++;
                }
            }

            return view(VIEW_FILE_NAMES['digital_product_download'], [
                'order' => $order,
                'orderDetails' => $orderDetails,
                'isDigitalProductExist' => $isDigitalProductExist,
                'isDigitalProductReadyCount' => $isDigitalProductReadyCount,
            ]);
        } else {
            if ($request->filled('order_id')) {
                Toastr::warning(translate('invalid_order'));
            }

            return view(VIEW_FILE_NAMES['digital_product_download']);
        }
    }

}
