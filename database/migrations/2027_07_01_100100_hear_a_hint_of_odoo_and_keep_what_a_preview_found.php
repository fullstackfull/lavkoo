<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = ['odoo_connections' => 'notice_key', 'odoo_cursors' => 'hinted_at', 'odoo_policies' => 'preview'];

    public function up(): void
    {
        if (Schema::hasTable('odoo_connections') && !Schema::hasColumn('odoo_connections', 'notice_key')) {
            Schema::table('odoo_connections', static function (Blueprint $table): void {
                $table->string('notice_key', 64)->nullable()->unique()->comment('digest of the key in the address Odoo sends its notices to');
            });
        }
        if (Schema::hasTable('odoo_cursors') && !Schema::hasColumn('odoo_cursors', 'hinted_at')) {
            Schema::table('odoo_cursors', static function (Blueprint $table): void {
                $table->timestamp('hinted_at')->nullable()->comment('something may have changed: read before it is due');
            });
        }
        if (Schema::hasTable('odoo_policies') && !Schema::hasColumn('odoo_policies', 'preview')) {
            Schema::table('odoo_policies', static function (Blueprint $table): void {
                $table->longText('preview')->nullable()->comment('what the last preview counted, and for which version of the policy');
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => $column) {
            if (!Schema::hasTable($name) || !Schema::hasColumn($name, $column)) {
                continue;
            }
            if ($column === 'notice_key') {
                Schema::table($name, static function (Blueprint $table) use ($column): void {
                    $table->dropUnique([$column]);
                });
            }
            Schema::table($name, static function (Blueprint $table) use ($column): void {
                $table->dropColumn($column);
            });
        }
    }
};
