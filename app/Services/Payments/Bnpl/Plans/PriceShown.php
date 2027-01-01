<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Storefront\AppLanguageCode;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * One price on one page, worked out by the server, and the merchant account that would take the money.
 *
 * `market` is the storefront and `orderCountry` the country the order would be of; the two are not one, and neither is the country of the account.
 * `merchantCode` is the code the provider gave the merchant for this market, where it gives one. Nothing of the customer is in here.
 */
final readonly class PriceShown
{
    public const PRODUCT = 'product';

    public const CART = 'cart';

    public function __construct(
        public AccountInUse $account,
        public string $market,
        public string $orderCountry,
        public string $currency,
        public string $amount,
        public string $language,
        public string $place = self::PRODUCT,
        public ?string $merchantCode = null,
    ) {
    }

    /** The two languages every one of these providers draws in. */
    public function arabicOrEnglish(): string
    {
        return in_array('ar', [$this->language, AppLanguageCode::of($this->language)], true) ? 'ar' : 'en';
    }

    /** With exactly this many places, as the provider writes it. Null where the price has more of them, or is none. */
    public function amountWith(int $places): ?string
    {
        try {
            $amount = BigDecimal::of($this->amount)->toScale($places);
        } catch (MathException) {
            return null;
        }

        return $amount->isPositive() ? (string) $amount : null;
    }
}
