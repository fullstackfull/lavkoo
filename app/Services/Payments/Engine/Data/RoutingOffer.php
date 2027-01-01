<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\WhyThisAccount;
use App\Services\Payments\Engine\Routing\WaysOfAnAssignment;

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
     * @param ChosenWay|null $way the one it is offered for, with the number this account has for it; its plan is the provider's own
     * @param bool $asksForAWay the account carries several ways, and a payment is not started until one of them is named
     * @param bool $isShown whether the product and the basket may speak of it
     * @param int $carriesAt which account carries this way first, the smaller before
     * @param bool $staysOpen what the customer is given cannot be taken back, so they cannot go over to another way before it ends. Said before they choose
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
        public ?ChosenWay $way = null,
        public bool $asksForAWay = false,
        public bool $isShown = true,
        public int $carriesAt = WaysOfAnAssignment::PRIORITY,
        public bool $staysOpen = false,
    ) {
    }

    /** The same offer at the place it is shown in. */
    public function at(int $position, bool $isDefault): self
    {
        return new self(...[...get_object_vars($this), 'position' => $position, 'isDefault' => $isDefault]);
    }

    /** In the place the customer finds its way at. Where other gateways carry that way too, it stands there by the order of who carries it. */
    public function inAList(?int $position, bool $isBeforeOthers): self
    {
        return new self(...[...get_object_vars($this), 'position' => $position, 'because' => $isBeforeOthers ? WhyThisAccount::SMALLER_PRIORITY->value : $this->because]);
    }

    /** How a list and the client call it: the way where it stands for one, and the gateway otherwise. */
    public function name(): string
    {
        return $this->way === null || $this->way->kind === PaymentMethodKind::HOSTED_PAGE ? $this->gateway : $this->way->name();
    }
}
