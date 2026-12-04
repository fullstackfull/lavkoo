<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A page's robots and meta row belongs to one storefront (A1-V2).
 *
 * A row carries the title, the description, the canonical address and the indexing directives of one page, and with six markets the same page is a
 * different page in each: the description of `/offers` in Kuwait is not the description of `/offers` in Riyadh, and the canonical address written for
 * one market points a search engine at another market's page. One row read by every market puts the Saudi shop's words, and its canonical, on the
 * Kuwaiti shop -- where a search engine keeps them.
 *
 * Additive: the column is nullable and appended without a position, no row that exists today is touched, and NULL keeps meaning what every row means
 * now -- the default storefront's. A country code means the row was written for that market and is read there and nowhere else, which is
 * `StorefrontMarketRows`' rule, the same one the coupons, the themes, the shipping methods and the SEO redirects follow.
 *
 * The column carries no index: the table holds one row per page of one shop, is read a page at a time and is cached whole. On MySQL and MariaDB it is
 * compared byte for byte (ascii_bin), as PHP compares it, like the country of a redirect.
 */
return new class extends Migration {
    private const TABLE = 'robots_meta_contents';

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
     * Dropping the column would turn a row written for one market into a row of the default storefront, which would then put that market's title,
     * description and canonical on the live Saudi shop. It is refused while a row names a country: delete those rows first.
     */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException('Robots and meta rows of another storefront exist. Rolling this migration back would make them rows of the default storefront.');
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropColumn(self::COLUMN);
        });
    }
};
