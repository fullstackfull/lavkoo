<?php

namespace App\Services\Payments\PayPlans;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\Plans\GivesPlansOfAWay;
use App\Services\Payments\Bnpl\Plans\PlansOfAWay;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProgrammeAt;
use App\Services\Payments\Bnpl\Plans\ProgrammeRegister;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Bnpl\Plans\WayShown;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\PayPlans\Data\PlanShown;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\Data\WhoLends;
use Illuminate\Container\Attributes\Tag;

/**
 * What a company or a bank that other gateways carry shows under one price. Every account that carries it is asked; what they promise alike stands once, from
 * the account that comes first, and what differs stays with the account that gave it out.
 */
final readonly class PlansOfALender
{
    /** @param iterable<GivesPlansOfAWay> $sources */
    public function __construct(
        #[Tag('payments.way_plans')] private iterable $sources,
        private PlansOfAWay $ways,
        private ProgrammeRegister $programmes,
        private PlansKeptAWhile $kept,
        private PlansOnPaper $papers,
        private PlanThatStands $check,
        private NameUnderAPrice $names,
    ) {
    }

    /** @return list<string> the gateways that carry others and lend nothing themselves */
    public function carriers(): array
    {
        return array_values(array_unique([...array_map(static fn (ProgrammeAt $row): string => $row->gateway, $this->programmes->all()), ...array_keys($this->sourcesByGateway())]));
    }

    public function asksTheProvider(string $gateway): bool
    {
        return ($this->sourcesByGateway()[$gateway] ?? null)?->asksTheProvider() === true;
    }

    /** @param list<RoutingOffer> $offers of this one lender, the account that carries it first comes first */
    public function under(WhoLends $who, PriceAsked $asked, array $offers, string $rules): ?PlanShown
    {
        $context = $asked->context;
        $stands = fn (?ProviderPlan $plan): bool => $plan !== null && $this->check->stands(plan: $plan, amount: (string) $context->amount, currency: $context->currency);
        $shown = array_values(array_filter(array_map(fn (RoutingOffer $offer): ?WayShown => $this->at(who: $who, asked: $asked, offer: $offer, rules: $rules), $offers)));
        $shown = $this->ways->eachOnce(shown: $shown)[$who->key] ?? [];
        $plans = array_values(array_filter(array_merge(...array_map(static fn (WayShown $one): array => $one->plans, $shown)), $stands));
        $widget = collect($shown)->map(static fn (WayShown $one): ?ProviderWidget => $one->widget)->first(static fn (?ProviderWidget $one): bool => $one !== null);
        if ($plans === [] && $widget === null) {
            $paper = $this->papers->under(gateway: $who->key, market: $context->market, currency: $context->currency, amount: (string) $context->amount);
            $plans = $stands($paper) ? [$paper] : [];
        }

        $isSeenWhenPaying = collect($shown)->contains(static fn (WayShown $one): bool => $one->isSeenOnlyWhenPaying());

        return $plans !== [] || $widget !== null || $isSeenWhenPaying ? new PlanShown(who: $who, name: $this->names->of(who: $who), plans: $plans, widget: $widget) : null;
    }

    private function at(WhoLends $who, PriceAsked $asked, RoutingOffer $offer, string $rules): ?WayShown
    {
        $account = $offer->accountId === null ? null : PaymentGatewayAccount::query()->find($offer->accountId);
        if ($account === null) {
            return null;
        }

        $said = $this->kept->of(
            name: $who->key,
            account: $account,
            asked: $asked,
            rules: $rules,
            isOverTheNetwork: $this->asksTheProvider(gateway: $offer->gateway),
            ask: function (PriceShown $price) use ($who): array|ProviderWidget|null {
                $shown = $this->ways->under(price: $price, way: $who->way);

                return $shown === null ? null : $shown->widget ?? $shown->plans;
            },
        );

        return $said === null ? null : new WayShown(
            gateway: $offer->gateway,
            accountId: $account->id,
            way: $who->way,
            plans: is_array($said) ? $said : [],
            widget: $said instanceof ProviderWidget ? $said : null,
        );
    }

    /** @return array<string, GivesPlansOfAWay> */
    private function sourcesByGateway(): array
    {
        $byGateway = [];
        foreach ($this->sources as $source) {
            $byGateway[$source->gateway()] = $source;
        }

        return $byGateway;
    }
}
