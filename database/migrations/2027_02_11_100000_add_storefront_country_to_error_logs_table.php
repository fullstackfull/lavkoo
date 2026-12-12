<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An address that was asked for and not found belongs to the market it was asked in (A1-V2).
 *
 * A row of this table is one 404: the address, how many times it has been asked for, and the redirect an operator wrote for it. With six markets the
 * same address is a different page in each, so `/offers` not found in Kuwait is not `/offers` not found in Riyadh -- and the table could not say which
 * of them a row was. Two things followed from that, and both are live rather than theoretical:
 *
 *  - the hit count of one market's broken link was the hit count of every market's, so the number an operator decides by was the sum of six shops;
 *  - and the redirect written for one market was applied to all of them, by {@see \App\Exceptions\Handler::render}, with a 301 -- which is the harm
 *    `2026_12_26_100000` gave the `redirects` table a market to prevent, through the OTHER redirect path on this platform.
 *
 * Additive: the column is nullable and appended without a position, no row that exists today is touched, and NULL keeps meaning what every row means
 * now -- the default storefront's. A country code means the 404 was recorded in that market, and its redirect is applied there and nowhere else,
 * which is `StorefrontMarketRows`' rule, the same one the coupons, the themes, the shipping methods, the SEO redirects and the page meta follow.
 *
 * The column carries no index: the table is read one address at a time by `url`, and a market narrows a lookup that has already found at most a
 * handful of rows. On MySQL and MariaDB it is compared byte for byte (ascii_bin), as PHP compares it, like the country of a redirect.
 */
return new class extends Migration {
    private const TABLE = 'error_logs';

    private const COLUMN = 'storefront_country';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $column = $table->char(self::COLUMN, 2)->nullable();

                if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $column->charset('ascii')->collation('ascii_bin');
                }
            });
        }
    }

    /**
     * Dropping the column would turn a 404 recorded in one market into a 404 of the default storefront, and its redirect into a redirect of the live
     * Saudi shop -- which would then send a Saudi visitor to a page written for another market. It is refused while a row names a country: delete
     * those rows first.
     */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException('Error logs of another storefront exist. Rolling this migration back would make them error logs of the default storefront.');
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropColumn(self::COLUMN);
        });
    }
};
