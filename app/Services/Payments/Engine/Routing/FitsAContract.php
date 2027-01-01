<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\ExclusionReason;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Abilities\GatewayAbilities;
use App\Services\Payments\Engine\Data\GatewayAbility;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Storefront\StorefrontCountry;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\Singleton;

/**
 * Whether the contract behind an account, and what was proved of its gateway, allow one payment. What a contract does not speak of it does not narrow; an
 * account without a contract written down is judged by its assignment alone, as it was before there was a place to write one.
 *
 * A contract of one country serves a shop in another only where three papers say so: the contract names the shop, the provider is proved to take orders
 * of that country from a merchant of the contract's, and the company that owns it sells there or may collect for the one that does. None of them is ever
 * worked out from an address, a language, a currency or a domain.
 */
#[Singleton]
final class FitsAContract
{
    public function __construct(private readonly GatewayAbilities $abilities, private readonly ShelvesOfTheGoods $shelves)
    {
    }

    public function whyNot(PaymentAccountAssignment $assignment, PaymentContext $context, GatewayDescription $gateway, WhatIsKnown $known): ?ExclusionReason
    {
        $account = $assignment->account;
        $terms = $account->contract();
        $countries = $assignment->orderCountriesOpen();

        return match (true) {
            !$account->isUnderContractAt($known->at) => ExclusionReason::CONTRACT_NOT_IN_FORCE,
            $this->isForeign(account: $account, context: $context) && !in_array($context->market, $terms->markets, true),
            $terms->markets !== [] && !in_array($context->market, $terms->markets, true) => ExclusionReason::MARKET_NOT_IN_CONTRACT,
            !$this->isMoneyOfTheContract(account: $account, context: $context) => ExclusionReason::CURRENCY_NOT_IN_CONTRACT,
            $countries !== null && !in_array($context->orderCountry(), $countries, true) => ExclusionReason::ORDER_COUNTRY,
            $context->site !== null && !$terms->covers(site: $context->site, isAnApp: $context->isInAnApp()) => ExclusionReason::SITE,
            !$this->mayCarry(assignment: $assignment, context: $context) => ExclusionReason::GOODS,
            default => $this->whyNotProved(assignment: $assignment, context: $context, gateway: $gateway, known: $known),
        };
    }

    public function whyNotOfThisAmount(PaymentAccountAssignment $assignment, PaymentContext $context, GatewayDescription $gateway, WhatIsKnown $known): ?ExclusionReason
    {
        $amount = BigDecimal::of($context->amount);
        $agreed = $assignment->account->agreed_currencies[$context->currency] ?? [];
        $proved = $this->abilityOf(account: $assignment->account, gateway: $gateway, known: $known)?->currencies[$context->currency] ?? [];
        $isUnder = static fn (?string $least): bool => $least !== null && $amount->isLessThan($least);
        $isOver = static fn (?string $greatest): bool => $greatest !== null && $amount->isGreaterThan($greatest);

        return match (true) {
            $isUnder($agreed['minimum'] ?? null), $isUnder($proved['least'] ?? null) => ExclusionReason::AMOUNT_BELOW,
            $isOver($agreed['maximum'] ?? null), $isOver($proved['greatest'] ?? null) => ExclusionReason::AMOUNT_ABOVE,
            default => null,
        };
    }

    /** What was proved of the gateway for the merchant of this account; where the merchant works is said by a person and never guessed. */
    public function abilityOf(PaymentGatewayAccount $account, GatewayDescription $gateway, WhatIsKnown $known): ?GatewayAbility
    {
        $country = $account->merchant_country ?? $account->contract_country;

        return $country === null ? null : $known->abilityOf(gateway: $gateway->key, country: $country, region: $gateway->regions === [] ? null : $account->region);
    }

    /** @return list<string>|null the provider's products all three open, empty where none of them names any, null where they have none in common */
    public function products(PaymentAccountAssignment $assignment, ?GatewayAbility $ability): ?array
    {
        $open = null;
        foreach ([$assignment->products ?? [], $assignment->account->contract()->products, $ability?->products ?? []] as $named) {
            if ($named !== []) {
                $open = $open === null ? $named : array_values(array_intersect($open, $named));
            }
        }

        return $open === [] ? null : $open ?? [];
    }

    private function whyNotProved(PaymentAccountAssignment $assignment, PaymentContext $context, GatewayDescription $gateway, WhatIsKnown $known): ?ExclusionReason
    {
        $account = $assignment->account;
        $ability = $this->abilityOf(account: $account, gateway: $gateway, known: $known);
        if (!$gateway->provesItsCountries && !$this->isForeign(account: $account, context: $context)) {
            return $this->products(assignment: $assignment, ability: $ability) === null ? ExclusionReason::PRODUCT : null;
        }

        return match (true) {
            ($account->merchant_country ?? $account->contract_country) === null => ExclusionReason::REGION_UNKNOWN,
            $ability === null || !$ability->isProved() => ExclusionReason::NOT_PROVED,
            !$this->abilities->isSpoken(ability: $ability) => ExclusionReason::CONNECTOR_TOO_OLD,
            !in_array($context->orderCountry(), $ability->orderCountries, true) => ExclusionReason::ORDER_COUNTRY,
            !isset($ability->currencies[$context->currency]) => ExclusionReason::CURRENCY,
            !in_array($context->channel->value, $ability->channels, true) => ExclusionReason::CHANNEL,
            $this->products(assignment: $assignment, ability: $ability) === null => ExclusionReason::PRODUCT,
            default => null,
        };
    }

    private function isForeign(PaymentGatewayAccount $account, PaymentContext $context): bool
    {
        return $account->contract_country !== null && $account->contract_country !== StorefrontCountry::of($context->market);
    }

    private function isMoneyOfTheContract(PaymentGatewayAccount $account, PaymentContext $context): bool
    {
        $agreed = $account->agreed_currencies ?: [];
        $shown = $account->contract()->displayCurrencies;

        return ($agreed === [] || isset($agreed[$context->currency]))
            && ($shown === [] || $context->displayCurrency === null || in_array($context->displayCurrency, $shown, true));
    }

    /** Goods nobody named are not carried by a contract that leaves some out. */
    private function mayCarry(PaymentAccountAssignment $assignment, PaymentContext $context): bool
    {
        $closed = $assignment->closed_categories ?? [];
        if ($closed === [] || $context->goods === []) {
            return true;
        }
        $goods = $context->goods ?? ($context->order === null ? [] : $this->shelves->goodsOf(order: $context->order));
        $shelves = $goods === [] ? null : $this->shelves->of(products: $goods);

        return $shelves !== null && array_intersect($closed, $shelves) === [];
    }
}
