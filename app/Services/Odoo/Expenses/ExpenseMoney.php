<?php

namespace App\Services\Odoo\Expenses;

use App\Exceptions\ExpenseRefusedException;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Markets\WorldCurrency;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCurrency;
use InvalidArgumentException;

/** The figures of an expense: exact decimals of its currency, and what they are in the currency of the company at a rate that is kept with its day. */
final readonly class ExpenseMoney
{
    public function __construct(private StorefrontCurrency $currencies, private FxConverter $rates)
    {
    }

    /** Of the currency itself, whether the shop sells in it or not: a bill in dinars has three. */
    public function decimalsOf(string $currency): int
    {
        return WorldCurrency::decimalsOf($currency) ?? $this->currencies->decimalsOf(currencyCode: $currency);
    }

    public function currencyOf(string $country): string
    {
        return (string) ($this->currencies->currencyOfSales(country: $country)?->code ?? HomeCountry::currency());
    }

    /** @throws ExpenseRefusedException for what is no amount, is below nothing, or has a decimal its currency does not have */
    public function read(string|int|float|null $typed, string $currency): Money
    {
        try {
            $amount = Money::of($typed === null || $typed === '' ? 0 : (string) $typed);
        } catch (InvalidArgumentException) {
            throw new ExpenseRefusedException(reason: 'expense_an_amount_is_not_a_number');
        }
        if ($amount->isNegative()) {
            throw new ExpenseRefusedException(reason: 'expense_an_amount_is_below_zero');
        }
        $decimals = $this->decimalsOf(currency: $currency);
        if (!$amount->round($decimals)->equals($amount)) {
            throw new ExpenseRefusedException(reason: 'expense_too_many_decimals', facts: [':currency' => $currency, ':decimals' => (string) $decimals]);
        }

        return $amount;
    }

    /**
     * @param array<string, mixed> $typed
     * @return array<string, string|null> the columns of the money, all of them from one place
     */
    public function columns(array $typed, string $country): array
    {
        $currency = CurrencyCode::canonical($typed['currency'] ?? null) ?? $this->currencyOf(country: $country);
        $net = $this->read(typed: $typed['net'] ?? null, currency: $currency);
        $discount = $this->read(typed: $typed['discount'] ?? null, currency: $currency);
        $recoverable = $this->read(typed: $typed['tax_recoverable'] ?? null, currency: $currency);
        $notRecoverable = $this->read(typed: $typed['tax_not_recoverable'] ?? null, currency: $currency);
        $total = $net->minus($discount)->plus($recoverable)->plus($notRecoverable);
        if (!$total->isPositive()) {
            throw new ExpenseRefusedException(reason: 'expense_the_total_is_not_above_zero');
        }

        $rate = $this->rate(typed: $typed, currency: $currency, country: $country);
        $decimals = $this->decimalsOf(currency: $rate['company_currency']);

        return [
            'currency' => $currency,
            'net' => $net->toStorage(),
            'discount' => $discount->toStorage(),
            'tax_recoverable' => $recoverable->toStorage(),
            'tax_not_recoverable' => $notRecoverable->toStorage(),
            'total' => $total->toStorage(),
            'company_total' => $rate['rate'] === null ? null : $total->times($rate['rate'])->round($decimals)->toStorage(),
            'company_cost' => $rate['rate'] === null ? null : $total->minus($recoverable)->times($rate['rate'])->round($decimals)->toStorage(),
        ] + $rate;
    }

    /**
     * The rate typed from the paper, else the one the shop keeps, else none: an unknown rate stays unknown and is never taken for one.
     *
     * @param array<string, mixed> $typed
     * @return array{company_currency: string, rate: string|null, rate_source: string|null, rate_on: string|null}
     */
    private function rate(array $typed, string $currency, string $country): array
    {
        $own = $this->currencyOf(country: $country);
        if ($currency === $own) {
            return ['company_currency' => $own, 'rate' => '1.0000000000', 'rate_source' => null, 'rate_on' => null];
        }
        if (filled($typed['rate'] ?? null)) {
            try {
                $rate = Money::of((string) $typed['rate']);
            } catch (InvalidArgumentException) {
                throw new ExpenseRefusedException(reason: 'expense_an_amount_is_not_a_number');
            }
            if (!$rate->isPositive() || blank($typed['rate_source'] ?? null)) {
                throw new ExpenseRefusedException(reason: 'expense_a_rate_needs_its_source');
            }

            return ['company_currency' => $own, 'rate' => $rate->toScale(10), 'rate_source' => (string) $typed['rate_source'], 'rate_on' => (string) ($typed['rate_on'] ?? $typed['issued_on'] ?? today()->toDateString())];
        }
        $kept = $this->rates->convert(amount: Money::of(1), from: $currency, to: $own);

        return [
            'company_currency' => $own,
            'rate' => $kept === null ? null : $kept['rate']->toScale(10),
            'rate_source' => $kept === null ? null : 'shop',
            'rate_on' => $kept === null ? null : today()->toDateString(),
        ];
    }
}
