<?php

namespace App\Services\Marketplace;

use App\Models\Currency;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Facades\Schema;

/**
 * The money and the country of the market a seller request works in (K-17.2).
 *
 * `GET api/v1/config` is the one configuration answer the apps have ever had, and it is GLOBAL on purpose: an app asks it before it knows
 * which market it is in, so it is read in the default market whatever header arrives ({@see
 * \Tests\Feature\Storefront\BuildThatSendsNoStorefrontHeaderTest}). It is not touched here and answers exactly what it always answered, so
 * **every seller build already installed keeps the Saudi default**. This is the other half: a build that DOES know its market can ask what
 * that market's money is, instead of printing a seller's Emirati takings with a riyal sign.
 *
 * The figures are not invented here and are not computed here either. The market is {@see SellerStorefront}'s, and the values are read
 * inside {@see StorefrontCurrency::within()} -- the one override path every other surface of that market reads -- so this answer cannot
 * disagree with what the market's own storefront, panel screens and documents print. Nothing is converted and nothing is re-rounded.
 *
 * While the resolution is off, and for a request that works in no single market, the answer is the platform's own configuration: the same
 * currency, the same decimals and the same country code `GET api/v1/config` gives, with `per_market` false so an app can say which it got.
 * The default market answers the platform's values too, by the same rule -- `StorefrontCurrency` reads the default country as "the
 * platform's settings stand" -- which is what makes Saudi Arabia's answer identical whether a market decided it or not.
 */
final class SellerMarketConfig
{
    private bool $platformCurrencyRead = false;

    private ?Currency $platformCurrency = null;

    public function __construct(
        private readonly SellerStorefront $storefront,
        private readonly StorefrontCurrency $currency,
    ) {
    }

    /**
     * @return array{per_market: bool, market: ?string, country_code: ?string, currency_code: string, currency_symbol: string, currency_symbol_position: string, decimal_point_settings: int}
     */
    public function payload(): array
    {
        $market = $this->storefront->market();

        return ['per_market' => $market !== null, 'market' => $market]
            + ($market === null ? $this->money() : $this->currency->within(country: $market, callback: fn (): array => $this->money($market)));
    }

    /**
     * This request's money and country, read through the settings as they stand for whichever market is in force.
     *
     * `country_code` is the country this seller is working in: the ISO code of the country the market stands in when a market decided the answer, and otherwise
     * the platform's own `country_code` setting, which is what the apps have always read. One question, asked of the market or of the platform.
     *
     * @return array{country_code: ?string, currency_code: string, currency_symbol: string, currency_symbol_position: string, decimal_point_settings: int}
     */
    private function money(?string $market = null): array
    {
        $code = $this->currency->currencyCodeInForce();
        $symbol = $this->currency->symbolInForce();
        $platformCountry = getWebConfig(name: 'country_code');
        $position = getWebConfig(name: 'currency_symbol_position');

        return [
            'country_code' => $market === null ? (is_string($platformCountry) && trim($platformCountry) !== '' ? $platformCountry : null) : StorefrontCountry::of($market),
            'currency_code' => (string) ($code ?? $this->platformCurrency()?->code ?? ''),
            'currency_symbol' => (string) ($symbol ?? $this->platformCurrency()?->symbol ?? ''),
            'currency_symbol_position' => is_string($position) && trim($position) !== '' ? $position : 'right',
            'decimal_point_settings' => $this->currency->decimalsInForce(),
        ];
    }

    /**
     * The currency the platform itself sells in, for a market that reads the platform's settings: the row `system_default_currency` names.
     * Read once per request, and not at all on an installation whose currency table has not been imported.
     */
    private function platformCurrency(): ?Currency
    {
        if (!$this->platformCurrencyRead) {
            $this->platformCurrencyRead = true;
            $this->platformCurrency = Schema::hasTable('currencies')
                ? Currency::query()->find((int) getWebConfig(name: 'system_default_currency'))
                : null;
        }

        return $this->platformCurrency;
    }
}
