<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\WhyThisAccount;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentWayPlace;
use App\Services\Marketplace\PaymentRoutingService;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Contracts\TriesSettings;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingExclusion;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsInForce;
use App\Services\Payments\PaymentGatewayMode;
use App\Services\Storefront\StorefrontCountry;
use Closure;
use Illuminate\Support\Collection;

/**
 * The one choice (docs/payments/PROGRAM.md, rules 1, 2, 4 and 11). A gateway the new way governs is offered through one account or not at all; every other
 * one is offered as its settings always said, through whichever account they name. Nothing is remembered between two answers: what was published counts
 * from the next one, in every process.
 */
final class PaymentRouter implements ListsWaysToPay, RoutesPayments, TriesSettings
{
    public function __construct(
        private readonly PaymentConnectors $connectors,
        private readonly GovernedMarkets $governed,
        private readonly GatewayStops $stops,
        private readonly SettingsInForce $settings,
        private readonly SettingsDocument $documents,
        private readonly AccountsOfAMarket $accounts,
        private readonly FitsAnAccount $fits,
        private readonly FitsAContract $contracts,
        private readonly OldWay $oldWay,
        private readonly PaymentRoutingService $rules,
        private readonly PaymentGatewayMode $modes,
        private readonly WhatCanStart $starts,
        private readonly FitsAWay $ways,
        private readonly WhatNobodyCanEnd $nobodyEnds,
    ) {
    }

    public function governs(string $gateway, string $market): bool
    {
        return $this->governed->governs(gateway: $gateway, market: $market);
    }

    public function decide(PaymentContext $context): RoutingDecision
    {
        return $this->decided(seen: $this->look(context: $context), context: $context);
    }

    public function decideWith(array $document, PaymentContext $context): RoutingDecision
    {
        return $this->decided(seen: $this->lookWith(document: $this->documents->written(document: $document), context: $context), context: $context);
    }

    public function list(PaymentContext $context): RoutingDecision
    {
        return $this->listed(seen: $this->look(context: $context), context: $context, places: fn (): Collection => $this->settings->places(market: $context->market));
    }

    public function listWith(array $document, PaymentContext $context): RoutingDecision
    {
        $document = $this->documents->written(document: $document);

        return $this->listed(
            seen: $this->lookWith(document: $document, context: $context),
            context: $context,
            places: fn (): Collection => $this->documents->placesOf(document: $document, market: $context->market),
        );
    }

    public function find(PaymentContext $context, string $name): ?RoutingOffer
    {
        foreach ($this->list(context: $context->by(way: null))->offers as $offer) {
            if ($offer->name() === $name) {
                return $offer;
            }
        }

        return null;
    }

    private function look(PaymentContext $context): MarketAsSeen
    {
        return $this->seen(
            context: $context,
            offers: $this->settings->offers(market: $context->market),
            assignments: fn (): Collection => $this->accounts->assignments(market: $context->market),
            ways: null,
        );
    }

    /** @param array<string, mixed> $document written */
    private function lookWith(array $document, PaymentContext $context): MarketAsSeen
    {
        return $this->seen(
            context: $context,
            offers: $this->documents->offersOf(document: $document, market: $context->market),
            assignments: fn (): Collection => $this->accounts->assignmentsAsWritten(document: $document, market: $context->market),
            ways: fn (): Collection => $this->documents->waysOf(document: $document, market: $context->market),
        );
    }

