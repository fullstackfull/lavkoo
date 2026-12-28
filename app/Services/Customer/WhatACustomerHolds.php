<?php

namespace App\Services\Customer;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\User;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Wallet\MarketBalanceReader;

/**
 * The wallet and the points of one customer as a screen of the panel tells them: the balance every country shares, and one for each country that keeps its own. An employee
 * who works with some countries is told neither, because the shared balance is not one country's (G-07).
 */
final readonly class WhatACustomerHolds
{
    public function __construct(private StaffCountryScope $scope, private MarketBalanceReader $balances)
    {
    }

    /** @return array{wallet: list<array{where: ?string, says: string, isEmpty: bool}>, points: list<array{where: ?string, says: string, isEmpty: bool}>}|null null for whoever may not be told */
    public function of(User $customer): ?array
    {
        if ($this->scope->restricts()) {
            return null;
        }

        return [
            'wallet' => $this->told(
                held: $this->balances->ofEachMarket(kind: MarketBalanceKind::Wallet, customer: $customer),
                write: static fn (string $market, float|int|null $amount): string => $market === ''
                    ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount))
                    : cartMoney(cart: [StorefrontCatalog::COLUMN => $market], amount: $amount),
            ),
            'points' => $this->told(
                held: $this->balances->ofEachMarket(kind: MarketBalanceKind::Loyalty, customer: $customer),
                write: static fn (string $market, float|int|null $points): string => number_format((float) $points),
            ),
        ];
    }

    /**
     * @param array<string, float|int|null> $held
     * @param callable(string, float|int|null): string $write
     * @return list<array{where: ?string, says: string, isEmpty: bool}>
     */
    private function told(array $held, callable $write): array
    {
        return array_map(static fn (string $market, float|int|null $amount): array => [
            'where' => $market === '' ? null : StorefrontChoice::nameOf(country: $market),
            'says' => $write($market, $amount),
            'isEmpty' => (float) $amount <= 0,
        ], array_keys($held), $held);
    }
}
