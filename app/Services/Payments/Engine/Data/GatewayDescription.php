<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;

/**
 * One gateway as every screen, list, test and connector reads it. The panel builds the form of an account from `fields`, so nothing one provider needs is
 * asked of another. `currencies` is what the provider says it takes in general and proves nothing of an account; null says it names no list.
 */
final readonly class GatewayDescription
{
    /**
     * @param list<string> $aliases older spellings that still answer
     * @param list<PaymentCapability> $capabilities
     * @param list<PaymentMethodKind> $methods
     * @param list<CredentialField> $fields
     * @param array<string, string> $regions region => host the server calls; empty where the provider has one
     * @param array<string, array{places: int, step: int, least?: string, greatest?: string}>|null $currencies `least` and `greatest` are amounts as text
     *     that the provider itself refuses to go under or over, whoever the merchant is
     * @param string $referenceScope 'gateway' where a reference is unique at the provider, 'merchant' where only inside one merchant
     * @param bool $fixesTheAmount the provider guarantees in writing that a payment read by the reference it gave is of the amount it was asked for, so an
     *     answer that names no amount still settles. False: such an answer waits for a person
     * @param bool $tellsOurReference the provider answers a payment with the reference we gave it, so whose payment it is can be proved. Only then may an
     *     account be shared with another shop
     * @param list<string> $protocols versions of the provider's interface the connector speaks, empty where there has only ever been one
     * @param bool $provesItsCountries a contract is chosen only where a proved {@see GatewayAbility} names the merchant's country and region, and the order's
     *     country, currency and channel; with none, nothing is offered
     * @param bool $asksForABranch a payment cannot be started without the code of a branch, which the account or the assignment names
     * @param list<string> $pageOpens ways, by {@see ChosenWay::name()}, that the provider's own page opens whatever it is asked. A shop that closes one of
     *     them cannot publish the page with the others, unless the provider set up an integration for it
     * @param list<string> $givesBackWhole ways whose money goes back whole or not at all
     * @param list<string> $givesNothingBack ways whose money does not go back through the gateway
     * @param string|null $onlyCurrency the one currency the provider deals in, where its answers name none. A promise with its official source: an answer
     *     without a currency is then money in this one, and in no other
     * @param list<string> $nobodyEnds ways whose number or request stays open at the provider until its own end, whoever asks
     * @param bool $namesNoCurrency its answers about money name no currency, so each waits for a person, unless the contract of the account says that the
     *     one currency it takes is meant
     */
    public function __construct(
        public string $key,
        public string $words,
        public GatewayStanding $standing,
        public array $aliases = [],
        public array $capabilities = [],
        public array $methods = [],
        public array $fields = [],
        public array $regions = [],
        public ?array $currencies = null,
        public string $referenceScope = 'merchant',
        public ?string $logo = null,
        public ?string $documentation = null,
        public ?string $limit = null,
        public bool $fixesTheAmount = false,
        public bool $tellsOurReference = false,
        public array $protocols = [],
        public bool $provesItsCountries = false,
        public bool $asksForABranch = false,
        public array $pageOpens = [],
        public array $givesBackWhole = [],
        public array $givesNothingBack = [],
        public ?string $onlyCurrency = null,
        public array $nobodyEnds = [],
        public bool $namesNoCurrency = false,
    ) {
    }

    public function can(PaymentCapability $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    /** @param list<string> $ways one of the lists above */
    public function isAmong(?ChosenWay $way, array $ways): bool
    {
        return $way !== null && array_intersect([$way->name(), $way->kind->value], $ways) !== [];
    }
}
