<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The register of markets: one row for each shop of the platform that was added from the panel, or whose name, clock, languages or address rules were
 * changed there. It only adds a table and seeds nothing: a platform with an empty register sells in the markets its configuration describes, and nothing
 * reads this table while GCC_DYNAMIC_MARKETS is off.
 *
 * `code` is the key every `storefront_country` column, path, header and cache holds, so it is unique and is never changed; `country` differs from it only
 * for a second shop in a country. A row says nothing about whether the market sells: that is the lifecycle's.
 */
return new class extends Migration {
    private const TABLE = 'markets';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();

            $codes = [$table->char('code', 2), $table->char('country', 2), $table->string('path', 32), $table->char('currency', 3)];
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                array_walk($codes, static fn ($column) => $column->charset('ascii')->collation('ascii_bin'));
            }

            $table->unsignedTinyInteger('decimals');
            $table->string('name', 100);
            $table->json('names')->nullable();
            $table->string('timezone', 64);

            // Null is "not said": the market then writes and presents what the platform does.
            $table->string('default_language', 10)->nullable();
            $table->json('languages')->nullable();

            // Null where nobody described the numbers of the country: nothing is then read as a number of it.
            $table->json('phone')->nullable();
            $table->string('postal_code_pattern', 191)->nullable();
            $table->string('address_places', 24)->nullable();

            $table->timestamp('retired_at')->nullable();
            $table->string('retired_by', 191)->nullable();
            $table->string('retired_reason', 191)->nullable();
            $table->string('created_by', 191);
            $table->string('updated_by', 191);
            $table->timestamps();

            $table->unique('code', 'markets_code_unique');
            $table->unique('path', 'markets_path_unique');
            $table->index('country', 'markets_country_index');
        });
    }

    /**
     * Refused while the table has rows: nothing else describes a market that was added from the panel, and its orders would lose the currency they were placed in.
     * Switching GCC_DYNAMIC_MARKETS off is the way back that loses nothing: docs/gcc/DYNAMIC-MARKETS.md.
     */
    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('The table holds markets. Switch GCC_DYNAMIC_MARKETS off instead, or copy its rows before removing it.');
        }

        Schema::dropIfExists(self::TABLE);
    }
};
