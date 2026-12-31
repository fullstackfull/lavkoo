<?php

namespace App\Services\Money;

use App\Services\Storefront\StorefrontCurrency;
use App\Utils\Convert;
use Closure;

/**
 * The money one running balance is counted in, and how a figure of it is written (d:144).
 *
 * A balance in one currency is written with that currency's sign and decimals. A balance that adds several is no amount of money: its number is written
 * without a sign and says that it adds them, so that riyals and dinars added together are never read as riyals.
 */
final class MoneyOfABalance
{
    /** @param non-empty-list<string> $currencies by code; an empty one is the store's own money, where that has no code to name */
    public function __construct(private readonly array $currencies)
    {
    }

    public function addsSeveralCurrencies(): bool
    {
        return count($this->currencies) > 1;
    }

    /** @return non-empty-list<self> each currency that is in it, alone */
    public function eachAlone(): array
    {
        return array_map(static fn (string $currency): self => new self([$currency]), $this->currencies);
    }

    /** Whether it is simply the money of the store, which every screen writes the way it always has. */
    public function isTheStoresOwn(): bool
    {
        return !$this->addsSeveralCurrencies() && in_array($this->currencies[0], ['', getCurrencyCode()], true);
    }

    /** @return non-empty-list<string> the code of each currency that is in it */
    public function currencyCodes(): array
    {
        return array_map(static fn (string $currency): string => $currency === '' ? (string) getCurrencyCode() : $currency, $this->currencies);
    }

    /** The one currency to write down beside an amount taken from this balance, or null where there is none to name. */
    public function currencyCode(): ?string
    {
        return $this->addsSeveralCurrencies() || $this->currencies[0] === '' ? null : $this->currencies[0];
    }

    public function written(string|int|float|null $amount): string
    {
        return $this->inForce(fn (): string => $this->addsSeveralCurrencies()
            ? amountInFigures(amount: usdToDefaultCurrency(amount: $amount), decimals: defaultCurrencyDecimalPoints()) . ' (' . translate('several_currencies_added_together') . ')'
            : setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode(type: 'default')));
    }

    public function decimals(): int
    {
        return $this->inForce(static fn (): int => defaultCurrencyDecimalPoints());
    }

    /** The same figure as the bare number a box is filled with. */
    public function figure(string|int|float|null $amount): float|int
    {
        return $this->inForce(static fn (): float|int => usdToDefaultCurrency(amount: $amount));
    }

    /** What stands beside a box that takes this money, where a sign would stand. */
    public function sign(): string
    {
        return $this->addsSeveralCurrencies()
            ? translate('several_currencies_added_together')
            : $this->inForce(static fn (): string => (string) getCurrencySymbol());
    }

    /** A figure typed beside that sign, in the unit the balance is stored in: the way back from {@see figure()}. */
    public function typed(string|int|float $amount): float|int
    {
        return $this->inForce(static fn (): float|int => Convert::toStoredUnits(amount: $amount));
    }

    /** Runs a callback in its currency. A sum of several is shown as it is stored, at the decimals of the one that has the most, so that nothing is cut off. */
    private function inForce(Closure $callback): mixed
    {
        $currencies = app(StorefrontCurrency::class);
        $finest = collect($this->currencies)->filter()->sortByDesc(static fn (string $code): int => $currencies->decimalsOf($code))->first();

        return withinTheCurrencyOf(currencyCode: $finest, callback: $callback);
    }
}
