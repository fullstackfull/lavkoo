<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The part of a page a product was taken from, kept with it in the basket and on the line of its order. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('carts') && !Schema::hasColumn('carts', 'came_from')) {
            Schema::table('carts', static function (Blueprint $table): void {
                $table->string('came_from', 120)->nullable();
            });
        }
        if (Schema::hasTable('order_details') && !Schema::hasColumn('order_details', 'came_from')) {
            Schema::table('order_details', static function (Blueprint $table): void {
                $table->string('came_from', 120)->nullable()->index('order_details_came_from_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('carts', 'came_from')) {
            Schema::table('carts', static function (Blueprint $table): void {
                $table->dropColumn('came_from');
            });
        }
        if (Schema::hasColumn('order_details', 'came_from')) {
            Schema::table('order_details', static function (Blueprint $table): void {
                $table->dropIndex('order_details_came_from_idx');
            });
            Schema::table('order_details', static function (Blueprint $table): void {
                $table->dropColumn('came_from');
            });
        }
    }
};
