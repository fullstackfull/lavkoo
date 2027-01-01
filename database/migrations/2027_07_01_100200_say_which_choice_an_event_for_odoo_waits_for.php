<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('odoo_events') && !Schema::hasColumn('odoo_events', 'waits_for')) {
            Schema::table('odoo_events', static function (Blueprint $table): void {
                $table->string('waits_for', 80)->nullable()->index()->comment('the choice of a person that lets it go on');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('odoo_events') && Schema::hasColumn('odoo_events', 'waits_for')) {
            Schema::table('odoo_events', static function (Blueprint $table): void {
                $table->dropIndex(['waits_for']);
            });
            Schema::table('odoo_events', static function (Blueprint $table): void {
                $table->dropColumn('waits_for');
            });
        }
    }
};
