<?php

namespace App\Services\SalesChannels\Support;

use Illuminate\Support\Facades\Schema;

/**
 * The sales-channel code can be deployed before its migrations have run, and until they have it must leave the platform exactly as it was. Scheduled work asks first.
 */
final class SalesChannelSchema
{
    /** The modules' own tables, and the Torod Point / M5AZN fulfilment tables they read (shipments, their items, the provider stock figures): without those, parts of the modules would fail. */
    private const REQUIRED = [
        'sales_channel_accounts', 'external_order_mappings', 'sales_channel_sync_states', 'inventory_locations', 'operational_cost_entries', 'operational_cost_return_decisions', 'channel_order_dispatches',
        'provider_fulfillments', 'provider_fulfillment_items', 'provider_product_mappings', 'inventory_pools',
        // Required rather than optional because it is the mutual exclusion around the one write that puts goods on a van: without the table, a shipment would be sent with
        // nothing deciding which of two processes owns it. The module saying "not migrated" is the right failure; a SQL error halfway through a dispatch is not.
        'channel_shipment_sends',
    ];

    /**
     * The columns later migrations added to tables the first ones created: the ledger writes the first on every entry, the statement importer the next two on every event, the
     * refund reader the next two on every line and the invoice reconciliation the next on every comparison, the stock division reads and writes the listings', the policies' and the
     * reservations' on every run, so without them every one of those would fail. A migration that stopped halfway (the pool table made, a column not yet added) is not ready either.
     *
     * @var array<string, list<string>>
     */
    private const REQUIRED_COLUMNS = [
        'operational_cost_entries' => ['state_before_dispute'],
        'sales_channel_events' => ['charge_key', 'duplicate_of_id'],
        'external_order_lines' => ['refunded_total', 'refunded_tax'],
        'operational_cost_reconciliations' => ['basis'],
        'sales_channel_product_mappings' => ['stock_share_mode', 'stock_share_value', 'stock_priority', 'allocation'],
        'inventory_source_policies' => ['stock_share_mode', 'stock_share_value', 'stock_priority'],
        'inventory_reservations' => ['sales_channel', 'account_id', 'applied_to_platform_at'],
    ];

    /** The same answer, asked of the database once: for what runs with every move of a shelf. */
    public static function isInPlace(): bool
    {
        return once(static fn (): bool => self::ready());
    }

    public static function ready(): bool
    {
        foreach (self::REQUIRED as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }
        foreach (self::REQUIRED_COLUMNS as $table => $columns) {
            if (!Schema::hasColumns($table, $columns)) {
                return false;
            }
        }

        return true;
    }
}
