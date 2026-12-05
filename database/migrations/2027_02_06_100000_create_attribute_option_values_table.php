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
 * shows when the two differ, and `market` names the one market a value belongs to (a Kuwaiti size chart) while the EMPTY STRING means it is
 * offered in all of them.
 *
 * `market` is NOT NULL for the same reason `products.storefront_country` is: in MySQL and MariaDB a NULL is never equal to another NULL, so
 * a unique key over a nullable column does not stop two identical rows -- measured, two `(attribute, NULL, 'XL')` rows both insert -- and
 * "one answer per attribute and market" would then be enforced by nothing but a check in PHP that two requests can both pass.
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
            // The empty string means "offered wherever this attribute is offered": the answer for a shop whose values are the same in
            // every market. Not nullable, so the unique key below really is unique -- see the note above.
            $table->char('market', 2)->default('');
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
