<?php

namespace App\Http\Controllers\Vendor\Order;

use App\Http\Controllers\Controller;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Marketplace\ReturnsOfAShop;
use App\Services\Marketplace\WhatAReceiptSays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ReturnedGoodsController extends Controller
{
    public function __construct(
        private readonly ReturnLogisticsService $returns,
        private readonly ReturnsOfAShop $ofTheShop,
    ) {
    }

    public function receive(Request $request, int $id): RedirectResponse
    {
        $return = $this->ofTheShop->find(sellerId: auth('seller')->id(), id: $id);

        if (!$return) {
            SafeToast::error(translate('return_not_found'));
        } elseif ($return->product_id && !in_array((string) $request['is_fit_for_sale'], ['0', '1'], true)) {
            SafeToast::error(translate('say_first_whether_the_goods_are_fit_for_sale'));
        } else {
            WhatAReceiptSays::tell(result: $this->returns->receive(
                rma: $return,
                by: session('seller_staff_id') ?? auth('seller')->id(),
                byType: session('seller_staff_id') ? 'seller_staff' : 'seller',
                isFitForSale: $request->boolean('is_fit_for_sale'),
                note: Str::limit((string) $request['note'], 500, ''),
            ));
        }

        return back();
    }
}
