<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('seo_meta_info') || Schema::hasIndex('seo_meta_info', ['seoable_type', 'seoable_id'], 'unique')) {
            return;
        }

        // Every page reads the first row of its subject: one written after it was never shown.
        DB::table('seo_meta_info as later')
            ->join('seo_meta_info as earlier', static fn (JoinClause $join): JoinClause => $join
                ->on('earlier.seoable_type', 'later.seoable_type')
                ->on('earlier.seoable_id', 'later.seoable_id')
                ->on('earlier.id', '<', 'later.id'))
            ->distinct()
            ->pluck('later.id')
            ->chunk(500)
            ->each(static fn (Collection $ids): int => DB::table('seo_meta_info')->whereIn('id', $ids)->delete());

        Schema::table('seo_meta_info', function (Blueprint $table) {
            $table->unique(['seoable_type', 'seoable_id'], 'seo_meta_info_seoable_unique');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('seo_meta_info')) {
            return;
        }

        Schema::table('seo_meta_info', function (Blueprint $table) {
            $table->dropUnique('seo_meta_info_seoable_unique');
        });
    }
};
