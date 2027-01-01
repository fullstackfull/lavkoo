<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the owner answers about the taxes of a shop and its channels. An answer is never changed: another one is written with the day it begins, and the
 * older ones stay. All three tables are empty until a person writes, and empty means that it is not decided.
 */
return new class extends Migration {
    private const TABLES = ['odoo_tax_answers', 'odoo_tax_selling_companies', 'odoo_tax_party_registrations'];

    public function up(): void
    {
        if (!Schema::hasTable('odoo_tax_answers')) {
            Schema::create('odoo_tax_answers', static function (Blueprint $table): void {
                $table->id();
                $table->string('about', 24);
                $table->string('country', 2);
                $table->string('storefront', 16)->default('')->comment('empty: every shop of the country');
                $table->string('channel', 24)->default('');
                $table->string('sale_kind', 24)->default('')->comment('empty: the whole channel');
                $table->unsignedBigInteger('seller_id')->default(0)->comment('0: every seller');
                $table->string('answer', 32);
                $table->date('begins_on');
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('confirmed_by');
                $table->timestamps();
                $table->index(['about', 'country', 'begins_on'], 'otan_about_country_day_idx');
            });
        }

        if (!Schema::hasTable('odoo_tax_selling_companies')) {
            Schema::create('odoo_tax_selling_companies', static function (Blueprint $table): void {
                $table->id();
                $table->string('storefront', 16);
                $table->string('country', 2)->comment('the country of the shop');
                $table->string('legal_name', 190);
                $table->string('registered_in', 2)->nullable();
                $table->unsignedBigInteger('legal_entity_id')->nullable()->comment('the company of the books this is');
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('written_by');
                $table->timestamps();
                $table->index(['country', 'storefront'], 'otsc_country_shop_idx');
            });
        }

        if (!Schema::hasTable('odoo_tax_party_registrations')) {
            Schema::create('odoo_tax_party_registrations', static function (Blueprint $table): void {
                $table->id();
                $table->string('party', 24);
                $table->unsignedBigInteger('party_id');
                $table->string('country', 2);
                $table->string('state', 24);
                $table->text('number')->nullable()->comment('encrypted');
                $table->date('begins_on');
                $table->date('ends_on')->nullable();
                $table->string('evidence', 500)->nullable();
                $table->unsignedBigInteger('confirmed_by');
                $table->timestamps();
                $table->index(['party', 'party_id', 'country', 'begins_on'], 'otpr_party_country_day_idx');
            });
        }

        // What a search returned of the page of a proposal, and on which day, so that whoever reads the page knows what to look for.
        if (Schema::hasTable('odoo_tax_rules') && !Schema::hasColumn('odoo_tax_rules', 'source_words')) {
            Schema::table('odoo_tax_rules', static function (Blueprint $table): void {
                $table->text('source_words')->nullable();
                $table->date('source_seen_on')->nullable();
            });
        }
    }

    /** Refused while anything was answered: a person wrote it, and it cannot be worked out again. */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException("{$name} holds what a person answered. Taking this migration back would lose it.");
            }
        }
        foreach (self::TABLES as $name) {
            Schema::dropIfExists($name);
        }
        if (Schema::hasColumn('odoo_tax_rules', 'source_words')) {
            Schema::table('odoo_tax_rules', static fn (Blueprint $table) => $table->dropColumn(['source_words', 'source_seen_on']));
        }
    }
};
