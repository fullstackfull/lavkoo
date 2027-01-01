<?php

namespace App\Services\Fulfillment\Centre;

use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use Illuminate\Http\Request;

/**
 * The one market an account serves, by which an employee of some countries is let near it. A new account says it itself; one that stood before is the account
 * of a country, or of all of them. One of no market in particular is no restricted employee's.
 */
final class MarketOfAnAccount
{
    public static function of(StandingOfAnAccount $standing): ?string
    {
        if ($standing->row !== null) {
            return $standing->row->storefront_country ?: null;
        }
        $keepsItsOwnBook = config('fulfillment.providers.' . $standing->account->provider . '.account_book') !== null;

        return $keepsItsOwnBook ? null : ($standing->config?->country ?: null);
    }

    /** @return list<string>|null the markets a request is about: the account's, and the one a form would move it to; null where one of them is none */
    public static function inRequest(Request $request): ?array
    {
        $markets = [];
        $carrier = (string) $request->route('carrier');
        if ($carrier !== '') {
            $markets[] = self::of(app(StandingOfAccounts::class)->of(new AccountOfACompany(provider: $carrier, id: (int) $request->route('account'))));
        }
        if ($carrier === '' || $request->has('storefront_country')) {
            $markets[] = $request->string('storefront_country')->trim()->upper()->toString() ?: null;
        }

        return in_array(null, $markets, true) ? null : array_values(array_unique($markets));
    }
}
