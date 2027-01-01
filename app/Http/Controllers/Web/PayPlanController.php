<?php

namespace App\Http\Controllers\Web;

use App\Enums\Payments\PaymentChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PayPlanRequest;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\PlansDrawn;
use App\Services\Payments\PayPlans\PlansUnderAPrice;
use App\Services\Payments\PayPlans\PriceBeingShown;
use Illuminate\Http\JsonResponse;

/** What may be paid later under the price of a product and under the sum of the basket, for the component of the website. It starts nothing and keeps nothing. */
class PayPlanController extends Controller
{
    public function __construct(private readonly PriceBeingShown $prices, private readonly PlansUnderAPrice $plans, private readonly PlansDrawn $drawn)
    {
    }

    public function product(PayPlanRequest $request, int $product): JsonResponse
    {
        return $this->answer(request: $request, asked: $this->prices->ofAProduct(
            productId: $product,
            chosen: $request->chosen(),
            channel: PaymentChannel::WEB,
            shoppingIn: session('currency_code'),
        ));
    }

    public function basket(PayPlanRequest $request): JsonResponse
    {
        return $this->answer(request: $request, asked: $this->prices->ofTheBasket(
            request: $request,
            channel: PaymentChannel::WEB,
            shoppingIn: session('currency_code'),
            coupon: session('coupon_code'),
        ));
    }

    private function answer(PayPlanRequest $request, ?PriceAsked $asked): JsonResponse
    {
        $shown = $asked === null ? null : $this->plans->under(asked: $asked, only: $request->provider());

        return response()->json(data: $this->drawn->of(shown: $shown), headers: ['Cache-Control' => 'no-store, private']);
    }
}
