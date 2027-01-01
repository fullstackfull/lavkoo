<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\WhyThisAccount;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayOffer;
use App\Services\Marketplace\PaymentRoutingService;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Contracts\TriesSettings;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;
use App\Services\Payments\Engine\Data\RoutingExclusion;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsInForce;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\PaymentGatewayMode;
use App\Services\Storefront\StorefrontCountry;
use Closure;
use Illuminate\Support\Collection;

/**
 * The one choice (docs/payments/PROGRAM.md, rules 1, 2, 4 and 11). A gateway the new way governs is offered through one account or not at all; every other
 * one is offered as its settings always said, through whichever account they name. Nothing is remembered between two answers: what was published counts
 * from the next one, in every process.
 */
final class PaymentRouter implements RoutesPayments, TriesSettings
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
    ) {
    }

    public function governs(string $gateway, string $market): bool
    {
        return $this->governed->governs(gateway: $gateway, market: $market);
    }

    public function decide(PaymentContext $context): RoutingDecision
    {
        return $this->chooseBy(
            context: $context,
            version: $this->settings->number(),
            offers: $this->settings->offers(market: $context->market),
            assignments: fn (): Collection => $this->accounts->assignments(market: $context->market),
        );
    }

    public function decideWith(array $document, PaymentContext $context): RoutingDecision
    {
        $document = $this->documents->written(document: $document);

        return $this->chooseBy(
            context: $context,
            version: $this->settings->number(),
            offers: $this->documents->offersOf(document: $document, market: $context->market),
            assignments: fn (): Collection => $this->accounts->assignmentsAsWritten(document: $document, market: $context->market),
        );
    }

    /**
     * @param Collection<string, Collection<int, PaymentGatewayOffer>> $offers by gateway
     * @param Closure(): Collection<string, Collection<int, PaymentAccountAssignment>> $assignments by gateway, asked for only where one is governed
     */
    private function chooseBy(PaymentContext $context, int $version, Collection $offers, Closure $assignments): RoutingDecision
    {
        $governed = $this->governed->in(market: $context->market);
        // A gateway that was moved keeps the place it always had; one that never ran before comes after them.
        $ways = array_values(array_unique([...$this->oldWay->ways(context: $context), ...$governed]));
        $asked = $context->gateway === null ? null : $this->governed->keyOf(gateway: $context->gateway);
        $concerned = array_values(array_filter($ways, static fn (string $gateway): bool => $asked === null || $gateway === $asked));
        $stopped = $this->stops->standingIn(market: $context->market);
        $judged = $this->oldWay->inTheMarket(market: $context->market, ask: fn (): array => $this->rules->judge(
            gateways: array_values(array_filter($concerned, fn (string $way): bool => !$this->isTheShopsOwn(way: $way))),
            amount: $context->amount,
            country: $context->deliverTo ?? StorefrontCountry::of($context->market),
            storefront: $context->market,
            currency: $context->currency,
            channel: $context->channel->value,
        ));

        $rows = $offers;
        $offers = $excluded = [];
        $assignments = array_intersect($concerned, $governed) === [] ? collect() : $assignments();
        $known = $assignments->isEmpty() ? null : $this->accounts->known(context: $context, gateways: array_values(array_intersect($concerned, $governed)), at: now());
        foreach ($concerned as $gateway) {
            $isHidden = isset($judged['hidden'][$gateway]);
            $ofTheMarket = OffersOfAMarket::of(rows: $rows->get($gateway, collect()), context: $context);
            if (isset($stopped[$gateway])) {
                $excluded[] = new RoutingExclusion(gateway: $gateway, reason: ExclusionReason::STOPPED_BY_SAFETY, detail: $stopped[$gateway]);
            } elseif (!in_array($gateway, $governed, true)) {
                $why = $ofTheMarket->whySwitchedOff() ?? ($isHidden ? ExclusionReason::HIDDEN_BY_RULE : null);
                $why === null
                    ? $offers[] = $this->offerOfTheOldWay(gateway: $gateway, offers: $ofTheMarket)
                    : $excluded[] = new RoutingExclusion(gateway: $gateway, reason: $why);
            } else {
                $why = $this->whyNotAtAll(gateway: $gateway, offers: $ofTheMarket, isHidden: $isHidden, context: $context);
                if ($why !== null) {
                    $excluded[] = new RoutingExclusion(gateway: $gateway, reason: $why);
                    continue;
                }
                [$offer, $not] = $this->choose($this->connectors->describe($gateway), $ofTheMarket, $assignments->get($gateway, collect()), $known, $context);
                $offers = $offer === null ? $offers : [...$offers, $offer];
                $excluded = [...$excluded, ...$not];
            }
        }

        return new RoutingDecision(offers: $this->inOrder(offers: $offers, preferred: $judged['preferred']), excluded: $excluded, version: $version);
    }

    private function whyNotAtAll(string $gateway, OffersOfAMarket $offers, bool $isHidden, PaymentContext $context): ?ExclusionReason
    {
        return $offers->whyOff() ?? match (true) {
            $isHidden => ExclusionReason::HIDDEN_BY_RULE,
            !$this->canStart(gateway: $gateway) => ExclusionReason::NO_CONNECTOR,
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

    private function canStart(string $gateway): bool
    {
        $description = $this->connectors->describe($gateway);
        if ($description === null || !$description->standing->mayStartAPayment()) {
            return false;
        }

        if ($this->connectors->connector($gateway) !== null) {
            return $description->can(PaymentCapability::START);
        }

        // On a controller of its own it is governed only where that controller takes the money through the account it is handed, and not through the settings.
        return $description->standing === GatewayStanding::ADDON
            && $description->can(PaymentCapability::SEVERAL_ACCOUNTS)
            && isset(PaymentGatewayCatalog::startRoutes()[$gateway]);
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
        usort($fitting, static fn (PaymentAccountAssignment $one, PaymentAccountAssignment $other): int => AssignmentRank::compare(one: $one, other: $other));
        $winner = $fitting[0];
        $isAlone = !isset($fitting[1]) || AssignmentRank::compare(one: $winner, other: $fitting[1]) !== 0;
        foreach ($fitting as $place => $assignment) {
            if ($place === 0 && $isAlone) {
                continue;
            }
            $isAlike = !$isAlone && AssignmentRank::compare(one: $winner, other: $assignment) === 0;
            $excluded[] = $this->excluded(assignment: $assignment, reason: $isAlike ? ExclusionReason::TWO_ACCOUNTS_ALIKE : ExclusionReason::OUTRANKED);
        }

        return [$isAlone ? $this->offer(gateway: $gateway, offers: $offers, winner: $winner, next: $fitting[1] ?? null, known: $known) : null, $excluded];
    }

    private function offer(GatewayDescription $gateway, OffersOfAMarket $offers, PaymentAccountAssignment $winner, ?PaymentAccountAssignment $next, WhatIsKnown $known): RoutingOffer
    {
        $ability = $this->contracts->abilityOf(account: $winner->account, gateway: $gateway, known: $known);

        return new RoutingOffer(
            gateway: $gateway->key,
            accountId: $winner->account_id,
            assignmentId: $winner->id,
            position: $offers->position() ?? PHP_INT_MAX,
            isDefault: $offers->isDefault(),
            methods: $this->fits->methods(assignment: $winner, gateway: $gateway),
            because: AssignmentRank::why(winner: $winner, next: $next)->value,
            settlementCurrency: $winner->settlement_currency,
            names: $offers->names(),
            environment: $offers->environment(),
            products: $this->contracts->products(assignment: $winner, ability: $ability) ?? [],
            ability: $ability?->name(),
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
