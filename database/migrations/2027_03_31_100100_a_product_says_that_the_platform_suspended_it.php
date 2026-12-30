<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A suspension by the platform is a fact of its own, and no longer looks like a product its shop switched off.
 *
 * Who suspended it and why stays in `product_moderation_events`. A product whose last decision was a suspension, and which is still off sale, is
 * marked with the moment of that decision; one that is on sale again is left as it is, because nothing says who put it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('products') || Schema::hasColumn('products', 'suspended_at')) {
            return;
        }

        Schema::table('products', static function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable();
        });

        if (!Schema::hasTable('product_moderation_events')) {
            return;
        }

        DB::table('product_moderation_events')->select('product_id')->where('action', 'suspended')->distinct()->orderBy('product_id')->chunk(500, static function ($products): void {
            foreach ($products as $product) {
                $last = DB::table('product_moderation_events')->where('product_id', $product->product_id)->orderByDesc('id')->first();

                if ($last->action === 'suspended') {
                    DB::table('products')->where(['id' => $product->product_id, 'status' => 0])->update(['suspended_at' => $last->created_at ?? now()]);
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'suspended_at')) {
            Schema::table('products', static function (Blueprint $table): void {
                $table->dropColumn('suspended_at');
            });
        }
    }
};