    /**
     * @param Collection<string, Collection<int, PaymentGatewayOffer>> $offers by gateway
     * @param Closure(): Collection<string, Collection<int, PaymentAccountAssignment>> $assignments by gateway, asked for only where one is governed
     * @param Closure(): Collection<int, PaymentAccountWay>|null $ways null for those in force
     */
    private function seen(PaymentContext $context, Collection $offers, Closure $assignments, ?Closure $ways): MarketAsSeen
    {
        $governed = $this->governed->in(market: $context->market);
        // A gateway that was moved keeps the place it always had; one that never ran before comes after them.
        $all = array_values(array_unique([...$this->oldWay->ways(context: $context), ...$governed]));
        $asked = $context->gateway === null ? null : $this->governed->keyOf(gateway: $context->gateway);
        $concerned = array_values(array_filter($all, static fn (string $gateway): bool => $asked === null || $gateway === $asked));
        $judged = $this->oldWay->inTheMarket(market: $context->market, ask: fn (): array => $this->rules->judge(
            gateways: array_values(array_filter($concerned, fn (string $way): bool => !$this->isTheShopsOwn(way: $way))),
            amount: $context->amount,
            country: $context->deliverTo ?? StorefrontCountry::of($context->market),
            storefront: $context->market,
            currency: $context->currency,
            channel: $context->channel->value,
        ));
        $ours = array_values(array_intersect($concerned, $governed));
        $assignments = $ours === [] ? collect() : $assignments();

        return new MarketAsSeen(
            version: $this->settings->number(),
            concerned: $concerned,
            governed: $governed,
            stopped: $this->stops->standingIn(market: $context->market),
            judged: $judged,
            offers: $offers,
            assignments: $assignments,
            known: $assignments->isEmpty() ? null : $this->accounts->known(context: $context, gateways: $ours, at: now(), ways: $ways),
        );
    }

    private function decided(MarketAsSeen $seen, PaymentContext $context): RoutingDecision
    {
        [$offers, $excluded] = $this->judge(seen: $seen, context: $context, gateways: $seen->concerned);
        if ($context->way !== null) {
            usort($offers, static fn (RoutingOffer $one, RoutingOffer $other): int => $one->carriesAt <=> $other->carriesAt);
        }

        return new RoutingDecision(offers: $this->inOrder(offers: $offers, preferred: $context->way === null ? $seen->judged['preferred'] : []), excluded: $excluded, version: $seen->version);
    }

    /**
     * Two orders that have nothing to do with each other: which account carries a way first decides who takes the money, and the places decide where the
     * customer finds it.
     *
     * @param Closure(): Collection<int, PaymentWayPlace> $places
     */
    private function listed(MarketAsSeen $seen, PaymentContext $context, Closure $places): RoutingDecision
    {
        $divided = $seen->divided();
        if ($divided === []) {
            return $this->decided(seen: $seen, context: $context);
        }
        [$offers, $excluded] = $this->judge(seen: $seen, context: $context, gateways: array_values(array_diff($seen->concerned, $divided)));
        $places = MarketAsSeen::placesByName(places: $places());
        foreach ($seen->waysOf(gateways: $divided) as $name => $way) {
            // A page of a provider is its own, whoever else has one; any other way is one way, whoever carries it.
            foreach ($way->kind === PaymentMethodKind::HOSTED_PAGE ? array_chunk($divided, 1) : [$divided] as $carriers) {
                [$carried, $not] = $this->judge(seen: $seen, context: $context->by(way: $way), gateways: $carriers);
                usort($carried, static fn (RoutingOffer $one, RoutingOffer $other): int => $one->carriesAt <=> $other->carriesAt);
                foreach ($carried as $place => $offer) {
                    $place === 0
                        ? $offers[] = $offer->inAList(position: $places[$name] ?? $offer->position, isBeforeOthers: isset($carried[1]))
                        : $not[] = new RoutingExclusion(gateway: $offer->gateway, reason: ExclusionReason::OUTRANKED, accountId: $offer->accountId, assignmentId: $offer->assignmentId);
                }
                $excluded = [...$excluded, ...array_map(static fn (RoutingExclusion $one): RoutingExclusion => $one->of(way: $name), $not)];
            }
        }
        $always = array_flip($seen->concerned);
        usort($offers, static fn (RoutingOffer $one, RoutingOffer $other): int => $always[$one->gateway] <=> $always[$other->gateway]);

        return new RoutingDecision(offers: $this->inOrder(offers: $offers, preferred: $seen->judged['preferred']), excluded: $excluded, version: $seen->version);
    }

