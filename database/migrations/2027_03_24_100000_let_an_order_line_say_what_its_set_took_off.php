<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The part of an order line's `discount` that came from a set of products bought together.
 *
 * It is inside `discount` already, and no reader adds it to anything. It is kept so that an edit of the order, which works out the product's own
 * discount again, does not take the set's away from a customer who has it. Nullable and empty for every row that exists: those lines were sold
 * before a set took anything off.
 *
 * Twelve decimals, like the `discount` it is part of.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('order_details') && !Schema::hasColumn('order_details', 'bundle_discount')) {
            Schema::table('order_details', fn (Blueprint $table) => $table->decimal('bundle_discount', 21, 12)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('order_details', 'bundle_discount')) {
            Schema::table('order_details', fn (Blueprint $table) => $table->dropColumn('bundle_discount'));
        }
    }
};
