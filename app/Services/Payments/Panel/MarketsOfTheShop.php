<?php

namespace App\Services\Payments\Panel;

use App\Models\LegalEntity;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;

/** The markets the settings of paying are about: every one this shop is offered in, and for an employee kept to some of them, those. */
final class MarketsOfTheShop
{
    /** @var array<string, MarketCard>|null */
    private ?array $cards = null;

    public function __construct(private readonly LegalEntityRegistry $companies, private readonly WhoSells $sellers)
    {
    }

    /** @return array<string, MarketCard> by key, whoever is signed in */
    public function all(): array
    {
        if ($this->cards !== null) {
            return $this->cards;
        }

        $resolver = StorefrontResolver::fromConfig();
        $this->cards = [];
        foreach ($resolver->storefrontsOffered() as $market) {
            $currency = strtoupper($resolver->currencyOf(countryCode: $market));
            $companyId = $this->sellers->in(market: $market);
            $company = $companyId === null || $companyId === PaymentContext::THE_SHOP_ITSELF ? null : $this->companies->byId(id: $companyId);
            $this->cards[$market] = new MarketCard(
                key: $market,
                name: StorefrontChoice::nameOf(country: $market),
                flag: StorefrontChoice::flagOf(country: $market),
                currency: $currency,
                places: CurrencyMinorUnit::places(currencyCode: $currency),
                companyId: $companyId,
                companyName: match (true) {
                    $company !== null => self::nameOf(company: $company),
                    $companyId === PaymentContext::THE_SHOP_ITSELF => translate('the_shop_itself'),
                    default => null,
                },
            );
        }

        return $this->cards;
    }

    /** @return array<string, MarketCard> those the signed-in employee works in */
    public function seen(): array
    {
        $held = PaymentPanelPermissionService::marketsHeld();

        return $held === null ? $this->all() : array_intersect_key($this->all(), array_flip($held));
    }

    public function find(?string $market): ?MarketCard
    {
        return $this->seen()[strtoupper((string) $market)] ?? null;
    }

    /** The one that is meant when nobody said, so a shop of one market is asked for none. */
    public function chosen(?string $market): ?MarketCard
    {
        return $this->find(market: $market) ?? array_values($this->seen())[0] ?? null;
    }

    public function isOnlyOne(): bool
    {
        return count($this->all()) === 1;
    }

    /** @return array<int, string> the companies that sell in the markets the reader works in, by number */
    public function companies(): array
    {
        return array_filter(array_column($this->seen(), 'companyName', 'companyId'));
    }

    /** @return list<string> */
    public function currencies(): array
    {
        return array_values(array_unique(array_column($this->seen(), 'currency')));
    }

    private static function nameOf(LegalEntity $company): string
    {
        return $company->trade_name ?: $company->legal_name;
    }
}
