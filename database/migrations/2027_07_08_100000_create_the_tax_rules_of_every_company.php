<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tax file of every company in every market: where it is registered and since when, which rule applies from which day and on whose word, what
 * class a product is in, and which tax of Odoo carries out which rule. Nothing here is read by the checkout.
 */
return new class extends Migration {
    private const TABLES = ['odoo_tax_registrations', 'odoo_tax_rules', 'odoo_tax_goods_classes', 'odoo_tax_ties', 'odoo_tax_sending_settings'];

    public function up(): void
    {
        if (!Schema::hasTable('odoo_tax_registrations')) {
            Schema::create('odoo_tax_registrations', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legal_entity_id');
                $table->string('country', 2);
                $table->string('tax_kind', 24);
                $table->string('state', 24);
                $table->text('number')->nullable()->comment('encrypted');
                $table->date('begins_on');
                $table->date('ends_on')->nullable();
                $table->string('return_period', 16)->nullable();
                $table->string('currency', 8)->nullable();
                $table->string('evidence', 500)->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();
                $table->unique(['legal_entity_id', 'country', 'tax_kind', 'begins_on'], 'otreg_company_kind_day_unique');
            });
        }

        if (!Schema::hasTable('odoo_tax_rules')) {
            Schema::create('odoo_tax_rules', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legal_entity_id')->default(0)->comment('0 is a proposal of the register, which decides nothing');
                $table->string('country', 2);
                $table->string('code', 80);
                $table->unsignedInteger('version')->default(1);
                $table->string('title', 190);
                $table->string('tax_kind', 24);
                $table->string('direction', 16);
                $table->json('conditions')->nullable();
                $table->string('treatment', 32);
                $table->string('method', 16);
                $table->decimal('rate', 20, 8)->nullable();
                $table->string('rate_currency', 8)->nullable();
                $table->unsignedSmallInteger('sequence')->default(10);
                $table->boolean('enters_next_base')->default(false);
                $table->string('rounding', 16);
                $table->decimal('deductible_percent', 20, 8)->nullable();
                $table->boolean('needs_registration')->default(true);
                $table->unsignedSmallInteger('correction_days')->nullable();
                $table->string('state', 24)->index();
                $table->boolean('is_on')->default(false);
                $table->text('reason')->nullable();
                $table->string('source_title', 190)->nullable();
                $table->string('source_url', 500)->nullable();
                $table->string('source_article', 190)->nullable();
                $table->string('source_reading', 24)->nullable();
                $table->date('begins_on')->nullable();
                $table->date('ends_on')->nullable();
                $table->date('last_checked_on')->nullable();
                $table->string('checked_by', 190)->nullable();
                $table->json('examples')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->unique(['legal_entity_id', 'country', 'code', 'version'], 'otr_company_code_version_unique');
                $table->index(['legal_entity_id', 'country', 'tax_kind', 'direction'], 'otr_company_kind_idx');
            });
        }

        if (!Schema::hasTable('odoo_tax_goods_classes')) {
            Schema::create('odoo_tax_goods_classes', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legal_entity_id');
                $table->string('country', 2);
                $table->string('subject', 16);
                $table->unsignedBigInteger('subject_id');
                $table->string('goods_class', 64);
                $table->string('evidence', 500)->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamps();
                $table->unique(['legal_entity_id', 'country', 'subject', 'subject_id'], 'otg_company_subject_unique');
            });
        }

        if (!Schema::hasTable('odoo_tax_ties')) {
            Schema::create('odoo_tax_ties', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('legal_entity_id');
                $table->unsignedBigInteger('rule_id');
                $table->unsignedBigInteger('odoo_company_id');
                $table->unsignedBigInteger('odoo_tax_id');
                $table->string('odoo_tax_name', 190)->nullable();
                $table->unsignedBigInteger('odoo_fiscal_position_id')->nullable();
                $table->string('odoo_fiscal_position_name', 190)->nullable();
                $table->json('last_read')->nullable();
                $table->json('differences')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();
                $table->unique(['scope_id', 'rule_id'], 'ott_scope_rule_unique');
                $table->index(['scope_id', 'odoo_tax_id'], 'ott_scope_tax_idx');
            });
        }

        if (!Schema::hasTable('odoo_tax_sending_settings')) {
            Schema::create('odoo_tax_sending_settings', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('legal_entity_id');
                $table->string('country', 2);
                $table->string('sent_by', 16);
                $table->date('duty_begins_on')->nullable();
                $table->string('source_url', 500)->nullable();
                $table->string('document_language', 8)->nullable();
                $table->string('document_currency', 8)->nullable();
                $table->json('last_trial')->nullable();
                $table->timestamp('tried_at')->nullable();
                $table->timestamps();
                $table->unique(['legal_entity_id', 'country'], 'otss_company_country_unique');
            });
        }
    }

    /** Refused while a company's own rows are there: they are what a person confirmed and cannot be worked out again. */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && DB::table($name)->where('legal_entity_id', '>', 0)->exists()) {
                throw new RuntimeException("{$name} holds what a person confirmed for a company. Taking this migration back would lose it.");
            }
        }
        foreach (self::TABLES as $name) {
            Schema::dropIfExists($name);
        }
    }
};
