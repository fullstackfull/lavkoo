<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Enums\Payments\PaymentChannel;
use App\Http\Requests\Admin\Payments\PayPlanPreviewRequest;
use App\Models\Product;
use App\Services\Notification\MessageLanguage;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\Desk\PlanDesk;
use App\Services\Payments\PayPlans\PlansDrawn;
use App\Services\Payments\PayPlans\PlansUnderAPrice;
use App\Services\Payments\PayPlans\PriceBeingShown;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** The part under a price as a customer would see it, with the real component and the same answer, on a telephone and on a computer. Nothing is paid and nothing is kept. */
class PayPlanPreviewController extends PayPlanPanelController
{
    public function __construct(
        PlanDesk $desk,
        MarketsOfTheShop $markets,
        private readonly PriceBeingShown $prices,
        private readonly PlansUnderAPrice $plans,
        private readonly PlansDrawn $drawn,
        private readonly MessageLanguage $languages,
    ) {
        parent::__construct(desk: $desk, markets: $markets);
    }

    public function show(PayPlanPreviewRequest $request): View
    {
        $market = $this->market(request: $request);
        $product = $request->productId() === null ? null : $this->in(market: $market, do: static fn (): ?Product => Product::active()->find($request->productId()));

        return view('admin-views.payments.plans.preview', $this->shared(market: $market) + [
            'product' => $product,
            'variants' => $product === null ? [] : array_column(json_decode($product->variation ?? '[]', true) ?: [], 'type'),
            'languages' => $request->languages(),
            'asked' => $request->asked(),
        ]);
    }

    public function frame(PayPlanPreviewRequest $request): Response
    {
        $market = $this->market(request: $request);
        $language = $request->language();
        $asked = $this->priceOf(request: $request, market: $market);

        return $this->inTheLanguage(request: $request, do: static fn (): Response => response(view('admin-views.payments.plans.frame', [
            'language' => $language['code'],
            'direction' => $language['direction'] ?? 'ltr',
            'ask' => route('admin.payments.plans.preview.answer', $request->asked()),
            'hasAPrice' => $asked !== null,
        ])->render()));
    }

    public function answer(PayPlanPreviewRequest $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $draft = $this->desk->draft(market: $market);

        return $this->inTheLanguage(request: $request, do: fn (): JsonResponse => $this->in(market: $market, do: function () use ($request, $market, $draft): JsonResponse {
            $asked = $this->priceOf(request: $request, market: $market);

            return response()->json(data: $this->drawn->of(shown: $asked === null ? null : $this->plans->under(
                asked: $asked,
                only: $request->validated('provider'),
                instead: $request->validated('of') === 'in_force' ? null : $draft->content,
            )), headers: ['Cache-Control' => 'no-store, private']);
        }));
    }

    private function priceOf(PayPlanPreviewRequest $request, MarketCard $market): ?PriceAsked
    {
        if ($request->productId() === null) {
            return null;
        }

        $asked = $this->in(market: $market, do: fn (): ?PriceAsked => $this->prices->ofAProduct(
            productId: $request->productId(), chosen: $request->chosen(), channel: PaymentChannel::WEB, shoppingIn: $market->currency,
        ));

        return $asked === null ? null : $this->prices->tried(asked: $asked, unitPrice: $request->validated('sale_price'), quantity: $request->quantity(), place: $request->place());
    }

    private function in(MarketCard $market, Closure $do): mixed
    {
        return StorefrontResolver::fromConfig()->context(explicitChoice: $market->key)->serve($do);
    }

    private function inTheLanguage(PayPlanPreviewRequest $request, Closure $do): mixed
    {
        $language = $request->language();
        $before = session('direction');
        session()->put('direction', $language['direction'] ?? 'ltr');

        try {
            return $this->languages->write(language: $language['code'], callback: $do);
        } finally {
            $before === null ? session()->forget('direction') : session()->put('direction', $before);
        }
    }
}
