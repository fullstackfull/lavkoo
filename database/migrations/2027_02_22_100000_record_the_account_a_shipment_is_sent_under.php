<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which of a carrier's accounts a shipment was SENT under, so that everything asked about it afterwards is asked of that account (m:930).
 *
 * A carrier that serves two countries is one adapter with two accounts (`2026_12_23_100000`). The account is chosen once, when the order is
 * placed, and it is written on the shipment when that is made from the order's lines: its request, its label, its status, its cancellation and
 * the search for an order nobody answered about are that company's to ask, whatever is configured by then. The country is written beside the id
 * because the id alone says nothing once the row is gone, and because an account that no longer exists has to be NAMED to be refused.
 *
 * An empty id is a shipment sent before this was recorded, and it is read as the platform-wide account, which is the only one there was. Nothing
 * here fills one in.
 *
 * The same pair is kept on what an account sent US (`provider_fulfillment_events`): a carrier's call is the word of the account whose secret
 * signed it, and it is applied later, when only the row can still say whose it was. What we asked (`provider_api_logs`) keeps the id alone, and
 * only of a country's own account. None of them is a foreign key: a record has to outlive the account it names.
 *
 * **A carrier's reference is unique within one account and no wider.** Two companies are two customers of the same carrier, and each is given
 * its order numbers from the beginning. The key therefore carries the country of the account, `''` for the platform-wide one, and `''` rather than
 * NULL for the reason every other such key has: two NULLs are different to MySQL and MariaDB, and the key would stop refusing a reference twice.
 *
 * Rolling back is refused while anything names a country's own account: which one it was cannot be worked out again. A record of the platform-wide
 * account loses nothing by it, because a record that names no account is read as that one.
 */
return new class extends Migration {
    private const SHIPMENTS = 'provider_fulfillments';

    private const EVENTS = 'provider_fulfillment_events';

    private const CALLS = 'provider_api_logs';

    private const ACCOUNT = 'fulfillment_account_id';

    private const ACCOUNT_COUNTRY = 'fulfillment_account_country';

    private const PLATFORM_WIDE = '';

    private const SHIPMENTS_INDEX = 'pf_fulfillment_account_index';

    private const CALLS_INDEX = 'pal_fulfillment_account_index';

    /** The key as `2026_11_05_100000` created it, which this widens. */
    private const REFERENCE_UNIQUE_BEFORE = 'pf_provider_reference_unique';

    private const REFERENCE_UNIQUE_AFTER = 'pf_provider_account_reference_unique';

    public function up(): void
    {
        $this->addAccountTo(self::SHIPMENTS, self::SHIPMENTS_INDEX);
        $this->addAccountTo(self::EVENTS);
        $this->addAccountTo(self::CALLS, self::CALLS_INDEX);
        $this->addCountryTo(self::SHIPMENTS);
        $this->addCountryTo(self::EVENTS);

        if (!Schema::hasTable(self::SHIPMENTS)) {
            return;
        }

        // The narrow key goes only once the wide one is there, so there is no window in which one reference could be stored twice.
        if (!$this->hasIndex(self::SHIPMENTS, self::REFERENCE_UNIQUE_AFTER)) {
            Schema::table(self::SHIPMENTS, function (Blueprint $table): void {
                $table->unique(['provider', self::ACCOUNT_COUNTRY, 'provider_reference'], self::REFERENCE_UNIQUE_AFTER);
            });
        }

        if ($this->hasIndex(self::SHIPMENTS, self::REFERENCE_UNIQUE_BEFORE)) {
            Schema::table(self::SHIPMENTS, function (Blueprint $table): void {
                $table->dropUnique(self::REFERENCE_UNIQUE_BEFORE);
            });
        }
    }

    public function down(): void
    {
        foreach ([self::SHIPMENTS, self::EVENTS, self::CALLS] as $table) {
            if ($this->namesACountrysOwnAccount($table)) {
                throw new RuntimeException("Rows of {$table} name the account they went through. Rolling back would forget which.");
            }
        }

        if (Schema::hasColumn(self::SHIPMENTS, self::ACCOUNT_COUNTRY)) {
            if (!$this->hasIndex(self::SHIPMENTS, self::REFERENCE_UNIQUE_BEFORE)) {
                Schema::table(self::SHIPMENTS, function (Blueprint $table): void {
                    $table->unique(['provider', 'provider_reference'], self::REFERENCE_UNIQUE_BEFORE);
                });
            }

            if ($this->hasIndex(self::SHIPMENTS, self::REFERENCE_UNIQUE_AFTER)) {
                Schema::table(self::SHIPMENTS, function (Blueprint $table): void {
                    $table->dropUnique(self::REFERENCE_UNIQUE_AFTER);
                });
            }

            $this->dropCountryFrom(self::SHIPMENTS);
        }

        $this->dropCountryFrom(self::EVENTS);
        $this->dropAccountFrom(self::SHIPMENTS, self::SHIPMENTS_INDEX);
        $this->dropAccountFrom(self::EVENTS);
        $this->dropAccountFrom(self::CALLS, self::CALLS_INDEX);
    }

    private function addAccountTo(string $table, ?string $index = null): void
    {
        if (!Schema::hasTable($table) || Schema::hasColumn($table, self::ACCOUNT)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($index): void {
            $blueprint->unsignedBigInteger(self::ACCOUNT)->nullable();

            if ($index !== null) {
                $blueprint->index(self::ACCOUNT, $index);
            }
        });
    }

    private function addCountryTo(string $table): void
    {
        if (!Schema::hasTable($table) || Schema::hasColumn($table, self::ACCOUNT_COUNTRY)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $column = $blueprint->char(self::ACCOUNT_COUNTRY, 2)->default(self::PLATFORM_WIDE);

            // Compared byte for byte, as every other market column of this platform is.
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $column->charset('ascii')->collation('ascii_bin');
            }
        });
    }

    /** What we asked names a country's own account by its id alone; the other two name every account, and the country tells which is which. */
    private function namesACountrysOwnAccount(string $table): bool
    {
        return match (true) {
            Schema::hasColumn($table, self::ACCOUNT_COUNTRY) => DB::table($table)->where(self::ACCOUNT_COUNTRY, '<>', self::PLATFORM_WIDE)->exists(),
            Schema::hasColumn($table, self::ACCOUNT) && $table === self::CALLS => DB::table($table)->whereNotNull(self::ACCOUNT)->exists(),
            default => false,
        };
    }

    private function dropCountryFrom(string $table): void
    {
        if (!Schema::hasColumn($table, self::ACCOUNT_COUNTRY)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->dropColumn(self::ACCOUNT_COUNTRY);
        });
    }

    private function dropAccountFrom(string $table, ?string $index = null): void
    {
        if (!Schema::hasColumn($table, self::ACCOUNT)) {
            return;
        }

        if ($index !== null && $this->hasIndex($table, $index)) {
            Schema::table($table, function (Blueprint $blueprint) use ($index): void {
                $blueprint->dropIndex($index);
            });
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->dropColumn(self::ACCOUNT);
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn (array $index): bool => $index['name'] === $name);
    }
};
