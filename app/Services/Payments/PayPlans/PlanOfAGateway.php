<?php

namespace App\Services\Payments\PayPlans;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplEligibility;
use App\Services\Payments\Bnpl\Plans\GivesPlans;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\PayPlans\Data\PlanShown;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\Data\WhoLends;

/** What a company with a gateway of its own shows under one price, through the account that would take the money: its own calculator or widget, and else its table on paper. */
final readonly class PlanOfAGateway
{
    public function __construct(
        private PlansKeptAWhile $kept,
        private BnplEligibility $oldWay,
        private PlansOnPaper $papers,
        private PlanThatStands $check,
        private NameUnderAPrice $names,
    ) {
    }

    public function under(WhoLends $who, PriceAsked $asked, RoutingOffer $offer, ?GivesPlans $source, string $rules): ?PlanShown
    {
        $context = $asked->context;
        $name = $this->names->of(who: $who, given: $offer->names);
        $said = $source === null ? null : $this->saidBy(source: $source, asked: $asked, offer: $offer, rules: $rules);
        if ($said instanceof ProviderWidget) {
            return new PlanShown(who: $who, name: $name, widget: $said);
        }

        $plan = $said[0] ?? $this->papers->under(gateway: $who->key, market: $context->market, currency: $context->currency, amount: (string) $context->amount);

        return $plan !== null && $this->check->stands(plan: $plan, amount: (string) $context->amount, currency: $context->currency)
            ? new PlanShown(who: $who, name: $name, plans: [$plan])
            : null;
    }

    /** @return list<ProviderPlan>|ProviderWidget|null */
    private function saidBy(GivesPlans $source, PriceAsked $asked, RoutingOffer $offer, string $rules): array|ProviderWidget|null
    {
        $account = $offer->accountId === null
            ? $this->oldWay->accountOf(gateway: $offer->gateway, country: $asked->orderCountry)
            : PaymentGatewayAccount::query()->find($offer->accountId);

        return $account === null ? null : $this->kept->of(
            name: $offer->gateway,
            account: $account,
            asked: $asked,
            rules: $rules,
            isOverTheNetwork: $source->asksTheProvider(),
            ask: static function (PriceShown $price) use ($source): array|ProviderWidget|null {
                $said = $source->under($price);

                return $said instanceof ProviderPlan ? [$said] : $said;
            },
        );
    }
}