    /** @param list<string> $gateways @return array{list<RoutingOffer>, list<RoutingExclusion>} in the order the gateways always had */
    private function judge(MarketAsSeen $seen, PaymentContext $context, array $gateways): array
    {
        $offers = $excluded = [];
        foreach ($gateways as $gateway) {
            $isHidden = isset($seen->judged['hidden'][$gateway]);
            $ofTheMarket = OffersOfAMarket::of(rows: $seen->offers->get($gateway, collect()), context: $context);
            $isGoverned = in_array($gateway, $seen->governed, true);
            $why = match (true) {
                isset($seen->stopped[$gateway]) => ExclusionReason::STOPPED_BY_SAFETY,
                $isGoverned => $this->whyNotAtAll(gateway: $gateway, offers: $ofTheMarket, isHidden: $isHidden, context: $context),
                default => $ofTheMarket->whySwitchedOff() ?? ($isHidden ? ExclusionReason::HIDDEN_BY_RULE : null) ?? ($context->way === null ? null : ExclusionReason::METHOD),
            };
            if ($why !== null) {
                $excluded[] = new RoutingExclusion(gateway: $gateway, reason: $why, detail: $seen->stopped[$gateway] ?? null);
            } elseif (!$isGoverned) {
                $offers[] = $this->offerOfTheOldWay(gateway: $gateway, offers: $ofTheMarket);
            } else {
                [$offer, $not] = $this->choose($this->connectors->describe($gateway), $ofTheMarket, $seen->assignments->get($gateway, collect()), $seen->known, $context);
                $offers = $offer === null ? $offers : [...$offers, $offer];
                $excluded = [...$excluded, ...$not];
            }
        }

        return [$offers, $excluded];
    }

    private function whyNotAtAll(string $gateway, OffersOfAMarket $offers, bool $isHidden, PaymentContext $context): ?ExclusionReason
    {
        return $offers->whyOff() ?? match (true) {
            $isHidden => ExclusionReason::HIDDEN_BY_RULE,
            !$this->starts->canStart(gateway: $gateway) => ExclusionReason::NO_CONNECTOR,
            $context->company === null => ExclusionReason::NO_SELLING_COMPANY,
            default => null,
        };
    }

    /** Cash, the wallet and a transfer by hand: no routing rule speaks of them, as none ever did. */
    private function isTheShopsOwn(string $way): bool
    {
        return TheShopsOwnWays::kindOf($this->connectors->describe($way)) !== null;
    }

    private function standsBeforeTheGateways(string $way): bool
    {
        return in_array(TheShopsOwnWays::kindOf($this->connectors->describe($way)), [PaymentMethodKind::CASH_ON_DELIVERY, PaymentMethodKind::SHOP_WALLET], true);
    }

    /**
     * One account, or none. Two that are equally close are both set aside and the gateway is not offered through a third: which of them was meant is for a
     * person to say.
     *
     * @param Collection<int, PaymentAccountAssignment> $assignments
     * @return array{?RoutingOffer, list<RoutingExclusion>}
     */
    private function choose(GatewayDescription $gateway, OffersOfAMarket $offers, Collection $assignments, ?WhatIsKnown $known, PaymentContext $context): array
    {
        if ($assignments->isEmpty()) {
            return [null, [new RoutingExclusion(gateway: $gateway->key, reason: ExclusionReason::NO_ASSIGNMENT)]];
        }
        $excluded = $fitting = [];
        foreach ($assignments as $assignment) {
            $why = $this->fits->whyNot($assignment, $context, $gateway, $offers->environment(), $known);
            if ($why === null) {
                $fitting[] = $assignment;
            } else {
                $excluded[] = $this->excluded(assignment: $assignment, reason: $why);
            }
        }
        if ($fitting === []) {
            return [null, $excluded];
        }
        $carriesAt = static fn (PaymentAccountAssignment $one): int => $context->way === null ? 0 : $known->waysOf(assignment: $one)->priorityOf(way: $context->way);
        $compare = static fn (PaymentAccountAssignment $one, PaymentAccountAssignment $other): int => $carriesAt($one) <=> $carriesAt($other) ?: AssignmentRank::compare(one: $one, other: $other);
        usort($fitting, $compare);
        $winner = $fitting[0];
        $isAlone = !isset($fitting[1]) || $compare($winner, $fitting[1]) !== 0;
        foreach ($fitting as $place => $assignment) {
            if ($place === 0 && $isAlone) {
                continue;
            }
            $isAlike = !$isAlone && $compare($winner, $assignment) === 0;
            $excluded[] = $this->excluded(assignment: $assignment, reason: $isAlike ? ExclusionReason::TWO_ACCOUNTS_ALIKE : ExclusionReason::OUTRANKED);
        }

        if (!$isAlone) {
            return [null, $excluded];
        }
        $isFirstByItsWay = isset($fitting[1]) && $carriesAt($winner) !== $carriesAt($fitting[1]);
        $because = $isFirstByItsWay ? WhyThisAccount::SMALLER_PRIORITY : AssignmentRank::why(winner: $winner, next: $fitting[1] ?? null);

        return [$this->offer(gateway: $gateway, offers: $offers, winner: $winner, because: $because, known: $known, context: $context), $excluded];
    }

