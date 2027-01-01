<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\WhyThisAccount;

/** One gateway the customer is offered, with the one account that would take the money. Only `gateway`, names, logo, methods and `isDefault` leave the server. */
final readonly class RoutingOffer
{
    /**
     * @param list<PaymentMethodKind> $methods
     * @param int|null $accountId null for a gateway that still runs on its old settings, for a manual way and for the shop's own wallet
     * @param string $because the rule that won, in the words the preview shows: a value of {@see WhyThisAccount}
     * @param array<string, string> $names by language; empty where the owner gave none
     * @param list<string> $products of the provider that the contract opens, empty where nothing narrows them
     * @param string|null $ability which version of {@see GatewayAbility} proved it
     */
    public function __construct(
        public string $gateway,
        public ?int $accountId,
        public ?int $assignmentId,
        public int $position,
        public bool $isDefault,
        public array $methods,
        public string $because,
        public ?string $settlementCurrency = null,
        public array $names = [],
        public ?string $environment = null,
        public array $products = [],
        public ?string $ability = null,
    ) {
    }

    /** The same offer at the place it is shown in. */
    public function at(int $position, bool $isDefault): self
    {
        return new self(
            gateway: $this->gateway,
            accountId: $this->accountId,
            assignmentId: $this->assignmentId,
            position: $position,
            isDefault: $isDefault,
            methods: $this->methods,
            because: $this->because,
            settlementCurrency: $this->settlementCurrency,
            names: $this->names,
            environment: $this->environment,
            products: $this->products,
            ability: $this->ability,
        );
    }
}
