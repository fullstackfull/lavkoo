<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The market of six kinds of row the first shop was set up with (A1-10): the bank account an offline payment is sent to, the way a seller is paid out, the
 * top-up bonus, the countries and post codes a shop delivers to, and its tracking scripts. Each table held one set for the whole platform, so a second market
 * would have shown its customers the first one's bank account.
 *
 * `storefront_country` is empty on every row of before, and an empty one is the default storefront's (App\Services\Storefront\StorefrontMarketRows): nothing
 * written so far changes hands, and nothing reads the column while storefronts are off. No row is rewritten and no index is added; each table holds a few
 * rows.
 */
return new class extends Migration {
    private const TABLES = [
        'offline_payment_methods', 'withdrawal_methods', 'add_fund_bonus_categories', 'delivery_country_codes', 'delivery_zip_codes', 'analytic_scripts',
    ];

    private const COLUMN = 'storefront_country';

    public function up(): void
    {
        if (Schema::hasTable('offline_payment_methods') && !Schema::hasColumn('offline_payment_methods', 'storefront_country')) {
            Schema::table('offline_payment_methods', fn (Blueprint $table) => $this->comparedByteForByte($table->char('storefront_country', 2)->nullable()));
        }

        if (Schema::hasTable('withdrawal_methods') && !Schema::hasColumn('withdrawal_methods', 'storefront_country')) {
            Schema::table('withdrawal_methods', fn (Blueprint $table) => $this->comparedByteForByte($table->char('storefront_country', 2)->nullable()));
        }

        if (Schema::hasTable('add_fund_bonus_categories') && !Schema::hasColumn('add_fund_bonus_categories', 'storefront_country')) {
            Schema::table('add_fund_bonus_categories', fn (Blueprint $table) => $this->comparedByteForByte($table->char('storefront_country', 2)->nullable()));
        }

        if (Schema::hasTable('delivery_country_codes') && !Schema::hasColumn('delivery_country_codes', 'storefront_country')) {
            Schema::table('delivery_country_codes', fn (Blueprint $table) => $this->comparedByteForByte($table->char('storefront_country', 2)->nullable()));
        }

        if (Schema::hasTable('delivery_zip_codes') && !Schema::hasColumn('delivery_zip_codes', 'storefront_country')) {
            Schema::table('delivery_zip_codes', fn (Blueprint $table) => $this->comparedByteForByte($table->char('storefront_country', 2)->nullable()));
        }

        if (Schema::hasTable('analytic_scripts') && !Schema::hasColumn('analytic_scripts', 'storefront_country')) {
            Schema::table('analytic_scripts', fn (Blueprint $table) => $this->comparedByteForByte($table->char('storefront_country', 2)->nullable()));
        }
    }

    /** On MySQL and MariaDB a market is compared as PHP compares it, like every other market column; SQLite does so already and has no such collation. */
    private function comparedByteForByte(ColumnDefinition $column): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $column->charset('ascii')->collation('ascii_bin');
        }
    }

    /** Without the column a market's row becomes the default storefront's -- its bank account shown to another country's customers -- so nothing is dropped while a row names one. */
    public function down(): void
    {
        $holding = array_filter(self::TABLES, static fn (string $table): bool => Schema::hasTable($table) && Schema::hasColumn($table, self::COLUMN));

        foreach ($holding as $table) {
            if (DB::table($table)->whereNotNull(self::COLUMN)->exists()) {
                throw new RuntimeException("Rows of {$table} name a market. Remove them before rolling this migration back, or they become the default storefront's.");
            }
        }

        foreach ($holding as $table) {
            Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropColumn(self::COLUMN));
        }
    }
};
