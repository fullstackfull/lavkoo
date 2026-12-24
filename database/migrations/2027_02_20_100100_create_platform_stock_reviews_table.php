<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A platform operator may ask a seller to review the stock of one of their products (GCC-20 level 2, L2-2).
 *
 * A REQUEST and never a write of stock: the row says who asked, about which product, in which market and for which company, and the seller still
 * decides what the shelf says. Nothing of this table is read by the catalogue, the checkout or any figure -- it is a message board between a platform
 * operator and a shop, and the one thing it changes is that the ask is recorded rather than made by telephone.
 *
 * **Its rate limit is the table's own shape and not a counter**: `product_id` is UNIQUE while the request is open, so one product cannot be asked
 * about twice over while the first ask stands, whoever asks. That is stricter than a count per hour and needs no clock: a seller is asked once, and
 * asked again only once somebody has closed the first ask. (A closed request keeps its row -- `closed_at` -- so the asking is a record and not a
 * queue; the unique index is on the OPEN rows, which on SQLite and MySQL alike is a partial index this migration does not try to express, so the
 * service holds the rule and `PlatformStockReviews` is where it is enforced. The column is indexed for that read.)
 *
 * The market and the company are COPIED from the product rather than joined at read time, because a product may be moved to another market after the
 * ask and the ask was made about the market it was in. That is the same reason an order keeps a snapshot of its storefront.
 */
return new class extends Migration {
    private const TABLE = 'platform_stock_reviews';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->unsignedBigInteger('seller_id');

            $market = $table->char('storefront_country', 2);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $market->charset('ascii')->collation('ascii_bin');
            }

            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->unsignedBigInteger('requested_by');
            $table->timestamp('requested_at');

            // What the operator wrote, if anything. It is shown to the seller and to the next operator, and nothing acts on it.
            $table->text('note')->nullable();

            // When somebody closed the ask, and who. Both empty while it is open, which is what the open-request rule reads.
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();

            $table->timestamps();

            $table->index(['storefront_country', 'closed_at'], 'platform_stock_reviews_market_open_index');
        });
    }

    /** The table and its rows go: it holds no figure any other table depends on, and an ask nobody can see is not a record worth keeping half of. */
    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
