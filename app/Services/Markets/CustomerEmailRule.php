<?php

namespace App\Services\Markets;

use App\Enums\Markets\CustomerEmail;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use InvalidArgumentException;

/** What each market decided about the customer's e-mail address. A market without a decision is served exactly as before there was one to make. */
final class CustomerEmailRule
{
    public const SETTING = 'customer_email_of_markets';

    /** The gateways that refuse to start for a customer without an e-mail address. */
    public const GATEWAYS_THAT_NEED_IT = ['paymob_accept', 'tabby'];

    public function __construct(private readonly DecisionsByMarket $decisions)
    {
    }

    public function of(string $storefront): ?CustomerEmail
    {
        return CustomerEmail::tryFrom((string) $this->decisions->of(setting: self::SETTING, storefront: $storefront));
    }

    /** The decision of the market this request is served from. */
    public function inForce(): ?CustomerEmail
    {
        return $this->of(StorefrontCatalog::storefront() ?? StorefrontResolver::fromConfig()->defaultCountry());
    }

    /** @param ?string $gateway the gateway a payment is started at, or null for a way to pay that has none */
    public function asksForIt(?string $gateway): bool
    {
        return match ($this->inForce()) {
            CustomerEmail::ALWAYS => true,
            CustomerEmail::WHEN_THE_WAY_TO_PAY_NEEDS_IT => in_array($gateway, self::GATEWAYS_THAT_NEED_IT, true),
            default => false,
        };
    }

    /** Whether a guest may leave it out of the address step, where no way to pay is chosen yet. */
    public function mayBeLeftOutOfAnAddress(): bool
    {
        return in_array($this->inForce(), [CustomerEmail::WHEN_THE_WAY_TO_PAY_NEEDS_IT, CustomerEmail::NOT_REQUIRED], true);
    }

    /** @throws InvalidArgumentException with the reason, when nothing is written */
    public function decide(string $storefront, ?CustomerEmail $rule, string $by): void
    {
        $this->decisions->write(setting: self::SETTING, storefront: $storefront, decision: $rule?->value, by: $by, action: 'storefront.customer_email.decided');
    }
}
