<?php

namespace App\Services\Customer;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\LoyaltyPointTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Wallet\MarketBalanceReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The wallet and the points of one customer as a screen of the panel tells them: the balance every country shares, and one for each country that keeps its own. An employee
 * who works with some countries is told neither, because the shared balance is not one country's (G-07).
 */
final readonly class WhatACustomerHolds
{
    public function __construct(private StaffCountryScope $scope, private MarketBalanceReader $balances)
    {
    }

    /**
     * `left` is how much of all that ever came in is still there, from 0 to 1, and null while nothing came in.
     *
     * @return array{wallet: list<array{where: ?string, says: string, isNothing: bool, isBelowZero: bool, left: ?float}>, points: list<array{where: ?string, says: string, isNothing: bool, isBelowZero: bool, left: ?float}>}|null null for whoever may not be told
     */
    public function of(User $customer): ?array
    {
        if ($this->scope->restricts()) {
            return null;
        }

        return [
            'wallet' => $this->told(
                kind: MarketBalanceKind::Wallet,
                customer: $customer,
                cameIn: static fn (Builder $rows): float => (float) $rows->sum(DB::raw('credit + COALESCE(admin_bonus, 0)')),
                write: static fn (string $market, float|int|null $amount): string => $market === ''
                    ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount))
                    : cartMoney(cart: [StorefrontCatalog::COLUMN => $market], amount: $amount),
            ),
            'points' => $this->told(
                kind: MarketBalanceKind::Loyalty,
                customer: $customer,
                cameIn: static fn (Builder $rows): float => (float) $rows->sum('credit'),
                write: static fn (string $market, float|int|null $points): string => number_format((float) $points),
            ),
        ];
    }

    /**
     * @param callable(Builder): float $cameIn
     * @param callable(string, float|int|null): string $write
     * @return list<array{where: ?string, says: string, isNothing: bool, isBelowZero: bool, left: ?float}>
     */
    private function told(MarketBalanceKind $kind, User $customer, callable $cameIn, callable $write): array
    {
        $held = $this->balances->ofEachMarket(kind: $kind, customer: $customer);
        $ledger = $kind === MarketBalanceKind::Wallet ? WalletTransaction::query() : LoyaltyPointTransaction::query();

        return array_map(function (string $market, float|int|null $amount) use ($kind, $customer, $cameIn, $write, $ledger): array {
            $came = $cameIn($this->balances->onlyTheMarketsRows(rows: $ledger->clone()->where('user_id', $customer['id']), kind: $kind, market: $market));

            return [
                'where' => $market === '' ? null : StorefrontChoice::nameOf(country: $market),
                'says' => $write($market, $amount),
                'isNothing' => (float) $amount === 0.0,
                'isBelowZero' => $amount < 0,
                'left' => $came > 0 ? max(0.0, min(1.0, (float) $amount / $came)) : null,
            ];
        }, array_keys($held), $held);
    }
}
