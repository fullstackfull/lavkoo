<?php

namespace App\Http\Controllers\Admin\Order;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Models\DeliverySyriaGovernorateRate;
use App\Models\DeliverySyriaParcel;
use App\Models\Order;
use App\Services\DeliverySyria\DeliverySyriaConfigService;
use App\Services\DeliverySyria\DeliverySyriaRateCalculator;
use App\Services\DeliverySyria\ParcelDispatch;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Dispatches an order to the Delivery Syria courier (optional integration).
 *
 * The "ship it" action of a person, and the "send again" of a parcel that failed. What is sent, what is collected at the door and that no
 * parcel goes twice is {@see ParcelDispatch}, the same for this button and for the checkout.
 */
class DeliverySyriaDispatchController extends Controller
{
    public function __construct(
        private readonly DeliverySyriaConfigService $config,
        private readonly ParcelDispatch $parcels,
        private readonly DeliverySyriaRateCalculator $calculator,
    ) {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function dispatchOrder(Request $request): RedirectResponse
    {
        $request->validate([
            'order_id' => 'required',
            'governorate_code' => 'required|integer',
            'weight' => 'required|numeric|min:0.001',
        ]);

        if (!$this->config->isReadyForOutbound()) {
            ToastMagic::error(translate('please_provide_the_delivery_syria_secret_before_enabling'));

            return back();
        }

        $order = Order::find($request['order_id']);
        if ($order === null) {
            ToastMagic::error(translate('order_not_found'));

            return back();
        }

        $rate = DeliverySyriaGovernorateRate::where('code', (int) $request['governorate_code'])->first();
        if ($rate === null) {
            ToastMagic::error(translate('unknown_governorate_sync_rates_first'));

            return back();
        }

        $weight = (float) $request['weight'];
        $estimate = $this->calculator->estimate($weight, (int) $request['governorate_code']) ?? 0.0;
        $answer = $this->parcels->sendByHand(order: $order, governorate: $rate->governorate, weight: $weight, deliveryCost: $estimate);

        if (empty($answer['success'])) {
            ToastMagic::error(($answer['refused'] ?? false) ? $answer['message'] : translate('delivery_syria_dispatch_failed') . ': ' . $answer['message']);

            return back();
        }

        if (($answer['wallet_status'] ?? null) === DeliverySyriaParcel::WALLET_PENDING) {
            ToastMagic::warning(translate('parcel_created_but_courier_wallet_balance_is_insufficient_payment_pending'));
        } else {
            ToastMagic::success(translate('order_dispatched_to_delivery_syria_successfully'));
        }

        return back();
    }
}
