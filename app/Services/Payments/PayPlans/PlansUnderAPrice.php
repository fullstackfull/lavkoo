<?php

namespace App\Services\Payments\PayPlans;

use App\Enums\Payments\ExclusionReason;
use App\Services\Payments\Bnpl\Plans\DemandsItsWidget;
use App\Services\Payments\Bnpl\Plans\GivesPlans;
use App\Services\Payments\Bnpl\Plans\PlanSources;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\WidgetDemand;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingExclusion;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Data\PlanShown;
use App\Services\Payments\PayPlans\Data\PlansShown;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\Data\WhoLends;

/**
 * The one answer to "what may be paid later under this price". The website, the app and the preview of the panel all ask here, and who is eligible is the choice
 * of the engine that also offers the ways to pay and starts a payment. It starts nothing and asks nobody about a customer.
 */
final readonly class PlansUnderAPrice
{
    public function __construct(
        private PlansInForce $inForce,
        private ListsWaysToPay $ways,
        private RoutesPayments $routes,
        private PlanSources $sources,
        private PlanOfAGateway $plans,
        private PlansOfALender $lenders,
        private WhatNarrows $narrows,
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
     * @param string|null $only the one company whose provider is asked now; null answers what is known without asking and names the others as waited for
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

        $list = $this->ways->list($asked->context);
        $rules = "{$published->number}.{$list->version}";
        $plans = $waiting = $order = $companies = [];
        foreach ($wanted as $key) {
            $who = WhoLends::called(key: $key);
            if (in_array($who->company(), $companies, true)) {
                continue;
            }

            $isFree = $this->narrows->allows(settings: $settings, gateway: $key, amount: (string) $asked->context->amount, goods: $asked->goods);
            [$isWaitedFor, $one] = $who->way === null
                ? $this->ofAGateway(who: $who, asked: $asked, list: $list, isFree: $isFree, mayAsk: $only !== null, rules: $rules)
                : $this->ofALender(who: $who, asked: $asked, list: $list, isFree: $isFree, mayAsk: $only !== null, rules: $rules);
            if (!$isWaitedFor && $one === null) {
                continue;
            }

            $companies[] = $who->company();
            $order[] = $key;
            $isWaitedFor ? $waiting[] = $key : $plans[] = $one;
        }

        // A bank is no company that lends: the banks stand together, after the companies.
        $isABank = static fn (string $key): bool => WhoLends::called(key: $key)->isABank();
        [$banks, $lenders] = collect($order)->partition($isABank);

        return new PlansShown(asked: $asked, version: $published->number, plans: $plans, waiting: $waiting, order: [...$lenders, ...$banks]);
    }

    /** @return array{bool, ?PlanShown} whether its provider is asked by itself, and else what it shows */
    private function ofAGateway(WhoLends $who, PriceAsked $asked, RoutingDecision $list, bool $isFree, bool $mayAsk, string $rules): array
    {
        $source = $this->sources->of($who->key);
        $offer = self::named(decision: $list, name: $who->key);
        $isFree = $isFree && $offer !== null;
        // A widget a contract demands is not taken away by a limit of a payment, and a figure is never shown beyond one.
        $isDemanded = !$isFree && $this->demandOf(source: $source, asked: $asked) !== null;
        $offer = $isDemanded ? $offer ?? $this->offerOfAnyAmount(name: $who->key, asked: $asked) : $offer;
        if ($offer === null || (!$isFree && !$isDemanded)) {
            return [false, null];
        }
        if (!$mayAsk && $source?->asksTheProvider() === true) {
            return [true, null];
        }

        $shown = $this->plans->under(who: $who, asked: $asked, offer: $offer, source: $source, rules: $rules);

        return [false, $isFree || $shown?->widget !== null ? $shown : null];
    }

    /** @return array{bool, ?PlanShown} */
    private function ofALender(WhoLends $who, PriceAsked $asked, RoutingDecision $list, bool $isFree, bool $mayAsk, string $rules): array
    {
        $first = $isFree ? self::named(decision: $list, name: $who->key) : null;
        if ($first === null) {
            return [false, null];
        }

        $isCarriedByOthers = collect($list->excluded)->contains(static fn (RoutingExclusion $one): bool => $one->way === $who->key && $one->reason === ExclusionReason::OUTRANKED);
        $offers = $isCarriedByOthers ? $this->routes->decide($asked->context->by(way: $who->way))->offers : [$first];
        $offers = array_values(array_filter($offers, static fn (RoutingOffer $one): bool => $one->isShown));
        if (!$mayAsk && collect($offers)->contains(fn (RoutingOffer $one): bool => $this->lenders->asksTheProvider(gateway: $one->gateway))) {
            return [true, null];
        }

        return [false, $offers === [] ? null : $this->lenders->under(who: $who, asked: $asked, offers: $offers, rules: $rules)];
    }

    private function demandOf(?GivesPlans $source, PriceAsked $asked): ?WidgetDemand
    {
        $demand = $source instanceof DemandsItsWidget ? $source->demandedIn(market: $asked->context->market) : null;

        return $demand?->isFor(place: $asked->place) === true ? $demand : null;
    }

    /** The account that takes this gateway's payments here, whatever the amount: null again where the gateway is off or has none. */
    private function offerOfAnyAmount(string $name, PriceAsked $asked): ?RoutingOffer
    {
        $context = $asked->context;

        return self::named(name: $name, decision: $this->ways->list(new PaymentContext(
            market: $context->market,
            company: $context->company,
            currency: $context->currency,
            amount: null,
            channel: $context->channel,
            deliverTo: $context->deliverTo,
        )));
    }

    private static function named(RoutingDecision $decision, string $name): ?RoutingOffer
    {
        return collect($decision->offers)->first(static fn (RoutingOffer $one): bool => $one->name() === $name);
    }
}
