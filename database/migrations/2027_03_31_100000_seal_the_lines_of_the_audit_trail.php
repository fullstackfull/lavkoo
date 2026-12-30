<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each line of the panel's audit trail carries a seal, and a small table ties the lines of each night together, so that a change made past the application is
 * seen. The lines that exist have no seal and are tied by the first run. Nothing is rewritten, and rolling back takes away the seals and no line.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('audit_logs') && !Schema::hasColumn('audit_logs', 'seal')) {
            Schema::table('audit_logs', static fn (Blueprint $table) => $table->string('seal', 80)->nullable());
        }

        if (!Schema::hasTable('audit_log_links')) {
            Schema::create('audit_log_links', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('last_line_id');
                $table->unsignedInteger('lines');
                $table->string('seal', 80);
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log_links');

        if (Schema::hasTable('audit_logs') && Schema::hasColumn('audit_logs', 'seal')) {
            Schema::table('audit_logs', static fn (Blueprint $table) => $table->dropColumn('seal'));
        }
    }
};
