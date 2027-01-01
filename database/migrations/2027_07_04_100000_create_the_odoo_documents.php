<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where every document stands between the shop and Odoo: the invoice of an order, its credit notes, a payment, a session of a till, a statement. The order
 * itself has no place for a state that differs by scope, and the links of the engine say which record is which and not why one was never sent.
 *
 * No figure here is a source: the order and the ledgers are, on this side, and Odoo on the other.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('odoo_documents')) {
            return;
        }

        Schema::create('odoo_documents', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('scope_id');
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->string('storefront_country', 2)->default('');
            $table->string('kind', 24);
            $table->string('ref_type', 40);
            $table->string('ref_id', 64);
            $table->string('ref_line', 64)->default('');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('state', 16);
            $table->string('reason', 64)->nullable();
            $table->string('reason_about', 191)->nullable();
            $table->string('reference', 191)->default('');
            $table->string('odoo_model', 64)->nullable();
            $table->unsignedBigInteger('odoo_id')->nullable();
            $table->string('number', 64)->nullable();
            $table->string('payment_state', 24)->nullable();
            $table->string('currency', 8)->default('');
            $table->decimal('amount_told', 24, 6)->nullable()->comment('what the shop says the document comes to');
            $table->decimal('amount_total', 24, 6)->nullable()->comment('what Odoo says');
            $table->decimal('amount_tax', 24, 6)->nullable();
            $table->decimal('amount_open', 24, 6)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['scope_id', 'kind', 'ref_type', 'ref_id', 'ref_line'], 'odoo_documents_one_each');
            $table->index(['scope_id', 'odoo_model', 'odoo_id'], 'odoo_documents_there_idx');
            $table->index(['scope_id', 'state', 'kind'], 'odoo_documents_state_idx');
            $table->index('order_id', 'odoo_documents_order_idx');
        });
    }

    /** Refused while it says of a document that it is in Odoo: without the row the shop would no longer know that it told it. */
    public function down(): void
    {
        if (Schema::hasTable('odoo_documents') && DB::table('odoo_documents')->whereNotNull('odoo_id')->exists()) {
            throw new RuntimeException('odoo_documents names documents that are in Odoo. Taking this migration back would lose them.');
        }
        Schema::dropIfExists('odoo_documents');
    }
};
