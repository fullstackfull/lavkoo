<?php

namespace App\Services\Storefront;

use App\Enums\GlobalConstant;
use App\Services\Markets\MarketRegister;
use Illuminate\Container\Attributes\Singleton;

/**
 * The market a visitor of the website chose, kept for the pages after it (A1-06).
 *
 * The backend has always let a request name its market -- a `?storefront=` query, the `X-Storefront` header an app sends, and since A1-05
 * the path the page is served under -- but a visitor of the website had no way to say it and nothing kept it: a choice made on one page was
 * gone on the next click. This is the keeping half. It is the session, which is where the visitor's currency and language choices already
 * live, so the choice lasts exactly as long as the rest of what the site remembers about them and no new cookie is set.
 *
 * It is a CHOICE, never an inference: nothing writes it but the visitor asking for it through {@see \App\Http\Controllers\Web\StorefrontChoiceController},
 * and a market the platform does not serve is not kept at all rather than kept and ignored. The resolver reads it below the address the
 * visitor is on, the explicit query and the app's header, and above the default -- so a market in the URL always wins over what was
 * remembered, and the remembered market only decides the pages that name none.
 *
 * Dormant while storefronts are off: nothing is offered, nothing is kept, and nothing is read.
 */
#[Singleton]
final class StorefrontChoice
{
    public const SESSION_KEY = 'storefront_country';

    public function isOffered(): bool
    {
        $resolver = StorefrontResolver::fromConfig();

        return $resolver->isEnabled() && count($resolver->reachableCountries()) > 1;
    }

    /** The market the visitor chose, or null when they have chosen none, when it is no longer served, or while storefronts are off. */
    public function remembered(): ?string
    {
        if (!StorefrontResolver::fromConfig()->isEnabled()) {
            return null;
        }

        $chosen = session(self::SESSION_KEY);

        return is_string($chosen) && $this->isReachable($chosen) ? strtoupper(trim($chosen)) : null;
    }

    /** Keeps the visitor's choice, and answers whether it was kept: a market the platform does not serve is refused rather than stored. */
    public function remember(?string $country): bool
    {
        if (!$this->isOffered() || !is_string($country) || !$this->isReachable($country)) {
            return false;
        }

        session()->put(self::SESSION_KEY, strtoupper(trim($country)));

        return true;
    }

    public function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /**
     * The markets to offer, each with the address of this page inside it, so the control is a plain list of links and needs no script.
     *
     * @return list<array{country: string, name: string, chosen: bool}>
     */
    public function offered(): array
    {
        if (!$this->isOffered()) {
            return [];
        }

        $here = StorefrontContext::current()->storefront;

        return array_map(fn (string $country): array => [
            'country' => $country,
            'name' => self::nameOf($country),
            'chosen' => $country === $here,
        ], StorefrontResolver::fromConfig()->reachableCountries());
    }

    /** The code of the money a market trades in, or nothing where every market is still priced in the platform's own. Read from the register and not from a table: every page asks. */
    public static function currencyOf(string $country): string
    {
        return app(StorefrontCurrency::class)->isEnabled() ? strtoupper((string) StorefrontResolver::fromConfig()->currencyOf($country)) : '';
    }

    public function flagOfTheChosen(): string
    {
        return self::flagOf(StorefrontCountry::of((string) collect($this->offered())->firstWhere('chosen', true)['country']));
    }

    /** The address of a country's round flag. The drawings of the old library still show the former flag of Syria, so that one is drawn anew. */
    public static function flagOf(string $country): string
    {
        $code = strtolower(substr(trim($country), 0, 2));

        return dynamicAsset(path: $code === 'sy' ? 'public/assets/lavkoo/flags/sy.svg' : "public/assets/back-end/vendor/flag-icon-css/flags/1x1/$code.svg");
    }

    /**
     * The country's name as the platform already spells it (GlobalConstant::COUNTRIES), in the language the page is read in, or the code when it spells it nowhere. A second
     * shop in a country carries its own key beside that name, because two entries of one name in a list cannot be told apart. What the register
     * of markets calls it wins, in that language too.
     */
    public static function nameOf(string $country): string
    {
        $code = strtoupper(trim($country));
        $standsIn = StorefrontCountry::of($code);
        $named = MarketRegister::nameOf(storefront: $code);

        if ($named !== null) {
            return $named;
        }

        $country = match ($standsIn) {
            'SA' => translate('market_SA'),
            'AE' => translate('market_AE'),
            'KW' => translate('market_KW'),
            'EG' => translate('market_EG'),
            'QA' => translate('market_QA'),
            'BH' => translate('market_BH'),
            'OM' => translate('market_OM'),
            'IQ' => translate('market_IQ'),
            'SY' => translate('market_SY'),
            'IT' => translate('market_IT'),
            'FR' => translate('market_FR'),
            default => array_column(GlobalConstant::COUNTRIES, 'name', 'code')[$standsIn] ?? null,
        };

        return $country === null || $standsIn === $code ? ($country ?? $code) : "{$country} ({$code})";
    }

    /** Whether a page says which market a thing is of. A shop of one country says it only of what is of another one, like an order from the time it sold there too. */
    public static function isTold(?string $country): bool
    {
        $market = strtoupper(trim((string) $country));
        $storefronts = StorefrontResolver::fromConfig();

        return $market !== '' && ($storefronts->isEnabled() || $market !== $storefronts->defaultCountry());
    }

    private function isReachable(string $country): bool
    {
        return in_array(strtoupper(trim($country)), StorefrontResolver::fromConfig()->reachableCountries(), true);
    }
}
