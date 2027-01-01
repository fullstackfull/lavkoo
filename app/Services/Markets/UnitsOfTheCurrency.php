<?php

namespace App\Services\Markets;

use App\Enums\Markets\UnitOfTheCurrency;
use App\Models\ShippingMethod;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\GatewayReadiness;
use App\Services\Payments\NameOfAGateway;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontResolver;
use InvalidArgumentException;

/**
 * Which unit a market counts in where its currency was given a new one and kept its code, so that one amount can mean two sums of money.
 *
 * Nothing here converts anything. The market says which unit its prices are in, every gateway and every way of sending it uses says which one it counts in, and
 * until all of them have said the same one the currency is not ready and nothing is sold there. Only a currency the drafts of this shop name is asked about.
 */
final class UnitsOfTheCurrency
{
    public const SETTING = 'units_of_the_currency_of_markets';

    private const PRICES = 'prices';

    private const COUNTED_IN = 'counted_in';

    private const GATEWAY = 'gateway';

    private const SHIPPING = 'shipping';

    public function __construct(
        private readonly DecisionsByMarket $decisions,
        private readonly MarketDraftFile $drafts,
        private readonly GatewayReadiness $gateways,
        private readonly GatewayCapabilityRegistry $capabilities,
    ) {
    }

    /** Whether the currency of this market has a new unit and an old one. */
    public function areTwoIn(string $storefront): bool
    {
        return MarketRegister::added($storefront) && $this->drafts->hasTwoUnits(StorefrontResolver::fromConfig()->currencyOf(strtoupper($storefront)));
    }

    public function ofThePrices(string $storefront): ?UnitOfTheCurrency
    {
        return UnitOfTheCurrency::tryFrom((string) ($this->decided($storefront)[self::PRICES] ?? ''));
    }

    /** @return array<string, array{name: string, unit: ?UnitOfTheCurrency}> the gateways that may collect there and its own ways of sending, with what each one said */
    public function ofEachPartner(string $storefront): array
    {
        $said = $this->decided($storefront)[self::COUNTED_IN] ?? [];
        $partners = [];

        foreach ($this->gatewaysOf($storefront) as $gateway) {
            $partners[self::GATEWAY . ':' . $gateway] = NameOfAGateway::shown(key: $gateway);
        }

        foreach (ShippingMethod::query()->withoutGlobalScopes()->where(StorefrontMarketRows::COLUMN, strtoupper($storefront))->where('status', 1)->pluck('title', 'id') as $id => $title) {
            $partners[self::SHIPPING . ':' . $id] = (string) $title;
        }

        return collect($partners)->map(static fn (string $name, string $key): array => ['name' => $name, 'unit' => UnitOfTheCurrency::tryFrom((string) ($said[$key] ?? ''))])->all();
    }

    /** Whether one amount means one sum there: the prices have a unit, and everybody who is told an amount counts in the same. */
    public function agreeIn(string $storefront): bool
    {
        if (!$this->areTwoIn($storefront)) {
            return true;
        }

        $ofThePrices = $this->ofThePrices($storefront);

        return $ofThePrices !== null && collect($this->ofEachPartner($storefront))->every(static fn (array $partner): bool => $partner['unit'] === $ofThePrices);
    }

    /**
     * @param array<string, string|null> $partners what each one said, by its key
     * @throws InvalidArgumentException with the reason, when nothing is written
     */
    public function decide(string $storefront, ?UnitOfTheCurrency $ofThePrices, array $partners, string $by): void
    {
        if (!$this->areTwoIn($storefront)) {
            throw new InvalidArgumentException('The currency of this market has one unit, so there is nothing to choose.');
        }

        $countedIn = array_filter(array_intersect_key($partners, $this->ofEachPartner($storefront)), static fn (?string $unit): bool => UnitOfTheCurrency::tryFrom((string) $unit) !== null);

        $this->decisions->write(
            setting: self::SETTING,
            storefront: $storefront,
            decision: [self::PRICES => $ofThePrices?->value, self::COUNTED_IN => $countedIn],
            by: $by,
            action: 'storefront.unit_of_the_currency.decided',
        );
    }

    /** @return array<string, mixed> */
    private function decided(string $storefront): array
    {
        $decided = $this->decisions->of(setting: self::SETTING, storefront: $storefront);

        return is_array($decided) ? $decided : [];
    }

    /** @return list<string> */
    private function gatewaysOf(string $storefront): array
    {
        $usable = array_column(array_filter($this->gateways->all(), static fn (array $row): bool => $row['active'] && $row['ready']), 'gateway');

        return $this->capabilities->confirmedOf(gateways: $usable, country: StorefrontCountry::of($storefront), currency: StorefrontResolver::fromConfig()->currencyOf(strtoupper($storefront)));
    }
}
