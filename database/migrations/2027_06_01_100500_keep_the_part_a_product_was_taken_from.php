<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The part of a page a product was taken from, kept with it in the basket and on the line of its order. */
return new class extends Migration
{
    private const TABLES = ['carts', 'order_details'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && !Schema::hasColumn($name, 'came_from')) {
                Schema::table($name, static function (Blueprint $table) use ($name): void {
                    $table->string('came_from', 120)->nullable();
                    if ($name === 'order_details') {
                        $table->index('came_from', 'order_details_came_from_idx');
                    }
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'came_from')) {
                Schema::table($name, static function (Blueprint $table) use ($name): void {
                    if ($name === 'order_details') {
                        $table->dropIndex('order_details_came_from_idx');
                    }
                    $table->dropColumn('came_from');
                });
            }
        }
    }
};