    private function offer(GatewayDescription $gateway, OffersOfAMarket $offers, PaymentAccountAssignment $winner, WhyThisAccount $because, WhatIsKnown $known, PaymentContext $context): RoutingOffer
    {
        $open = $this->fits->methods(assignment: $winner, gateway: $gateway);
        $way = $this->ways->asCarried(assignment: $winner, context: $context, open: $open, known: $known);
        $ways = $known->waysOf(assignment: $winner);
        $ability = $this->contracts->abilityOf(account: $winner->account, gateway: $gateway, known: $known);

        return new RoutingOffer(
            gateway: $gateway->key,
            accountId: $winner->account_id,
            assignmentId: $winner->id,
            position: $offers->position() ?? PHP_INT_MAX,
            isDefault: $offers->isDefault(),
            methods: $open,
            because: $because->value,
            settlementCurrency: $winner->settlement_currency,
            names: $offers->names(),
            environment: $offers->environment(),
            products: $this->contracts->products(assignment: $winner, ability: $ability) ?? [],
            ability: $ability?->name(),
            way: $way,
            asksForAWay: $way === null && $ways->isDivided(),
            isShown: $way === null || $ways->isShown(way: $way),
            carriesAt: $way === null ? WaysOfAnAssignment::PRIORITY : $ways->priorityOf(way: $way),
            staysOpen: $this->nobodyEnds->is(gateway: $gateway->key, way: $way ?? (count($open) === 1 ? new ChosenWay(kind: $open[0]) : null)),
        );
    }

    /** Its account and its mode are those its own settings name, whatever a row says. */
    private function offerOfTheOldWay(string $gateway, OffersOfAMarket $offers): RoutingOffer
    {
        return new RoutingOffer(
            gateway: $gateway,
            accountId: null,
            assignmentId: null,
            position: $offers->position() ?? PHP_INT_MAX,
            isDefault: $offers->isDefault(),
            methods: $this->connectors->describe($gateway)?->methods ?? [],
            because: WhyThisAccount::OLD_SETTINGS->value,
            names: $offers->names(),
            environment: $this->isTheShopsOwn(way: $gateway) ? null : $this->modes->of(gateway: $gateway),
        );
    }

    private function excluded(PaymentAccountAssignment $assignment, ExclusionReason $reason): RoutingExclusion
    {
        return new RoutingExclusion(gateway: $assignment->gateway, reason: $reason, accountId: $assignment->account_id, assignmentId: $assignment->id);
    }

    /**
     * What a rule prefers first, by its priority; then the places the owner gave; then the order they always had. Cash and the wallet stand before the
     * gateways, as they always did, until the owner gives them a place. Numbered from zero, with one default at most.
     *
     * @param list<RoutingOffer> $offers
     * @param array<string, int> $preferred
     * @return list<RoutingOffer>
     */
    private function inOrder(array $offers, array $preferred): array
    {
        $places = array_map(fn (RoutingOffer $offer): array => $offer->position === PHP_INT_MAX && $this->standsBeforeTheGateways(way: $offer->gateway)
            ? [PHP_INT_MIN, 0]
            : [$preferred[$offer->gateway] ?? PHP_INT_MAX, $offer->position], $offers);
        array_multisort(array_column($places, 0), array_column($places, 1), array_keys($offers), $offers);
        $isMarked = false;
        $numbered = [];
        foreach ($offers as $place => $offer) {
            $numbered[] = $offer->at(position: $place, isDefault: $offer->isDefault && !$isMarked);
            $isMarked = $isMarked || $offer->isDefault;
        }

        return $numbered;
    }
}
