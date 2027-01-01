<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a person asked the directory of places to do, and how many places each country has of each level. Additive; going back takes away only these two. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('geo_works')) {
            Schema::create('geo_works', static function (Blueprint $table): void {
                $table->id();
                $table->string('kind', 12);
                $table->string('state', 12)->default('waiting');
                $table->json('countries')->nullable();
                $table->json('about')->nullable();
                $table->unsignedBigInteger('release_id')->nullable();
                $table->unsignedInteger('done')->default(0);
                $table->unsignedInteger('out_of')->default(0);
                $table->unsignedTinyInteger('tries')->default(0);
                $table->string('problem', 500)->nullable();
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('heard_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index(['state', 'id'], 'geo_works_state_idx');
            });
        }

        if (!Schema::hasTable('geo_country_levels')) {
            Schema::create('geo_country_levels', static function (Blueprint $table): void {
                $table->char('country_code', 2);
                $table->string('level', 16);
                $table->unsignedInteger('active')->default(0);
                $table->unsignedInteger('historic')->default(0);
                $table->unsignedInteger('merged')->default(0);
                $table->unsignedInteger('held')->default(0);
                $table->unsignedInteger('selectable')->default(0);
                $table->unsignedInteger('without_point')->default(0);
                $table->unsignedInteger('of_one_name')->default(0);
                $table->unsignedInteger('with_arabic')->default(0);
                $table->unsignedInteger('with_english')->default(0);
                $table->unsignedInteger('with_postcode')->default(0);
                $table->unsignedInteger('checked')->default(0);
                $table->timestamp('counted_at')->nullable();

                $table->primary(['country_code', 'level'], 'geo_country_levels_primary');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_country_levels');
        Schema::dropIfExists('geo_works');
    }
};
