<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How the directory is filled: a release, how far each country of it is, the rows that wait beside the directory until the country is published, and what
 * was refused. New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('geo_releases')) {
            Schema::create('geo_releases', static function (Blueprint $table): void {
                $table->id();
                $table->string('version', 60)->unique('geo_releases_version_unique');
                $table->string('kind', 12)->default('package');
                $table->string('source_code', 40);
                $table->string('file', 255)->nullable();
                $table->char('fingerprint', 64)->nullable();
                $table->json('manifest')->nullable();
                $table->string('state', 12)->default('open');
                $table->unsignedBigInteger('started_by')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('geo_release_countries')) {
            Schema::create('geo_release_countries', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('release_id');
                $table->char('country_code', 2);
                $table->string('state', 12)->default('waiting');
                $table->char('fingerprint', 64)->nullable();
                $table->unsignedBigInteger('rows_staged')->default(0);
                $table->json('counts')->nullable();
                $table->string('problem', 500)->nullable();
                $table->unsignedBigInteger('previous_id')->nullable();
                $table->unsignedInteger('seconds')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('claimed_at')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->unique(['release_id', 'country_code'], 'geo_release_countries_unique');
                $table->index(['country_code', 'state'], 'geo_release_countries_state_idx');
            });
        }

        if (!Schema::hasTable('geo_staged_places')) {
            Schema::create('geo_staged_places', static function (Blueprint $table): void {
                $bytes = DB::connection()->getDriverName() !== 'sqlite';
                $table->char('country_code', 2);
                $table->unsignedInteger('position');
                $ref = $table->string('ref', 64);
                $parent = $table->string('parent_ref', 64)->nullable();
                if ($bytes) {
                    $ref->charset('utf8mb4')->collation('utf8mb4_bin');
                    $parent->charset('utf8mb4')->collation('utf8mb4_bin');
                }
                $table->string('level', 16);
                $table->char('fingerprint', 16);
                $table->unsignedBigInteger('place_id')->nullable();
                $table->string('change', 8)->nullable();
                $table->mediumText('facts');

                $table->primary(['country_code', 'position'], 'geo_staged_places_primary');
                $table->index(['country_code', 'ref'], 'geo_staged_places_ref_idx');
                $table->index(['country_code', 'change', 'position'], 'geo_staged_places_change_idx');
            });
        }

        if (!Schema::hasTable('geo_release_problems')) {
            Schema::create('geo_release_problems', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('release_id');
                $table->char('country_code', 2);
                $table->string('problem', 32);
                $table->string('ref', 64)->nullable();
                $table->string('detail', 255)->nullable();

                $table->index(['release_id', 'country_code', 'problem'], 'geo_release_problems_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['geo_release_problems', 'geo_staged_places', 'geo_release_countries', 'geo_releases'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
