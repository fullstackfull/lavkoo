<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What was decided about the tax of every line of every document, with a frozen copy of the rule it was decided by. An amount that is not decided is
 * NULL and never zero, and a line that is not decided is a row of its own that says what is missing.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('odoo_tax_decisions')) {
            return;
        }

        Schema::create('odoo_tax_decisions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->string('channel', 32)->default('');
            $table->string('ref_type', 40);
            $table->string('ref_id', 64);
            $table->string('ref_line', 64)->default('');
            $table->string('ref_version', 32)->default('');
            $table->string('subject', 16);
            $table->string('country', 2)->default('');
            $table->string('tax_kind', 24);
            $table->string('direction', 16);
            $table->string('treatment', 32);
            $table->string('missing', 64)->nullable();
            $table->unsignedBigInteger('rule_id')->nullable();
            $table->string('rule_code', 80)->nullable();
            $table->json('rule')->nullable();
            $table->unsignedBigInteger('registration_id')->nullable();
            $table->date('tax_date')->nullable();
            $table->string('currency', 8)->default('');
            $table->unsignedTinyInteger('decimals')->nullable();
            $table->boolean('price_includes_tax')->nullable();
            $table->decimal('priced', 24, 6);
            $table->decimal('net', 24, 6)->nullable();
            $table->decimal('tax', 24, 6)->nullable();
            $table->decimal('deductible', 24, 6)->nullable();
            $table->decimal('not_deductible', 24, 6)->nullable();
            $table->decimal('charged_tax', 24, 6)->nullable()->comment('what the document itself charged, for comparing');
            $table->json('facts')->nullable();
            $table->string('fingerprint', 64);
            $table->unsignedBigInteger('corrects_id')->nullable()->index('otd_corrects_idx');
            $table->timestamp('replaced_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['legal_entity_id', 'ref_type', 'ref_id', 'ref_line', 'ref_version', 'tax_kind'], 'otd_line_kind_unique');
            $table->index(['legal_entity_id', 'tax_date', 'treatment'], 'otd_company_day_idx');
            $table->index(['ref_type', 'ref_id'], 'otd_ref_idx');
        });
    }

    /** Refused while it holds a decision: the frozen copy is the evidence of a document that was given to somebody. */
    public function down(): void
    {
        if (Schema::hasTable('odoo_tax_decisions') && DB::table('odoo_tax_decisions')->exists()) {
            throw new RuntimeException('odoo_tax_decisions holds the evidence of documents. Taking this migration back would lose it.');
        }
        Schema::dropIfExists('odoo_tax_decisions');
    }
};
