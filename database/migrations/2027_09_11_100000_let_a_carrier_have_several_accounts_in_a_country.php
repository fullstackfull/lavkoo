<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A supplier can give a shop more accounts than one in the same country, each with its own sign-in, goods, stock and prices.
 *
 * The accounts are rows of `carrier_accounts` (`2027_09_10_100000`). What an account lists carries its number in `account_id`, and 0 for the
 * account the row's country names, as every row is today. Two accounts number their items from the same beginning, so the keys that stop a
 * doubled row carry it as well.
 *
 * 0 and not NULL, because MySQL and MariaDB count two NULLs as different in a unique key.
 *
 * Rolling back is refused once a row is a further account's: whose it was could not be worked out again.
 */
return new class extends Migration {
    private const ACCOUNT_ID = 'account_id';

    private const TABLES = ['provider_catalog_items', 'provider_product_mappings', 'provider_sync_states'];

    /** Each table's own key: [its name today, its name once it carries the account, its columns today]. */
    private const KEYS = [
        'provider_catalog_items' => ['pci_provider_country_external_unique', 'pci_provider_account_external_unique', ['provider', 'country', 'external_id']],
        'provider_product_mappings' => ['ppm_provider_country_external_unique', 'ppm_provider_account_external_unique', ['provider', 'country', 'external_id', 'external_variant_id']],
        'provider_sync_states' => ['provider_sync_states_country_unique', 'provider_sync_states_account_unique', ['provider', 'country', 'capability']],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasColumn($table, 'country')) {
                continue;
            }
            if (!Schema::hasColumn($table, self::ACCOUNT_ID)) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->unsignedBigInteger(self::ACCOUNT_ID)->default(0);
                });
            }
            [$before, $after, $columns] = self::KEYS[$table];
            $this->replaceUnique(table: $table, old: $before, new: $after, columns: [...$columns, self::ACCOUNT_ID]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, self::ACCOUNT_ID) && DB::table($table)->where(self::ACCOUNT_ID, '<>', 0)->exists()) {
                throw new RuntimeException("Rows of {$table} are a further account's. Rolling this migration back would forget whose.");
            }
        }

        foreach (self::TABLES as $table) {
            if (!Schema::hasColumn($table, self::ACCOUNT_ID)) {
                continue;
            }
            [$before, $after, $columns] = self::KEYS[$table];
            $this->replaceUnique(table: $table, old: $after, new: $before, columns: $columns);
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn(self::ACCOUNT_ID);
            });
        }
    }

    /**
     * The old key goes only once the new one is there, so there is no window in which a row could be stored twice.
     *
     * @param list<string> $columns
     */
    private function replaceUnique(string $table, string $old, string $new, array $columns): void
    {
        if (!$this->hasIndex($table, $new)) {
            Schema::table($table, static function (Blueprint $blueprint) use ($columns, $new): void {
                $blueprint->unique($columns, $new);
            });
        }

        if ($this->hasIndex($table, $old)) {
            Schema::table($table, static function (Blueprint $blueprint) use ($old): void {
                $blueprint->dropUnique($old);
            });
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(static fn (array $index): bool => $index['name'] === $name);
    }
};
