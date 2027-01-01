<?php

namespace App\Services\Payments\PayPlans;

use App\Services\Payments\Bnpl\Plans\DemandsItsWidget;
use App\Services\Payments\Bnpl\Plans\GivesPlans;
use App\Services\Payments\Bnpl\Plans\PlanSources;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Bnpl\Plans\WidgetDemand;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Data\PlanShown;
use App\Services\Payments\PayPlans\Data\PlansShown;
use App\Services\Payments\PayPlans\Data\PriceAsked;

/**
 * The one answer to "what may be paid later under this price". The website, the app and the preview of the panel all ask here, and who is eligible is the choice
 * of the engine that also offers the ways to pay and starts a payment. It starts nothing and asks nobody about a customer.
 */
final readonly class PlansUnderAPrice
{
    public function __construct(
        private PlansInForce $inForce,
        private RoutesPayments $routes,
        private PlanSources $sources,
        private PlanOfAGateway $plans,
        private WhatNarrows $narrows,
        private NameUnderAPrice $names,
        private WhoSells $sellers,
    ) {
    }

    /** Whether this shop shows plans here at all. A page that gets no for an answer is the page it was before. */
    public function mayStandAt(string $place): bool
    {
        return $this->inForce->of(market: $this->sellers->marketServed())->content->showsAnythingAt(place: $place);
    }

    /** @return array{pay_plans?: array{product: bool, cart: bool}} where an app may ask for plans; absent in a shop that shows none, and then an app asks for nothing */
    public function toldToTheApps(): array
    {
        $places = ['product' => $this->mayStandAt(place: PriceShown::PRODUCT), 'cart' => $this->mayStandAt(place: PriceShown::CART)];

        return in_array(true, $places, true) ? ['pay_plans' => $places] : [];
    }

    /**
     * @param string|null $only the one gateway whose provider is asked now; null answers what is known without asking and names the others as waited for
     * @param PlanSettings|null $instead settings that are not published yet, for the preview
     */
    public function under(PriceAsked $asked, ?string $only = null, ?PlanSettings $instead = null): PlansShown
    {
        $published = $this->inForce->of(market: $asked->context->market);
        $settings = $instead ?? $published->content;
        $wanted = array_values(array_filter($settings->shownAt(place: $asked->place), static fn (string $gateway): bool => $only === null || $gateway === $only));
        if ($wanted === []) {
            return new PlansShown(asked: $asked, version: $published->number, plans: [], waiting: [], order: []);
        }

        $decision = $this->routes->decide($asked->context);
        $plans = $waiting = $order = [];
        foreach ($wanted as $gateway) {
            $source = $this->sources->of($gateway);
            $offer = $decision->offerOf($gateway);
            $isFree = $offer !== null && $this->narrows->allows(settings: $settings, gateway: $gateway, amount: (string) $asked->context->amount, goods: $asked->goods);
            // A widget a contract demands is not taken away by a limit of a payment, and a figure is never shown beyond one.
            $isDemanded = !$isFree && $this->demandOf(source: $source, asked: $asked) !== null;
            $offer = $isDemanded ? $this->offerOfAnyAmount(gateway: $gateway, asked: $asked, decision: $decision) : $offer;
            if ($offer === null || (!$isFree && !$isDemanded)) {
                continue;
            }

            if ($only === null && $source?->asksTheProvider() === true) {
                $waiting[] = $order[] = $gateway;
                continue;
            }

            $what = $this->plans->under(asked: $asked, offer: $offer, source: $source, version: $published->number);
            if ($what !== null && ($isFree || $what instanceof ProviderWidget)) {
                $plans[] = new PlanShown(gateway: $gateway, name: $this->names->of(gateway: $gateway, given: $offer->names), what: $what);
                $order[] = $gateway;
            }
        }

        return new PlansShown(asked: $asked, version: $published->number, plans: $plans, waiting: $waiting, order: $order);
    }

    private function demandOf(?GivesPlans $source, PriceAsked $asked): ?WidgetDemand
    {
        $demand = $source instanceof DemandsItsWidget ? $source->demandedIn(market: $asked->context->market) : null;

        return $demand?->isFor(place: $asked->place) === true ? $demand : null;
    }

    /** The account that takes this gateway's payments here, whatever the amount: null again where the gateway is off or has none. */
    private function offerOfAnyAmount(string $gateway, PriceAsked $asked, RoutingDecision $decision): ?RoutingOffer
    {
        $context = $asked->context;

        return $decision->offerOf($gateway) ?? $this->routes->decide(new PaymentContext(
            market: $context->market,
            company: $context->company,
            currency: $context->currency,
            amount: null,
            channel: $context->channel,
            deliverTo: $context->deliverTo,
        ))->offerOf($gateway);
    }
}
