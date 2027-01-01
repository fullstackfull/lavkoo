<?php

namespace App\Services\Fulfillment\Support;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FulfillmentSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Which rows of a carrier's lists are ONE account's: what it has in its catalogue, what its items are mapped to, how its cities are spelt and when
 * it was last heard from (`2027_02_22_100100`).
 *
 * Two accounts of one carrier number their items from the same beginning, so a list read or written by the carrier's code alone is two companies'
 * lists in one. An account is named here by its LIST KEY: the country it is the account of, `''` for the platform-wide one, spelt as
 * `integration_settings` and `provider_cities` spell it, and for a further account (a row of `carrier_accounts`) the country and its id, `SA#1000001`
 * (`2027_09_11_100000`). Only the lists in `OF_FURTHER_ACCOUNTS` can hold a further account's rows.
 *
 * Until the migration has run there is one list and it is the platform-wide account's: it is read and written as it always was, and a country's own
 * account reads nothing out of it and may write nothing into it.
 */
final class RowsOfAnAccount
{
    public const COLUMN = 'country';

    public const PLATFORM_WIDE = '';

    public const ACCOUNT = 'account_id';

    public const OF_FURTHER_ACCOUNTS = ['provider_catalog_items', 'provider_product_mappings', 'provider_sync_states'];

    private const SEPARATOR = '#';

    /** How the lists name an account: by its country, and by its id as well where the country has another one. */
    public static function keyOf(string $country, ?int $furtherAccount = null): string
    {
        return $furtherAccount === null ? $country : $country . self::SEPARATOR . $furtherAccount;
    }

    /** The id a list key names, null for the account its country has always had. */
    public static function furtherAccountIn(string $key): ?int
    {
        $id = explode(self::SEPARATOR, $key, 2)[1] ?? null;

        return $id === null ? null : (int) $id;
    }

    /**
     * @template TModel of Model
     *
     * @param Builder<TModel> $query
     * @return Builder<TModel>
     */
    public static function narrow(Builder $query, string $account): Builder
    {
        $list = $query->getModel();
        if (!self::canHold($account, $list->getTable())) {
            return $query->whereRaw('1 = 0');
        }
        foreach (self::columnsOf($account, $list->getTable()) as $column => $value) {
            $query->where($list->qualifyColumn($column), $value);
        }

        return $query;
    }

    /**
     * What a row of this account carries, to be written with it and to be looked up by.
     *
     * @param string $list the table the row is written to
     * @return array<string, string|int>
     *
     * @throws ProviderUnavailableException for an account whose rows could not be told from another's there
     */
    public static function stamp(string $account, string $list): array
    {
        return self::canHold($account, $list) ? self::columnsOf($account, $list) : throw new ProviderUnavailableException(translate('provider_account_not_supported'));
    }

    /** Is this row the account's? A row from before the columns existed is the platform-wide account's. */
    public static function holds(Model $row, string $account): bool
    {
        return (string) ($row->getAttribute(self::COLUMN) ?? self::PLATFORM_WIDE) === self::countryIn($account)
            && (int) $row->getAttribute(self::ACCOUNT) === (self::furtherAccountIn($account) ?? 0);
    }

    /** The account a row of a list belongs to, to go on working under it. */
    public static function accountOf(Model $row, ProviderAccount $ofItsCountry): ProviderAccount
    {
        $further = (int) $row->getAttribute(self::ACCOUNT);

        return $further === 0 ? $ofItsCountry : ProviderAccount::recorded(provider: $ofItsCountry->provider, id: $further, country: $ofItsCountry->country);
    }

    private static function canHold(string $account, string $list): bool
    {
        return self::furtherAccountIn($account) === null
            ? $account === self::PLATFORM_WIDE || FulfillmentSchema::accountsKeepTheirOwnLists()
            : self::namesFurtherAccounts($list);
    }

    private static function namesFurtherAccounts(string $list): bool
    {
        return in_array($list, self::OF_FURTHER_ACCOUNTS, true) && FulfillmentSchema::countriesCanHaveFurtherAccounts();
    }

    /** @return array<string, string|int> */
    private static function columnsOf(string $account, string $list): array
    {
        return (FulfillmentSchema::accountsKeepTheirOwnLists() ? [self::COLUMN => self::countryIn($account)] : [])
            + (self::namesFurtherAccounts($list) ? [self::ACCOUNT => self::furtherAccountIn($account) ?? 0] : []);
    }

    private static function countryIn(string $key): string
    {
        return explode(self::SEPARATOR, $key, 2)[0];
    }
}
