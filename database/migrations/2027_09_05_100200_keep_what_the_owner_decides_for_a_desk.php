<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Three answers only the owner can give for an account of a carrier. Null is "not decided yet", and nothing is taken for granted. Additive and guarded. */
return new class extends Migration
{
    private const COLUMNS = ['goods_belong_to', 'tax_in_charges', 'storage_bills_by'];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasTable('carrier_desks') && !Schema::hasColumn('carrier_desks', $column)) {
                Schema::table('carrier_desks', static function (Blueprint $table) use ($column): void {
                    $table->string($column, 24)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('carrier_desks', $column)) {
                Schema::table('carrier_desks', static function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
