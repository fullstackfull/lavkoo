<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A supplier can give a shop more accounts than one in the same country, each with its own sign-in, goods, stock and prices.
 *
 * `integration_settings` held one row to a (provider, country). `account_key` is '' for the account a country has always had, so every row there
 * is today stays what it is and every reader that asks by country finds it; a further account carries a key of its own and is only ever asked for
 * by its id. What an account lists carries `account_id`: 0 for the account the row's country names, as today, and the id of the row for a further
 * one. Two accounts number their items from the same beginning, so the keys that stop a doubled row carry it as well.
 *
 * 0 and '' and not NULL, because MySQL and MariaDB count two NULLs as different in a unique key.
 *
 * Rolling back is refused once a further account exists: which row was whose could not be worked out again.
 */
return new class extends Migration {
    private const ACCOUNTS = 'integration_settings';

    private const ACCOUNT_KEY = 'account_key';

    private const ACCOUNT_ID = 'account_id';

    private const ACCOUNTS_BEFORE = ['integration_settings_provider_country_unique', ['provider', 'country']];

    private const ACCOUNTS_AFTER = ['integration_settings_provider_country_key_unique', ['provider', 'country', self::ACCOUNT_KEY]];

    /** Each list's own key: [its name today, its name once it carries the account, its columns today]. */
    private const LISTS = [
        'provider_catalog_items' => ['pci_provider_country_external_unique', 'pci_provider_account_external_unique', ['provider', 'country', 'external_id']],
        'provider_product_mappings' => ['ppm_provider_country_external_unique', 'ppm_provider_account_external_unique', ['provider', 'country', 'external_id', 'external_variant_id']],
        'provider_sync_states' => ['provider_sync_states_country_unique', 'provider_sync_states_account_unique', ['provider', 'country', 'capability']],
    ];

    public function up(): void
    {
        if (Schema::hasColumn(self::ACCOUNTS, 'country')) {
            if (!Schema::hasColumn(self::ACCOUNTS, self::ACCOUNT_KEY)) {
                Schema::table(self::ACCOUNTS, function (Blueprint $table): void {
                    $table->string(self::ACCOUNT_KEY, 40)->default('');
                });
            }
            $this->replaceUnique(self::ACCOUNTS, self::ACCOUNTS_BEFORE, self::ACCOUNTS_AFTER);
        }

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
        if (Schema::hasColumn(self::ACCOUNTS, self::ACCOUNT_KEY) && DB::table(self::ACCOUNTS)->where(self::ACCOUNT_KEY, '<>', '')->exists()) {
            throw new RuntimeException('A carrier has a further account in a country. Rolling this migration back would forget whose rows are whose.');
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

        if (Schema::hasColumn(self::ACCOUNTS, self::ACCOUNT_KEY)) {
            $this->replaceUnique(self::ACCOUNTS, self::ACCOUNTS_AFTER, self::ACCOUNTS_BEFORE);
            Schema::table(self::ACCOUNTS, function (Blueprint $table): void {
                $table->dropColumn(self::ACCOUNT_KEY);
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
