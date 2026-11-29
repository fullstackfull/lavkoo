<?php

namespace App\Services\Marketplace;

use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\Request;

/**
 * The market a seller API request works in (K-17.0).
 *
 * The seller API is cross-country by design -- a seller sees every product and every order of their shop, whichever market it belongs to --
 * so no route of it binds a {@see \App\Services\Storefront\StorefrontContext}, and nothing that reads the bound context changes meaning
 * here. What was missing is narrower and is this: when the seller app asks for the money and the country of the market it is working in,
 * something has to decide WHICH market that is. This is that decision and nothing else; it narrows no query and hides no row.
 *
 * The order is the criterion's: the market the request's own grant and header agree on, then the principal's scope, then the default.
 *
 *  - `workingMarket()` is already that agreement for a granted principal: {@see EnforceSellerMarketScope} has compared the header (and the
 *    `storefront` field) with the rows of `seller_market_scopes` and refused anything the rows do not hold, so by the time this is asked a
 *    named market is a GRANTED market. A grant of exactly one market works in it with nothing named;
 *  - a principal with NO grant -- every seller while `gcc.seller.market_scopes` is off -- is unrestricted, so the header decides, and only
 *    among the markets the platform actually serves. An inactive or unconfigured code is no market, and falls through;
 *  - nothing named falls to the default market, which is the Saudi storefront the platform runs today. **This is K-14's installed build**:
 *    every seller build in the field was made before the header existed and sends none, so it is answered Saudi Arabia, and it is answered
 *    Saudi Arabia because the configuration says so rather than because a constant in this file does.
 *
 * The one case that is NOT the default is a grant that holds several markets, names none, and does not hold the default market either: a
 * seller of Kuwait and Bahrain has no business being told the riyal is their money. That request works in no market, this answers null, and
 * the reader says so instead of inventing one -- the same shape `SellerMarketListing` already refuses a create with.
 *
 * **It ships off** (`gcc.seller.storefront_on_v3`) and answers null while it is off, so every seller answer is byte for byte what it was.
 */
final class SellerStorefront
{
    public const SWITCH = 'gcc.seller.storefront_on_v3';

    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    /** Whether the resolution is in force. Nothing else is asked while it is off. */
    public function isOn(): bool
    {
        return filter_var(config(self::SWITCH, false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The market this seller request works in, or null when it works in none: the switch is off, or the grant names several markets, this
     * request named none of them, and the default market is not one the grant holds.
     */
    public function market(?Request $request = null): ?string
    {
        if (!$this->isOn()) {
            return null;
        }

        $resolver = StorefrontResolver::fromConfig();

        // While storefronts are off there is one market and it is the default one, whatever any header says.
        if (!$resolver->isEnabled()) {
            return $resolver->defaultCountry();
        }

        $grant = $this->markets->boundGrant();
        $named = $this->markets->workingMarket() ?? ($grant === null ? $this->markets->requestedMarket($request ?? request()) : null);

        if ($named !== null && $resolver->servesStorefront($named)) {
            return $named;
        }

        $default = $resolver->defaultCountry();

        return $grant === null || in_array($default, $grant, true) ? $default : null;
    }
}
