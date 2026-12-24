<?php

namespace App\Services\Money;

use App\Models\Currency;

/**
 * Can this store convert an amount at all, or does it hold no rate to convert at?
 *
 * ## Why this exists
 *
 * Under the multi-currency model every money figure a seller types is converted into the base money it is stored in, and the factor is
 * worked out from two rows of `currencies`: the one the operator chose as the default, and the `USD` row. If either row is absent, or
 * either rate is zero, there is NO HONEST FACTOR -- and the two things a caller can do with that are both wrong unless it is chosen
 * deliberately:
 *
 *  - **convert anyway, at a rate of 1**, which is what `Convert::usd()` does with its `?? 1`. A seller typing 375 riyals has 375 base
 *    units stored where 100 was meant, and nothing says so. That is a wrong figure in a money column, in silence;
 *  - **raise**, which is what `BackEndHelper::currency_to_usd()` does today -- a 500 on the seller's form, nothing written.
 *
 * So the answer is neither: ASK FIRST, and refuse the request in the surface's own words. This class is that question, and it is the
 * question {@see \App\Services\WithdrawRequestService::getWithdrawAmountInWalletCurrency()} has asked since the withdraw paths were
 * settled -- "converting at a 1:1 USD rate because the store has no usable USD row, or at a rate of zero, would move real money at a
 * rate the store does not hold". It was private to that service; it is here so that the seven other writers of converted money can ask
 * the same question rather than each growing a copy of it.
 *
 * ## Why the two reads are spelled exactly like this
 *
 * `->value('exchange_rate')` on both: a current read, null-safe, and no property taken off a row that may not be there. And the `USD`
 * row is looked up by `code` with an UPPERCASE `'USD'`, which is how `BackEndHelper`, `Convert` and `Helpers` all look it up -- NOT
 * through `exchangeRate(USD)`, because `const USD = 'usd'` is lowercase (`app/Utils/constant.php:38`) and the two are not the same query
 * on a case-sensitive collation. A guard that resolved the USD row differently from the conversion it guards would pass an amount the
 * conversion then gets wrong, or refuse one it could convert perfectly well. That reasoning is the withdraw service's own, kept verbatim
 * because it is the whole reason this is one class and not seven conditions.
 *
 * ## The single-currency model
 *
 * Answers true, and reads nothing. Under one currency the shop's money IS the base money, every conversion in the application is the
 * identity, and there is no rate to be missing -- so a store that never opted in is never refused.
 */
final class TheStoresExchangeRate
{
    /** Whether an amount can be converted between the shop's money and the base money this platform stores figures in. */
    public static function isUsable(): bool
    {
        if (getWebConfig(name: 'currency_model') !== MULTI_CURRENCY) {
            return true;
        }

        $defaultCurrencyRate = Currency::where('id', getWebConfig(name: 'system_default_currency'))->value('exchange_rate');
        $usdRate = Currency::where('code', 'USD')->value('exchange_rate');

        return (float) $defaultCurrencyRate > 0 && (float) $usdRate > 0;
    }

    /** What one stored unit is worth in the store's own currency, unrounded, for a caller that has asked {@see isUsable()} first. */
    public static function ofOneStoredUnit(): float
    {
        if (getWebConfig(name: 'currency_model') !== MULTI_CURRENCY) {
            return 1.0;
        }

        return (float) Currency::where('id', getWebConfig(name: 'system_default_currency'))->value('exchange_rate')
            / (float) Currency::where('code', 'USD')->value('exchange_rate');
    }
}
