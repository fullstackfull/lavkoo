<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PayPlanRequest;
use App\Services\Payments\Engine\ChannelOfTheRequest;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\PlansDrawn;
use App\Services\Payments\PayPlans\PlansInWords;
use App\Services\Payments\PayPlans\PlansUnderAPrice;
use App\Services\Payments\PayPlans\PriceBeingShown;
use Illuminate\Http\JsonResponse;

/** The same answer the website draws, for the customer app. A shop that shows nothing of paying later answers empty lists. */
class PayPlanController extends Controller
{
    public function __construct(private readonly PriceBeingShown $prices, private readonly PlansUnderAPrice $plans, private readonly PlansInWords $words)
    {
    }

    public function product(PayPlanRequest $request, int $product): JsonResponse
    {
        return $this->answer(request: $request, asked: $this->prices->ofAProduct(
            productId: $product,
            chosen: $request->chosen(),
            channel: ChannelOfTheRequest::of(request: $request),
            shoppingIn: $this->currencyNamedIn(request: $request),
        ));
    }

    public function basket(PayPlanRequest $request): JsonResponse
    {
        return $this->answer(request: $request, asked: $this->prices->ofTheBasket(
            request: $request,
            channel: ChannelOfTheRequest::of(request: $request),
            shoppingIn: $this->currencyNamedIn(request: $request),
            coupon: $request->validated('coupon_code'),
        ));
    }

    private function answer(PayPlanRequest $request, ?PriceAsked $asked): JsonResponse
    {
        $shown = $asked === null ? null : $this->plans->under(asked: $asked, only: $request->provider());

        return response()->json(
            data: $shown === null || $shown->isEmpty() ? PlansDrawn::NOTHING : $this->words->of(shown: $shown, withTheSign: false),
            headers: ['Cache-Control' => 'no-store, private'],
        );
    }

    private function currencyNamedIn(PayPlanRequest $request): ?string
    {
        $named = $request->input('current_currency_code');

        return is_string($named) && $named !== '' ? $named : session('currency_code');
    }
}
