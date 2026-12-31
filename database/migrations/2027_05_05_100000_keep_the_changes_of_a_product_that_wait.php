<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a seller wants to be different on a product that is already approved. It stands beside the product, which stays on sale as it was approved,
 * until the administration accepts it or refuses it with a reason. One row waits for a product at most.
 *
 * **Additive.** One new table, empty: nothing is looked at before the owner chooses which parts are.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('product_changes')) {
            return;
        }

        Schema::create('product_changes', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id')->index('product_changes_of_a_seller_index');
            $table->string('state', 12)->default('waiting');
            $table->json('before');
            $table->json('after');
            $table->string('source', 12)->default('panel');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('sent_at');
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'sent_at'], 'product_changes_that_wait_index');
            $table->index(['product_id', 'state'], 'product_changes_of_a_product_index');
        });
    }

    /** What a seller wrote and what was answered exists nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        if (Schema::hasTable('product_changes') && DB::table('product_changes')->exists()) {
            throw new RuntimeException('The changes the sellers asked for are kept in product_changes. Rolling this migration back would lose them.');
        }

        Schema::dropIfExists('product_changes');
    }
};
