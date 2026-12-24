<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What one account of a carrier lists, what its items are mapped to, the spellings of its cities, and when it was last heard from (m:930).
 *
 * `2026_12_23_100000` gave a carrier an account and a city list per country and left the rest of what an account keeps under the carrier's code
 * alone. Two accounts number their items from the same beginning, so item 5 of the Kuwaiti one overwrote item 5 of the Saudi one, the same
 * item could be mapped in one country only, and one account's failed read was written over the other's success.
 *
 * `country` is the country of the ACCOUNT the row came from, `''` for the platform-wide one, exactly as on `integration_settings` and
 * `provider_cities`; every row there is today takes `''` from the default and stays the platform-wide account's. It is not the market of the
 * product a mapping points at: which countries an account serves is `ProviderConfig::servesTheShopOf()`, and it changes when an account is opened.
 *
 * Rolling back is refused once a row names a country, for the reason every other market column refuses it.
 */
return new class extends Migration {
    private const COLUMN = 'country';

    private const PLATFORM_WIDE = '';

    private const TABLES = ['provider_catalog_items', 'provider_product_mappings', 'provider_sync_states', 'provider_city_aliases', 'provider_city_sync_runs'];

    /**
     * Each table's own key: [its name as it was created, its name once it carries the country, the columns after `provider`]. The one table that
     * keeps a history has none.
     */
    private const KEYS = [
        'provider_catalog_items' => ['pci_provider_external_unique', 'pci_provider_country_external_unique', ['external_id']],
        'provider_product_mappings' => ['ppm_provider_external_unique', 'ppm_provider_country_external_unique', ['external_id', 'external_variant_id']],
        'provider_sync_states' => ['provider_sync_states_unique', 'provider_sync_states_country_unique', ['capability']],
        'provider_city_aliases' => ['provider_city_aliases_unique', 'provider_city_aliases_country_unique', ['alias']],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            $this->addCountryTo($table);

            if (isset(self::KEYS[$table]) && Schema::hasTable($table)) {
                [$before, $after, $columns] = self::KEYS[$table];
                $this->replaceUnique(table: $table, old: $before, new: $after, columns: ['provider', self::COLUMN, ...$columns]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, self::COLUMN) && DB::table($table)->where(self::COLUMN, '<>', self::PLATFORM_WIDE)->exists()) {
                throw new RuntimeException("Rows of {$table} belong to a country's own account. Rolling this migration back would forget which, and merge two accounts' lists into one.");
            }
        }

        foreach (self::TABLES as $table) {
            if (!Schema::hasColumn($table, self::COLUMN)) {
                continue;
            }

            if (isset(self::KEYS[$table])) {
                [$before, $after, $columns] = self::KEYS[$table];
                $this->replaceUnique(table: $table, old: $after, new: $before, columns: ['provider', ...$columns]);
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn(self::COLUMN);
            });
        }
    }

    private function addCountryTo(string $table): void
    {
        if (!Schema::hasTable($table) || Schema::hasColumn($table, self::COLUMN)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $column = $blueprint->char(self::COLUMN, 2)->default(self::PLATFORM_WIDE);

            // Compared byte for byte, as every other market column of this platform is.
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $column->charset('ascii')->collation('ascii_bin');
            }
        });
    }

    /**
     * The old key goes only once the new one is there, so there is no window in which a row could be stored twice.
     *
     * @param list<string> $columns
     */
    private function replaceUnique(string $table, string $old, string $new, array $columns): void
    {
        if (!$this->hasIndex($table, $new)) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $new): void {
                $blueprint->unique($columns, $new);
            });
        }

        if ($this->hasIndex($table, $old)) {
            Schema::table($table, function (Blueprint $blueprint) use ($old): void {
                $blueprint->dropUnique($old);
            });
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $index): bool => $index['name'] === $name);
    }
};
