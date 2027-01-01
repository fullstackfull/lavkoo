<?php

namespace App\Services\Fulfillment;

use Illuminate\Support\Facades\Schema;

/**
 * Has the fulfillment migration been run on this database?
 *
 * Code deployed before its migration must leave the platform exactly as it was. Every place the existing
 * order and product flows touch this feature asks here first, so an environment that has not migrated yet
 * behaves as if the feature did not exist instead of erroring on a missing table.
 */
final class FulfillmentSchema
{
    private static ?bool $ready = null;

    private static ?bool $productColumn = null;

    private static ?bool $accounts = null;

    private static ?bool $shipmentsNameTheirAccount = null;

    /** @var list<string>|null the columns of a list an account keeps, read once: two questions below are answered from them */
    private static ?array $columnsOfAList = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('provider_fulfillments') && Schema::hasTable('provider_fulfillment_items');
    }

    /** Is there a table the accounts of the carriers are kept in? */
    public static function accountsReady(): bool
    {
        return self::$accounts ??= Schema::hasTable('integration_settings');
    }

    /** Has the `products.fulfillment_provider` column been added yet? */
    public static function productColumnReady(): bool
    {
        return self::$productColumn ??= Schema::hasColumn('products', 'fulfillment_provider');
    }

    /** Can a shipment, what came in for it and what was asked about it say which account of the carrier it was? (`2027_02_22_100000`) */
    public static function shipmentsNameTheirAccount(): bool
    {
        return self::$shipmentsNameTheirAccount ??= Schema::hasColumn('provider_fulfillments', 'fulfillment_account_id');
    }

    /** Are the lists of a country's own account kept apart from the platform-wide one's? (`2027_02_22_100100`) */
    public static function accountsKeepTheirOwnLists(): bool
    {
        return in_array('country', self::columnsOfAList(), true);
    }

    /** Can a carrier have more accounts than one in a country, each with lists of its own? (`2027_09_11_100000`) */
    public static function countriesCanHaveFurtherAccounts(): bool
    {
        return self::accountsKeepTheirOwnLists() && in_array('account_id', self::columnsOfAList(), true);
    }

    /** Is it kept which of a supplier's lists an item was found in? (`2027_09_11_100100`) */
    public static function itemsSayWhichSupplyTheyAreOf(): bool
    {
        return in_array('product_type', self::columnsOfAList(), true);
    }

    /** @return list<string> */
    private static function columnsOfAList(): array
    {
        return self::$columnsOfAList ??= Schema::getColumnListing('provider_catalog_items');
    }

    public static function flush(): void
    {
        self::$accounts = null;
        self::$ready = null;
        self::$productColumn = null;
        self::$shipmentsNameTheirAccount = null;
        self::$columnsOfAList = null;
    }
}
