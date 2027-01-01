<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** For which payment Odoo keeps units: they stay there as long as the store keeps them for it. Empty is kept for the shopper, as it was. */
return new class extends Migration
{
    private const HOLDS = 'odoo_stock_holds';

    public function up(): void
    {
        if (Schema::hasTable(self::HOLDS) && !Schema::hasColumn(self::HOLDS, 'attempt_id')) {
            Schema::table(self::HOLDS, static function (Blueprint $table): void {
                $table->string('attempt_id', 64)->nullable();
                $table->index('attempt_id', 'odoo_holds_attempt_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::HOLDS) && Schema::hasColumn(self::HOLDS, 'attempt_id')) {
            Schema::table(self::HOLDS, static function (Blueprint $table): void {
                $table->dropIndex('odoo_holds_attempt_idx');
                $table->dropColumn('attempt_id');
            });
        }
    }
};
