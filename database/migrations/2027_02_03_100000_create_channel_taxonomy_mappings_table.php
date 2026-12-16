<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What one of our categories, brands or product types is called on a sales channel, per channel and per market (H2-08, H2-09, H2-10).
 *
 * The module had a LOOKUP and no mapping: a draft carried a brand NAME and the connector asked the channel what that name is there, every
 * time, and a category or a product type was typed by hand per draft. So the same answer was looked up again for every listing, two
 * operators could type two different product types for one kind of product, and nothing recorded that "our Skin care" is category 1234 on
 * Trendyol in Kuwait and something else on Amazon in Saudi Arabia — because the same channel uses different ids in different countries,
 * which is exactly what the three criteria are about.
 *
 * One row says one thing: on THIS channel, in THIS market, our `local_id` of this `kind` is their `remote_id`. `market` names one market, and a row whose
 * market is the EMPTY STRING is the channel's answer wherever a market has no row of its own, so a shop that sells the same taxonomy everywhere writes
 * one row per channel rather than six.
 *
 * `local_id` is text, not a foreign key, on purpose: a category and a brand are rows of this platform, but a PRODUCT TYPE has no local row
 * at all — it is the channel's own vocabulary — so its `local_id` is our category's id and the row says which of the channel's product
 * types that category's products are listed under. A foreign key would also tie this table to the installation dump's own ids, which the
 * module deliberately does not do anywhere else.
 *
 * **Additive and dormant.** The table starts empty, `gcc.sales_channels.taxonomy_mapping.enabled` ships off, and nothing reads it in
 * either state until an operator fills it: every draft, every brand lookup and every product type behaves exactly as it does today.
 */
return new class extends Migration
{
    private const TABLE = 'channel_taxonomy_mappings';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('channel', 32);
            // The empty string means "wherever this channel has no row for the market": the answer for a shop whose taxonomy is the same
            // everywhere. NOT NULL, because a NULL is never equal to another NULL in MySQL or MariaDB, so the unique key below would not
            // stop two different remote ids being recorded for one local id -- `products.storefront_country` spells it the same way.
            $table->char('market', 2)->default('');
            // brand or product_type. A `category` kind was removed in round 23: ChannelTaxonomyMap says why nothing could read it.
            $table->string('kind', 16);
            $table->string('local_id', 64);
            $table->string('remote_id', 191);
            // What the channel calls it, for a person reading the screen. Never matched on: ids are the key, labels are words.
            $table->string('remote_label', 191)->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'market', 'kind', 'local_id'], 'channel_taxonomy_one_answer_unique');
            $table->index(['channel', 'kind'], 'channel_taxonomy_channel_kind_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
