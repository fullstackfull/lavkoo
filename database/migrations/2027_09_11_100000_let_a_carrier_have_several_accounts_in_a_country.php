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

    /** Each list's own key: [its name today, its name once it carries the account, its columns today]. */
    private const LISTS = [
        'provider_catalog_items' => ['pci_provider_country_external_unique', 'pci_provider_account_external_unique', ['provider', 'country', 'external_id']],
        'provider_product_mappings' => ['ppm_provider_country_external_unique', 'ppm_provider_account_external_unique', ['provider', 'country', 'external_id', 'external_variant_id']],
        'provider_sync_states' => ['provider_sync_states_country_unique', 'provider_sync_states_account_unique', ['provider', 'country', 'capability']],
    ];

    public function up(): void
    {
        foreach (self::LISTS as $list => [$before, $after, $columns]) {
            if (!Schema::hasColumn($list, 'country')) {
                continue;
            }
            if (!Schema::hasColumn($list, self::ACCOUNT_ID)) {
                Schema::table($list, function (Blueprint $table): void {
                    $table->unsignedBigInteger(self::ACCOUNT_ID)->default(0);
                });
            }
            $this->replaceUnique($list, [$before, $columns], [$after, [...$columns, self::ACCOUNT_ID]]);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::LISTS) as $list) {
            if (Schema::hasColumn($list, self::ACCOUNT_ID) && DB::table($list)->where(self::ACCOUNT_ID, '<>', 0)->exists()) {
                throw new RuntimeException("Rows of {$list} are a further account's. Rolling this migration back would forget whose.");
            }
        }

        foreach (self::LISTS as $list => [$before, $after, $columns]) {
            if (!Schema::hasColumn($list, self::ACCOUNT_ID)) {
                continue;
            }
            $this->replaceUnique($list, [$after, []], [$before, $columns]);
            Schema::table($list, function (Blueprint $table): void {
                $table->dropColumn(self::ACCOUNT_ID);
            });
        }
    }

    /**
     * The old key goes only once the new one is there, so there is no window in which a row could be stored twice.
     *
     * @param array{string, list<string>} $old
     * @param array{string, list<string>} $new
     */
    private function replaceUnique(string $table, array $old, array $new): void
    {
        if (!$this->hasIndex($table, $new[0])) {
            Schema::table($table, static function (Blueprint $blueprint) use ($new): void {
                $blueprint->unique($new[1], $new[0]);
            });
        }

        if ($this->hasIndex($table, $old[0])) {
            Schema::table($table, static function (Blueprint $blueprint) use ($old): void {
                $blueprint->dropUnique($old[0]);
            });
        }
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(static fn (array $index): bool => $index['name'] === $name);
    }
};
