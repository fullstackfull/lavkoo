<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One seller id, one account per storefront, and the company each account sells for (H2-06).
 *
 * Two things the account has never carried. The first is the storefront country as a COLUMN: it has been a setting
 * (`ChannelSettings::MARKET`) since M-744, which is where an operator declares it and where it is validated against the account's own
 * marketplace, and a setting cannot be part of a unique key. The second is the legal entity -- the company whose books the account's orders
 * and costs belong in, which until now had no record on the account at all, so every channel order of every market was implicitly the Saudi
 * company's.
 *
 * **The key is why the column exists.** `sca_channel_env_external_unique` was (channel, environment, external_account_id), so one Trendyol
 * seller id was ONE account for the whole platform: a merchant selling as the same seller in Saudi Arabia and the United Arab Emirates
 * could not have an account for each, and the second was refused by the database with no way round it. The key is now
 * (channel, environment, external_account_id, storefront_country), so the same seller id is one account PER MARKET and two markets of one
 * seller can each keep their own credentials, their own approvals and their own go-live moment -- the same shape `integration_settings`
 * took for a carrier serving two countries in `2026_12_23_100000`.
 *
 * **Empty string, not NULL**, for the reason that migration records: MySQL and MariaDB count two NULLs as DIFFERENT in a unique key, so
 * `(channel, environment, seller, NULL)` could be stored twice and the key that stops one seller id being connected twice would have
 * quietly stopped biting. `''` is "this account names no market", which is every account before anybody declares one, and two such accounts
 * of one seller id still collide exactly as they do today.
 *
 * Nothing is backfilled here. Every existing row takes `''` and keeps answering through `ChannelAccountCountry`'s derivation, which is what
 * reads an account's market today; `sales-channels:account-market-backfill` writes the derived answer into the column when somebody chooses
 * to, and `ChannelAccountService` writes it on every save from then on.
 *
 * Rolling back is refused once a row names a market or a company: the narrow key cannot be put back while two accounts share a seller id,
 * and dropping the column would forget which market each belonged to.
 */
return new class extends Migration {
    private const TABLE = 'sales_channel_accounts';

    private const MARKET = 'storefront_country';

    private const ENTITY = 'legal_entity_id';

    private const ENTITY_INDEX = 'sales_channel_accounts_legal_entity_id_index';

    /** "This account names no market": every row before anybody declares one. */
    private const NO_MARKET = '';

    /** The key as `2026_11_07_100100` created it, which this widens. */
    private const UNIQUE_BEFORE = 'sca_channel_env_external_unique';

    private const UNIQUE_AFTER = 'sca_channel_env_external_country_unique';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, self::MARKET)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $column = $table->char(self::MARKET, 2)->default(self::NO_MARKET);

                // Compared byte for byte, as every other market column of this platform is.
                if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $column->charset('ascii')->collation('ascii_bin');
                }
            });
        }

        if (!Schema::hasColumn(self::TABLE, self::ENTITY)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                // No foreign key, for the reason the sales-channel tables give: nothing here points at the platform's own tables, so an
                // account survives a registry this installation has not migrated yet.
                $table->unsignedBigInteger(self::ENTITY)->nullable()->index();
            });
        }

        if ($this->hasIndex(self::UNIQUE_AFTER)) {
            return;
        }

        // The wide key goes on first, so there is no window in which one seller id could be connected twice.
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unique(['channel', 'environment', 'external_account_id', self::MARKET], self::UNIQUE_AFTER);
        });

        if ($this->hasIndex(self::UNIQUE_BEFORE)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropUnique(self::UNIQUE_BEFORE);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $this->refuseToForgetWhoSellsWhere();

        if (Schema::hasColumn(self::TABLE, self::MARKET)) {
            if (!$this->hasIndex(self::UNIQUE_BEFORE)) {
                Schema::table(self::TABLE, function (Blueprint $table): void {
                    $table->unique(['channel', 'environment', 'external_account_id'], self::UNIQUE_BEFORE);
                });
            }

            if ($this->hasIndex(self::UNIQUE_AFTER)) {
                Schema::table(self::TABLE, function (Blueprint $table): void {
                    $table->dropUnique(self::UNIQUE_AFTER);
                });
            }

            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropColumn(self::MARKET);
            });
        }

        if (Schema::hasColumn(self::TABLE, self::ENTITY)) {
            // The index goes first: SQLite rebuilds the table on a dropped column and refuses while an index still names it.
            if ($this->hasIndex(self::ENTITY_INDEX)) {
                Schema::table(self::TABLE, function (Blueprint $table): void {
                    $table->dropIndex(self::ENTITY_INDEX);
                });
            }

            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropColumn(self::ENTITY);
            });
        }
    }

    private function refuseToForgetWhoSellsWhere(): void
    {
        if (Schema::hasColumn(self::TABLE, self::MARKET) && DB::table(self::TABLE)->where(self::MARKET, '<>', self::NO_MARKET)->exists()) {
            throw new RuntimeException('Channel accounts name the market they sell in. Rolling this migration back would forget which, and refuse the second account of a seller id that sells in two.');
        }

        if (Schema::hasColumn(self::TABLE, self::ENTITY) && DB::table(self::TABLE)->whereNotNull(self::ENTITY)->exists()) {
            throw new RuntimeException('Channel accounts name the company they sell for. Rolling this migration back would forget which company each account books its orders under.');
        }
    }

    private function hasIndex(string $name): bool
    {
        return collect(Schema::getIndexes(self::TABLE))->contains(fn (array $index): bool => $index['name'] === $name);
    }
};
