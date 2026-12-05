<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The company and the currency of the platform's own wallet (E-17.3). `admin_wallets` has held exactly one row -- `admin_id` 1 -- since the platform
 * was built, so the commission, the inhouse earning, the delivery charge, the tax collected and the pending amount of every market would be added
 * into one set of figures the moment a second market sells. Riyals and dinars in one `inhouse_earning` is a number that means nothing.
 *
 * Additive: both columns are nullable and the row every installation already has keeps them empty, which is read as the platform's money in the
 * default market's company and the store's base currency -- what it has always been. Nothing writes either column until
 * `gcc.ledgers.platform_wallet_keyed_by_entity_and_currency` is switched on.
 *
 * The index is on `(admin_id, legal_entity_id, currency_code)` because that is how `App\Services\Marketplace\PlatformWalletChain` selects a chain's
 * row, and the booking of an order's earnings reads it before it writes.
 */
return new class extends Migration {
    private const TABLE = 'admin_wallets';

    private const ENTITY = 'legal_entity_id';

    private const CURRENCY = 'currency_code';

    private const INDEX = 'admin_wallets_admin_id_legal_entity_id_currency_code_index';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, self::ENTITY)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->unsignedBigInteger(self::ENTITY)->nullable());
        }

        if (!Schema::hasColumn(self::TABLE, self::CURRENCY)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->string(self::CURRENCY, 10)->nullable());
        }

        if (!Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->index(['admin_id', self::ENTITY, self::CURRENCY], self::INDEX));
        }
    }

    /** Dropping the columns would add the money of two companies or two currencies back together, which cannot be undone, so it is refused while any row names either. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach ([self::ENTITY, self::CURRENCY] as $column) {
            if (Schema::hasColumn(self::TABLE, $column) && DB::table(self::TABLE)->whereNotNull($column)->exists()) {
                throw new RuntimeException("The platform's own wallet is kept per company and currency. Rolling this migration back would add those figures together.");
            }
        }

        if (Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }

        foreach ([self::ENTITY, self::CURRENCY] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
