<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Services\Markets\MarketRules;
use App\Services\Storefront\StorefrontPermissionService;
use App\Services\Storefront\StorefrontResolver;

/**
 * A market that is added: all its parts at once, because one that is half described could not be laid beside the others. A country that has a shop already gets
 * a second one, whose code the register gives and whose currency, telephone and addresses are the country's.
 */
class NewMarketRequest extends MarketRequest
{
    public function authorize(): bool
    {
        return StorefrontPermissionService::canAddAMarket();
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['parts' => self::PARTS]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'country' => ['required', 'regex:/^[A-Z]{2}$/'],
            'name' => ['required', 'string', 'max:100'],
            'path' => ['required', 'string', 'max:32'],
            'timezone' => ['required', 'string', 'max:64'],
            ...$this->isASecondShop() ? [] : ['currency' => ['required', 'regex:/^[A-Z]{3}$/']],
        ];
    }

    public function isASecondShop(): bool
    {
        return in_array((string) $this->input('country'), StorefrontResolver::fromConfig()->countriesServed(), true);
    }

    /** @return array<string, mixed> */
    public function attributesOfTheNewMarket(?string $codeOfASecondShop): array
    {
        $country = (string) $this->validated('country');
        $given = $this->attributesOfTheMarket();

        if (!$this->isASecondShop()) {
            return ['code' => $country, 'country' => $country, ...$given];
        }

        $currency = StorefrontResolver::fromConfig()->currencyOf($country);

        return [
            'code' => $codeOfASecondShop,
            'country' => $country,
            ...$given,
            'currency' => $currency,
            'decimals' => (int) (config('gcc.storefronts.currency.decimals')[$currency] ?? MarketRules::DECIMALS_OF_MOST_CURRENCIES),
            'phone' => null,
            'postal_code_pattern' => null,
            'address_places' => null,
        ];
    }
}
