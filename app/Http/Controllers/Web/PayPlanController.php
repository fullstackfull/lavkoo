<?php

namespace App\Http\Controllers\Web;

use App\Enums\Payments\PaymentChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PayPlanRequest;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\PlansInWords;
use App\Services\Payments\PayPlans\PlansUnderAPrice;
use App\Services\Payments\PayPlans\PriceBeingShown;
use Illuminate\Http\JsonResponse;

/** What may be paid later under the price of a product and under the sum of the basket, for the component of the website. It starts nothing and keeps nothing. */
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
        $said = $shown === null || $shown->isEmpty() ? ['order' => [], 'waiting' => [], 'providers' => []] : $this->words->of(shown: $shown, withTheSign: true);
        $said['providers'] = array_map(static fn (array $one): array => [
            'key' => $one['key'],
            'widget' => $one['widget'],
            'tab' => view('web-views.partials.pay-plans._tab', ['one' => $one])->render(),
            'plan' => view('web-views.partials.pay-plans._plan', ['one' => $one])->render(),
            'row' => view('web-views.partials.pay-plans._row', ['one' => $one])->render(),
        ], $said['providers']);

        return response()->json(data: $said, headers: ['Cache-Control' => 'no-store, private']);
    }
}
