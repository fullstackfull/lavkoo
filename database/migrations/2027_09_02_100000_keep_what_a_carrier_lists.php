<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a carrier lists, kept apart by whose list it is: the carrier, the account, its environment, the country of delivery, and the service or the country of
 * origin where the lists differ.
 *
 * `provider_cities`, `provider_city_mappings` and `provider_city_sync_runs` are widened and nothing in them is touched: a row of scope 0 is of the list that stood
 * before, which is the list of the account of its `country`. A list of a new scope names itself in `provider` (`scope:12`), so that no reader that asks by the code
 * of a carrier can meet it, and the unique keys that stand keep two scopes apart without being built again on a live table.
 */
return new class extends Migration {
    private const PLACES = 'provider_cities';

    private const LINKS = 'provider_city_mappings';

    private const RUNS = 'provider_city_sync_runs';

    private const INDEXES = [
        self::PLACES => [
            'provider_cities_key_ar_idx' => ['provider', 'key_ar'],
            'provider_cities_key_en_idx' => ['provider', 'key_en'],
            'provider_cities_level_idx' => ['provider', 'level', 'parent_ref'],
        ],
        self::LINKS => ['provider_city_mappings_scope_idx' => ['scope_id', 'status']],
        self::RUNS => ['provider_city_sync_runs_scope_idx' => ['scope_id', 'id']],
    ];

    private const COLUMNS = [
        self::PLACES => ['scope_id', 'level', 'external_ref', 'parent_ref', 'key_ar', 'key_en', 'names', 'fields', 'is_selectable', 'coverage', 'our_place_id', 'release_name'],
        self::LINKS => ['scope_id', 'level', 'rule_name', 'rule_version', 'held_reason', 'held_at'],
        self::RUNS => ['scope_id', 'repeated', 'progress', 'heard_at'],
    ];

    public function up(): void
    {
        if (Schema::hasTable(self::PLACES)) {
            $missing = $this->missingIn(self::PLACES);
            Schema::table(self::PLACES, static function (Blueprint $table) use ($missing): void {
                if (isset($missing['scope_id'])) {
                    $table->unsignedBigInteger('scope_id')->default(0);
                }
                if (isset($missing['level'])) {
                    $table->string('level', 16)->default('city');
                }
                if (isset($missing['external_ref'])) {
                    $table->string('external_ref', 191)->nullable()->comment('the id word for word as it was sent; null: the carrier gives none');
                }
                if (isset($missing['parent_ref'])) {
                    $table->string('parent_ref', 191)->nullable();
                }
                if (isset($missing['key_ar'])) {
                    $table->string('key_ar', 191)->nullable()->comment('finds rivals; never decides alone');
                }
                if (isset($missing['key_en'])) {
                    $table->string('key_en', 191)->nullable();
                }
                if (isset($missing['names'])) {
                    $table->json('names')->nullable();
                }
                if (isset($missing['fields'])) {
                    $table->json('fields')->nullable()->comment('what has to be sent for it, word for word');
                }
                if (isset($missing['is_selectable'])) {
                    $table->boolean('is_selectable')->default(true);
                }
                if (isset($missing['coverage'])) {
                    $table->string('coverage', 16)->nullable()->comment('null: the carrier does not say');
                }
                if (isset($missing['our_place_id'])) {
                    $table->unsignedBigInteger('our_place_id')->nullable()->comment('our number, where an official conversion names it');
                }
                if (isset($missing['release_name'])) {
                    $table->string('release_name', 64)->nullable();
                }
            });
        }
        if (Schema::hasTable(self::LINKS)) {
            $missing = $this->missingIn(self::LINKS);
            Schema::table(self::LINKS, static function (Blueprint $table) use ($missing): void {
                if (isset($missing['scope_id'])) {
                    $table->unsignedBigInteger('scope_id')->default(0);
                }
                if (isset($missing['level'])) {
                    $table->string('level', 16)->default('city');
                }
                if (isset($missing['rule_name'])) {
                    $table->string('rule_name', 32)->nullable();
                }
                if (isset($missing['rule_version'])) {
                    $table->unsignedSmallInteger('rule_version')->nullable();
                }
                if (isset($missing['held_reason'])) {
                    $table->string('held_reason', 32)->nullable();
                }
                if (isset($missing['held_at'])) {
                    $table->timestamp('held_at')->nullable();
                }
            });
        }
        if (Schema::hasTable(self::RUNS)) {
            $missing = $this->missingIn(self::RUNS);
            Schema::table(self::RUNS, static function (Blueprint $table) use ($missing): void {
                if (isset($missing['scope_id'])) {
                    $table->unsignedBigInteger('scope_id')->default(0);
                }
                if (isset($missing['repeated'])) {
                    $table->unsignedInteger('repeated')->default(0);
                }
                if (isset($missing['progress'])) {
                    $table->json('progress')->nullable();
                }
                if (isset($missing['heard_at'])) {
                    $table->timestamp('heard_at')->nullable();
                }
            });
        }

        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $index => $over) {
                if (Schema::hasTable($table) && !Schema::hasIndex($table, $index)) {
                    Schema::table($table, static function (Blueprint $blueprint) use ($index, $over): void {
                        $blueprint->index($over, $index);
                    });
                }
            }
        }

        if (!Schema::hasTable('carrier_place_scopes')) {
            Schema::create('carrier_place_scopes', function (Blueprint $table): void {
                $table->id();
                $table->string('carrier', 32);
                $table->unsignedBigInteger('account_id');
                $table->string('environment', 16);
                $table->char('country', 2);
                $table->string('service', 64)->default('')->comment('empty: one list for every service');
                $table->char('origin_country', 2)->default('')->comment('empty: one list for every origin');
                $table->char('standing_list', 2)->nullable()->comment('the list of provider_cities that stood before; null: a list of its own');
                $table->json('levels')->nullable()->comment('as the carrier lists them; empty: it takes names as they are');
                $table->string('match_level', 16)->default('city')->comment('the smallest level a parcel needs');
                $table->boolean('is_on')->default(false);
                $table->string('account_mark', 64)->nullable()->comment('tells the account behind the number from another one put in its place; no secret goes into it');
                $table->unsignedSmallInteger('failures')->default(0);
                $table->timestamp('next_read_at')->nullable();
                $table->timestamps();

                $table->unique(['carrier', 'account_id', 'environment', 'country', 'service', 'origin_country'], 'carrier_place_scopes_unique');
                $table->index(['is_on', 'next_read_at'], 'carrier_place_scopes_due_idx');
            });
        }

        if (!Schema::hasTable('carrier_place_arrivals')) {
            Schema::create('carrier_place_arrivals', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('run_id');
                $table->string('level', 16);
                $table->string('place_key', 32);
                $table->unsignedInteger('page');
                $table->json('place');

                $table->unique(['run_id', 'place_key'], 'carrier_place_arrivals_unique');
            });
        }

        if (!Schema::hasTable('carrier_place_questions')) {
            Schema::create('carrier_place_questions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('place_id');
                $table->string('level', 16);
                $table->string('reason', 32);
                $table->unsignedInteger('orders_waiting')->default(0);
                $table->timestamp('asked_at')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->timestamps();

                $table->unique(['scope_id', 'place_id'], 'carrier_place_questions_unique');
                $table->index(['scope_id', 'answered_at', 'orders_waiting'], 'carrier_place_questions_open_idx');
            });
        }

        if (!Schema::hasTable('carrier_place_names')) {
            Schema::create('carrier_place_names', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('place_id');
                $table->string('name', 191)->comment('what this carrier calls the place, in this scope and nowhere else');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['scope_id', 'place_id', 'name'], 'carrier_place_names_unique');
            });
        }
    }

    public function down(): void
    {
        foreach ([self::PLACES, self::LINKS, self::RUNS] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'scope_id') && Schema::getConnection()->table($table)->where('scope_id', '<>', 0)->exists()) {
                throw new RuntimeException("Rows of {$table} belong to a scope of their own. Rolling this migration back would forget which, so they have to be taken out first.");
            }
        }

        foreach (['carrier_place_names', 'carrier_place_questions', 'carrier_place_arrivals', 'carrier_place_scopes'] as $table) {
            Schema::dropIfExists($table);
        }

        foreach (self::COLUMNS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach (array_keys(self::INDEXES[$table]) as $index) {
                if (Schema::hasIndex($table, $index)) {
                    Schema::table($table, static function (Blueprint $blueprint) use ($index): void {
                        $blueprint->dropIndex($index);
                    });
                }
            }
            $existing = array_values(array_filter($columns, static fn (string $column): bool => Schema::hasColumn($table, $column)));
            if ($existing !== []) {
                Schema::table($table, static function (Blueprint $blueprint) use ($existing): void {
                    $blueprint->dropColumn($existing);
                });
            }
        }
    }

    /** @return array<string, int> */
    private function missingIn(string $table): array
    {
        return array_flip(array_diff(self::COLUMNS[$table], Schema::getColumnListing($table)));
    }
};
