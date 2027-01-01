<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's own directory of the places of the world: a tree of any depth for each country, its names, what other sources call a place, and its postcodes.
 *
 * `address_regions` and `address_cities` stay as they are, with their numbers, because saved addresses and orders name them. `geo_legacy_places` leads from
 * one of those rows to its place here. New tables only; going back drops them and nothing else.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('geo_sources')) {
            Schema::create('geo_sources', static function (Blueprint $table): void {
                $table->smallIncrements('id');
                $table->string('code', 40)->unique('geo_sources_code_unique');
                $table->string('name', 160);
                $table->string('url', 255)->nullable();
                $table->string('licence', 80)->nullable();
                $table->string('licence_url', 255)->nullable();
                $table->string('attribution', 500)->nullable();
                $table->string('terms_note', 1000)->nullable();
                $table->boolean('may_be_passed_on')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('geo_numbers')) {
            Schema::create('geo_numbers', static function (Blueprint $table): void {
                $table->string('name', 24)->primary();
                $table->unsignedBigInteger('next_number')->default(1);
            });
        }

        if (!Schema::hasTable('geo_countries')) {
            Schema::create('geo_countries', static function (Blueprint $table): void {
                $table->char('code', 2)->primary();
                $table->unsignedBigInteger('place_id')->nullable();
                $table->char('iso3', 3)->nullable();
                $table->string('iso_numeric', 3)->nullable();
                $table->string('languages', 191)->nullable();
                $table->string('calling_code', 32)->nullable();
                $table->string('postal_format', 120)->nullable();
                $table->string('postal_pattern', 500)->nullable();
                $table->unsignedBigInteger('release_id')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('geo_country_templates')) {
            Schema::create('geo_country_templates', static function (Blueprint $table): void {
                $table->id();
                $table->char('country_code', 2)->unique('geo_country_templates_country_unique');
                $table->json('levels');
                $table->json('fields');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('geo_places')) {
            Schema::create('geo_places', static function (Blueprint $table): void {
                $table->unsignedBigInteger('id')->primary();
                $table->char('country_code', 2);
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('path', 160)->default('/');
                $table->string('level', 16);
                $table->string('kind', 12)->nullable();
                $table->string('name', 200);
                $table->double('latitude')->nullable();
                $table->double('longitude')->nullable();
                $table->unsignedSmallInteger('coordinates_source_id')->nullable();
                $table->unsignedBigInteger('population')->nullable();
                $table->unsignedTinyInteger('weight')->default(0);
                $table->string('status', 12)->default('active');
                $table->string('status_reason', 40)->nullable();
                $table->boolean('is_selectable')->default(true);
                $table->boolean('has_children')->default(false);
                // The division that is offered in place of a town of the same name at the same spot.
                $table->unsignedBigInteger('offered_as_id')->nullable();
                $table->unsignedBigInteger('merged_into_id')->nullable();
                $table->date('merged_from')->nullable();
                $table->unsignedSmallInteger('source_id')->nullable();
                $table->string('kept', 120)->nullable();
                $table->unsignedTinyInteger('checked')->default(0);
                $table->unsignedBigInteger('release_id')->nullable();
                $table->timestamps();

                $table->index(['parent_id', 'status', 'weight', 'id'], 'geo_places_children_idx');
                $table->index(['country_code', 'level', 'status'], 'geo_places_level_idx');
                $table->index(['country_code', 'status', 'is_selectable', 'weight', 'id'], 'geo_places_largest_idx');
                $table->index('merged_into_id', 'geo_places_merged_idx');
                $table->index('offered_as_id', 'geo_places_offered_as_idx');
            });
        }

        if (!Schema::hasTable('geo_place_names')) {
            Schema::create('geo_place_names', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('place_id');
                $table->string('language', 12)->default('');
                $table->string('name', 200);
                $table->string('kind', 16);
                $table->boolean('is_preferred')->default(false);
                $table->boolean('is_refused')->default(false);
                $table->string('used_from', 20)->nullable();
                $table->string('used_to', 20)->nullable();
                $table->unsignedSmallInteger('source_id')->nullable();
                $table->unsignedBigInteger('written_by')->nullable();

                $table->index('place_id', 'geo_place_names_place_idx');
            });
        }

        if (!Schema::hasTable('geo_place_keys')) {
            Schema::create('geo_place_keys', function (Blueprint $table): void {
                $table->char('country_code', 2);
                $this->asWritten($table->string('search_key', 80));
                $table->unsignedBigInteger('place_id');
                $table->boolean('is_whole')->default(true);
                $table->unsignedTinyInteger('offered')->default(0);
                $table->unsignedTinyInteger('weight')->default(0);

                $table->primary(['country_code', 'search_key', 'place_id'], 'geo_place_keys_primary');
                $table->index('place_id', 'geo_place_keys_place_idx');
            });
        }

        if (!Schema::hasTable('geo_place_refs')) {
            Schema::create('geo_place_refs', function (Blueprint $table): void {
                $table->unsignedSmallInteger('source_id');
                $table->char('country_code', 2);
                $this->asWritten($table->string('ref', 64));
                $table->unsignedBigInteger('place_id');
                $table->string('record_type', 16)->default('place');
                $table->char('fingerprint', 16)->nullable();
                $table->string('evidence', 60)->nullable();
                $table->unsignedBigInteger('missing_since')->nullable();

                $table->primary(['source_id', 'ref', 'country_code', 'place_id'], 'geo_place_refs_primary');
                $table->index('place_id', 'geo_place_refs_place_idx');
            });
        }

        if (!Schema::hasTable('geo_postcodes')) {
            Schema::create('geo_postcodes', function (Blueprint $table): void {
                $table->unsignedBigInteger('id')->primary();
                $table->char('country_code', 2);
                $table->string('code', 20);
                $this->asWritten($table->string('code_key', 20));
                $table->boolean('is_prefix')->default(false);
                $table->string('label', 180)->nullable();
                $table->unsignedSmallInteger('source_id')->nullable();
                $table->unsignedBigInteger('release_id')->nullable();

                $table->unique(['country_code', 'code_key', 'is_prefix'], 'geo_postcodes_code_unique');
            });
        }

        if (!Schema::hasTable('geo_place_postcodes')) {
            Schema::create('geo_place_postcodes', static function (Blueprint $table): void {
                $table->unsignedBigInteger('place_id');
                $table->unsignedBigInteger('postcode_id');
                $table->string('found_by', 12)->default('source');
                $table->unsignedSmallInteger('source_id')->nullable();

                $table->primary(['place_id', 'postcode_id'], 'geo_place_postcodes_primary');
                $table->index('postcode_id', 'geo_place_postcodes_code_idx');
            });
        }

        if (!Schema::hasTable('geo_legacy_places')) {
            Schema::create('geo_legacy_places', static function (Blueprint $table): void {
                $table->string('kind', 8);
                $table->unsignedBigInteger('legacy_id');
                $table->unsignedBigInteger('place_id');
                $table->string('found_by', 24);
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamps();

                $table->primary(['kind', 'legacy_id'], 'geo_legacy_places_primary');
                $table->index('place_id', 'geo_legacy_places_place_idx');
            });
        }

        if (!Schema::hasTable('geo_place_changes')) {
            Schema::create('geo_place_changes', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('place_id');
                $table->char('country_code', 2);
                $table->string('action', 24);
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->unsignedBigInteger('release_id')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['place_id', 'id'], 'geo_place_changes_place_idx');
                $table->index(['country_code', 'id'], 'geo_place_changes_country_idx');
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'geo_place_changes', 'geo_legacy_places', 'geo_place_postcodes', 'geo_postcodes', 'geo_place_refs', 'geo_place_keys', 'geo_place_names',
            'geo_places', 'geo_country_templates', 'geo_countries', 'geo_numbers', 'geo_sources',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** A key and a number of a source are compared letter by letter; SQLite does so already and knows no such collation. */
    private function asWritten(Illuminate\Database\Schema\ColumnDefinition $column): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $column->charset('utf8mb4')->collation('utf8mb4_bin');
        }
    }
};
