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
 * lists in one. `country` is the country of the ACCOUNT, `''` for the platform-wide one, spelt as `integration_settings` and `provider_cities` spell it.
 *
 * Until the migration has run there is one list and it is the platform-wide account's: it is read and written as it always was, and a country's own
 * account reads nothing out of it and may write nothing into it.
 */
final class RowsOfAnAccount
{
    public const COLUMN = 'country';

    public const PLATFORM_WIDE = '';

    /**
     * @template TModel of Model
     *
     * @param Builder<TModel> $query
     * @return Builder<TModel>
     */
    public static function narrow(Builder $query, string $country): Builder
    {
        if (FulfillmentSchema::accountsKeepTheirOwnLists()) {
            return $query->where($query->getModel()->qualifyColumn(self::COLUMN), $country);
        }

        return $country === self::PLATFORM_WIDE ? $query : $query->whereRaw('1 = 0');
    }

    /**
     * What a row of this account carries, to be written with it and to be looked up by.
     *
     * @return array<string, string>
     *
     * @throws ProviderUnavailableException for a country's own account whose rows could not be told from the platform-wide one's
     */
    public static function stamp(string $country): array
    {
        if (FulfillmentSchema::accountsKeepTheirOwnLists()) {
            return [self::COLUMN => $country];
        }

        return $country === self::PLATFORM_WIDE ? [] : throw new ProviderUnavailableException(translate('provider_account_not_supported'));
    }

    /** Is this row the account's? A row from before the column existed is the platform-wide account's. */
    public static function holds(Model $row, string $country): bool
    {
        return (string) ($row->getAttribute(self::COLUMN) ?? self::PLATFORM_WIDE) === $country;
    }
}
