<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How the storage a company bills for no parcel is shared out, which only the owner decides, and how many units stood in a place on each day it was counted. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('carrier_desks') && !Schema::hasColumn('carrier_desks', 'storage_shared_by')) {
            Schema::table('carrier_desks', static function (Blueprint $table): void {
                $table->string('storage_shared_by', 24)->nullable();
            });
        }

        if (!Schema::hasTable('carrier_stock_days')) {
            Schema::create('carrier_stock_days', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                $table->string('place_code', 100);
                $table->string('sku', 150);
                $table->date('day');
                $table->unsignedInteger('units');
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'place_code', 'sku', 'day'], 'carrier_stock_days_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('carrier_stock_days');
        if (Schema::hasTable('carrier_desks') && Schema::hasColumn('carrier_desks', 'storage_shared_by')) {
            Schema::table('carrier_desks', static function (Blueprint $table): void {
                $table->dropColumn('storage_shared_by');
            });
        }
    }
};
