<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The option values an attribute is normally offered with, recorded once instead of typed again on every product (B-18).
 *
 * An attribute -- Size, Colour, Voltage -- has a name in `attributes` and nothing else: its VALUES live only inside each product's
 * `choice_options` JSON, typed as free text into a tags field. So "XL", "X-L" and "xl " are three sizes on three products, a filter built
 * from them lists all three, and nobody can correct the spelling of a value once a hundred products carry it.
 *
 * One row here is one value an operator recorded for one attribute: `value` is what is written onto a product, `label` is what the screen
 * shows when the two differ, and `market` is nullable so a value may belong to one market (a Kuwaiti size chart) while a row with no market
 * is offered in all of them.
 *
 * **Additive and dormant.** The table starts empty and `gcc.catalog.option_values.enabled` ships off, so nothing reads it in either state
 * until an operator fills it. The product forms keep their free-text tags field exactly as it is -- recorded values are offered BESIDE it,
 * never instead of it -- so no existing product, variation, SKU or filter changes, and a value that is not on the list can still be typed.
 */
return new class extends Migration
{
    private const TABLE = 'attribute_option_values';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('attribute_id');
            // Null means "offered wherever this attribute is offered": the answer for a shop whose values are the same in every market.
            $table->char('market', 2)->nullable();
            // What is written onto the product. The product's own JSON keeps holding text, so this is text and not an id.
            $table->string('value', 191);
            // What a screen shows when it differs from the value; the value stands in when it is null.
            $table->string('label', 191)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();

            $table->unique(['attribute_id', 'market', 'value'], 'attribute_option_values_one_value_unique');
            $table->index(['attribute_id', 'is_active'], 'attribute_option_values_attribute_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
