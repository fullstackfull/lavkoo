<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Enums\Markets\UnitOfTheCurrency;
use Illuminate\Validation\Rule;

/** Which unit of its currency the prices of a market are in, and which one each gateway and way of sending says it counts in. Empty is not known yet. */
class UnitsOfTheCurrencyRequest extends StorefrontDefaultRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $unit = ['nullable', Rule::enum(UnitOfTheCurrency::class)];

        return ['unit_of_the_prices' => $unit, 'counted_in' => ['nullable', 'array', 'max:200'], 'counted_in.*' => $unit];
    }

    public function unitOfThePrices(): ?UnitOfTheCurrency
    {
        return $this->enum('unit_of_the_prices', UnitOfTheCurrency::class);
    }

    /** @return array<string, string|null> */
    public function unitsOfThePartners(): array
    {
        return $this->validated('counted_in') ?? [];
    }
}
