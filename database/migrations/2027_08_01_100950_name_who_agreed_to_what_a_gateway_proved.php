<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A country counts as proved when a second person read the proof. This says who that was. */
return new class extends Migration
{
    private const ABILITIES = 'payment_gateway_abilities';

    public function up(): void
    {
        if (Schema::hasTable(self::ABILITIES) && !Schema::hasColumn(self::ABILITIES, 'approved_by')) {
            Schema::table(self::ABILITIES, static fn (Blueprint $table) => $table->unsignedBigInteger('approved_by')->nullable());
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::ABILITIES) || !Schema::hasColumn(self::ABILITIES, 'approved_by')) {
            return;
        }
        if (DB::table(self::ABILITIES)->whereNotNull('approved_by')->exists()) {
            throw new RuntimeException('Somebody agreed to what a gateway proved. Rolling this migration back would forget who.');
        }
        Schema::table(self::ABILITIES, static fn (Blueprint $table) => $table->dropColumn('approved_by'));
    }
};
