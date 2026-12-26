<?php

namespace App\Services\Storefront;

use App\Services\PlatformAdmin\PlatformMarketOperationalSettings;

/** The number a shop front gives a customer who needs help: the market's own where an operator wrote one, and the platform's everywhere else. */
final class MarketSupportTelephone
{
    public function __construct(
        private readonly StorefrontCurrency $storefront,
        private readonly PlatformMarketOperationalSettings $settings,
    ) {
    }

    public function shown(): string
    {
        return $this->ofTheMarketInForce() ?? (string) getWebConfig(name: 'company_phone');
    }

    private function ofTheMarketInForce(): ?string
    {
        if (!config('gcc.storefronts.own_support_telephone') || !$this->settings->isReady()) {
            return null;
        }

        return $this->settings->valueOf(
            market: $this->storefront->storefrontInForce() ?? StorefrontResolver::fromConfig()->defaultCountry(),
            setting: 'support_telephone',
        );
    }
}
