<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\Plans\GivesPlansOfAWay;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Engine\Contracts\AsksAboutPlans;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\PayPlans\Data\PlansShown;
use App\Services\Payments\PayPlans\Data\PriceAsked;
use App\Services\Payments\PayPlans\Data\WhoLends;
use App\Services\Payments\PayPlans\PlansInWords;
use App\Services\Payments\PayPlans\PlansOfALender;
use App\Services\Storefront\AppLanguageCode;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Tag;

/**
 * The plans a customer may choose between before they pay with a company or a bank that lends. Only a plan the engine would start with now is among them: the
 * provider has numbered it, its account can be asked whether it still stands, and the shop has left it on. Where there is none, nothing is said here and the
 * customer finds the plans on the page of the provider.
 */
final readonly class PlansToChoose
{
    private const PAID_IN_PARTS = [PaymentMethodKind::PAY_LATER, PaymentMethodKind::BANK_INSTALMENTS];

    /** @param iterable<GivesPlansOfAWay> $sources */
    public function __construct(
        #[Tag('payments.way_plans')] private iterable $sources,
        private PaymentConnectors $connectors,
        private RoutesPayments $routes,
        private PlansOfALender $lenders,
        private PlansInWords $words,
    ) {
    }

    /** Whether it is worth asking: nobody is asked here, and the answer may still be that there are none. */
    public function mayExistFor(?ChosenWay $way): bool
    {
        return $way !== null && in_array($way->kind, self::PAID_IN_PARTS, true)
            && collect($this->sources)->contains(fn (GivesPlansOfAWay $source): bool => $this->canBeAskedAgain(gateway: $source->gateway()));
    }

    /**
     * @param bool $withTheSign as the sums beside it on the website; the app names the currency by its code
     * @return list<array<string, mixed>> as {@see PlansInWords} writes a plan; `chosen_by` is what the start of the payment is told
     */
    public function of(OfferedWays $offered, string $key, bool $withTheSign): array
    {
        $way = $offered->named($key)?->way;
        if (!$this->mayExistFor(way: $way)) {
            return [];
        }

        $context = $offered->context;
        $offers = array_values(array_filter($this->routes->decide($context->by(way: $way))->offers, fn (RoutingOffer $offer): bool => $this->canBeAskedAgain(gateway: $offer->gateway)));
        $who = WhoLends::called(key: $key);
        if ($offers === [] || $who->way === null) {
            return [];
        }

        $asked = new PriceAsked(
            context: $context,
            orderCountry: $context->deliverTo ?? StorefrontResolver::fromConfig()->countryOf(storefront: $context->market),
            language: AppLanguageCode::of(getDefaultLanguage()),
            place: PriceShown::CART,
            goods: [],
        );
        $shown = $this->lenders->under(who: $who, asked: $asked, offers: $offers, rules: "checkout.{$offered->version}");
        $written = $shown === null ? [] : $this->words->of(
            shown: new PlansShown(asked: $asked, version: $offered->version, plans: [$shown], waiting: [], order: [$key]),
            withTheSign: $withTheSign,
        )['providers'][0]['plans'];

        return array_values(array_filter($written, fn (array $plan): bool => $plan['chosen_by'] !== null && $this->accountOf(context: $context, way: $way, plan: $plan['chosen_by']) !== null));
    }

    /** The account that gave the plan out for this very payment and may still start with it; null where none did. */
    public function accountOf(PaymentContext $context, ChosenWay $way, string $plan): ?RoutingOffer
    {
        $withThePlan = ChosenWay::named(said: ['kind' => $way->kind->value, 'programme' => $way->programme, 'plan' => $plan]);

        return $withThePlan === null ? null : $this->routes->decide($context->by(way: $withThePlan))->offers[0] ?? null;
    }

    private function canBeAskedAgain(string $gateway): bool
    {
        return $this->connectors->connector($gateway) instanceof AsksAboutPlans;
    }
}
