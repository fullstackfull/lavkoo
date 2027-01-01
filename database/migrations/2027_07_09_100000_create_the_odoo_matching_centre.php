<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The matching and closing centre: what was compared, what does not agree, who decided what about it, and the months that were frozen.
 *
 * Every row names the scope it is of. Nothing here is a ledger, and nothing in these tables changes one.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The switches of a scope. No row is off.
        if (!Schema::hasTable('odoo_matching_settings')) {
            Schema::create('odoo_matching_settings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id')->unique('odoo_matching_settings_scope');
                $table->boolean('is_on')->default(false);
                $table->boolean('runs_daily')->default(false);
                $table->boolean('shows_on_records')->default(false);
                // Whose turn it is: one run at a time for each scope, and a run that died gives its turn up.
                $table->string('held_by', 40)->nullable();
                $table->timestamp('held_since')->nullable();
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('odoo_matching_runs')) {
            Schema::create('odoo_matching_runs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id');
                $table->unsignedBigInteger('legal_entity_id')->nullable();
                $table->char('storefront_country', 2)->nullable();
                $table->string('purpose', 16);
                $table->string('state', 16);
                $table->date('period_from');
                $table->date('period_until');
                $table->string('timezone', 64);
                $table->timestamp('cut_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->json('totals')->nullable();
                $table->timestamps();
                $table->index(['odoo_scope_id', 'purpose', 'period_from', 'id'], 'odoo_matching_runs_of_scope');
            });
        }
        // Which side of which kind a run read, and how far.
        if (!Schema::hasTable('odoo_matching_reads')) {
            Schema::create('odoo_matching_reads', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_matching_run_id')->index('odoo_matching_reads_run');
                $table->string('kind', 40);
                $table->string('side', 16);
                $table->boolean('is_needed')->default(false);
                $table->string('state', 24);
                $table->date('read_until')->nullable();
                $table->unsignedInteger('rows_read')->default(0);
                $table->string('reason', 80)->nullable();
                $table->timestamps();
            });
        }
        // How the records of one event stand to each other now.
        if (!Schema::hasTable('odoo_matching_items')) {
            Schema::create('odoo_matching_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id');
                $table->unsignedBigInteger('legal_entity_id')->nullable();
                $table->char('storefront_country', 2)->nullable();
                $table->char('event_key', 64);
                $table->string('kind', 40);
                $table->string('event', 190);
                $table->date('happened_on');
                $table->date('due_on')->nullable();
                $table->string('state', 32);
                $table->string('reason', 48);
                $table->string('document_state', 32);
                $table->string('stock_state', 32);
                $table->string('settlement_state', 32);
                $table->string('bank_state', 32);
                $table->string('tax_state', 32);
                $table->char('currency', 3);
                $table->decimal('amount', 20, 6)->nullable();
                $table->decimal('other_amount', 20, 6)->nullable();
                $table->decimal('difference', 20, 6)->nullable();
                $table->char('company_currency', 3)->nullable();
                $table->decimal('company_amount', 20, 6)->nullable();
                $table->decimal('company_difference', 20, 6)->nullable();
                $table->unsignedBigInteger('odoo_matching_limit_id')->nullable();
                $table->json('aspects');
                $table->json('evidence');
                $table->char('mark', 64);
                $table->boolean('is_pending')->default(false);
                $table->unsignedBigInteger('last_run_id')->nullable();
                $table->timestamp('compared_at')->nullable();
                $table->timestamps();
                $table->unique(['odoo_scope_id', 'event_key'], 'odoo_matching_items_event');
                $table->index(['odoo_scope_id', 'happened_on', 'kind'], 'odoo_matching_items_day');
                $table->index(['odoo_scope_id', 'kind', 'state'], 'odoo_matching_items_state');
            });
        }
        // Which records an item speaks of, to be found from either end.
        if (!Schema::hasTable('odoo_matching_refs')) {
            Schema::create('odoo_matching_refs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_matching_item_id');
                $table->unsignedBigInteger('odoo_scope_id');
                $table->string('side', 16);
                $table->string('type', 80);
                $table->string('record', 80);
                $table->unique(['odoo_matching_item_id', 'side', 'type', 'record'], 'odoo_matching_refs_once');
                $table->index(['odoo_scope_id', 'type', 'record'], 'odoo_matching_refs_record');
            });
        }
        // What part of one record belongs to which event: an amount is used once, and the rest stays open.
        if (!Schema::hasTable('odoo_matching_shares')) {
            Schema::create('odoo_matching_shares', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id');
                $table->char('record_key', 64);
                $table->string('side', 16);
                $table->string('record', 160);
                $table->char('event_key', 64);
                $table->string('kind', 40);
                $table->string('event', 190);
                $table->string('from_event', 190)->nullable();
                $table->char('currency', 3);
                $table->decimal('amount', 20, 6);
                $table->decimal('whole', 20, 6)->nullable();
                $table->unsignedBigInteger('odoo_matching_proposal_id')->nullable();
                // The record itself, where a person tied it: the month it lies in may never be read together with the month of the event.
                $table->json('evidence')->nullable();
                $table->timestamps();
                $table->unique(['odoo_scope_id', 'record_key', 'event_key'], 'odoo_matching_shares_once');
                $table->index(['odoo_scope_id', 'event_key'], 'odoo_matching_shares_event');
            });
        }
        // A difference somebody has to answer for. One for each item, and it is never deleted.
        if (!Schema::hasTable('odoo_matching_cases')) {
            Schema::create('odoo_matching_cases', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id');
                $table->unsignedBigInteger('odoo_matching_item_id')->unique('odoo_matching_cases_item');
                $table->string('state', 16);
                $table->unsignedTinyInteger('weight');
                $table->date('opened_on');
                $table->unsignedBigInteger('assigned_to')->nullable();
                $table->string('reason', 40)->nullable();
                $table->text('note')->nullable();
                $table->date('due_on')->nullable();
                $table->string('explained_mark', 64)->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
                $table->index(['odoo_scope_id', 'state', 'weight'], 'odoo_matching_cases_state');
                $table->index(['assigned_to', 'state'], 'odoo_matching_cases_person');
            });
        }
        // What one person asked for and another has to agree to.
        if (!Schema::hasTable('odoo_matching_proposals')) {
            Schema::create('odoo_matching_proposals', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id');
                $table->unsignedBigInteger('odoo_matching_case_id')->nullable()->index('odoo_matching_proposals_case');
                $table->string('kind', 16);
                $table->string('state', 24);
                $table->string('mark', 64)->nullable();
                $table->json('asked');
                $table->text('why');
                $table->unsignedBigInteger('proposed_by');
                $table->unsignedBigInteger('answered_by')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->unsignedBigInteger('approval_request_id')->nullable();
                $table->string('taken_by', 60)->nullable();
                $table->string('reference', 120)->nullable();
                $table->timestamps();
                $table->index(['odoo_scope_id', 'state'], 'odoo_matching_proposals_state');
            });
        }
        // The rounding two people let pass, for one kind and one currency.
        if (!Schema::hasTable('odoo_matching_limits')) {
            Schema::create('odoo_matching_limits', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id');
                $table->string('kind', 40);
                $table->char('currency', 3);
                $table->decimal('amount', 20, 6);
                $table->text('why');
                $table->unsignedBigInteger('proposed_by');
                $table->unsignedBigInteger('approved_by');
                $table->timestamp('approved_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();
                $table->index(['odoo_scope_id', 'kind', 'currency'], 'odoo_matching_limits_of');
            });
        }
        // One frozen result of one month. A second freezing of the month is a second row.
        if (!Schema::hasTable('odoo_matching_closings')) {
            Schema::create('odoo_matching_closings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id');
                $table->unsignedBigInteger('legal_entity_id')->nullable();
                $table->char('storefront_country', 2)->nullable();
                $table->date('period_from');
                $table->date('period_until');
                $table->string('timezone', 64);
                $table->unsignedSmallInteger('version');
                $table->string('state', 16);
                $table->unsignedBigInteger('odoo_matching_run_id');
                $table->timestamp('cut_at')->nullable();
                $table->json('totals');
                $table->json('blockers');
                $table->json('bridge')->nullable();
                $table->json('books')->nullable();
                $table->char('digest', 64);
                $table->unsignedBigInteger('frozen_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->unique(['odoo_scope_id', 'period_from', 'version'], 'odoo_matching_closings_version');
            });
        }
        if (!Schema::hasTable('odoo_matching_closing_items')) {
            Schema::create('odoo_matching_closing_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_matching_closing_id');
                $table->char('event_key', 64);
                $table->string('kind', 40);
                $table->string('event', 190);
                $table->date('happened_on');
                $table->date('due_on')->nullable();
                $table->string('state', 32);
                $table->string('reason', 48);
                $table->string('document_state', 32);
                $table->string('stock_state', 32);
                $table->string('settlement_state', 32);
                $table->string('bank_state', 32);
                $table->string('tax_state', 32);
                $table->char('currency', 3);
                $table->decimal('amount', 20, 6)->nullable();
                $table->decimal('other_amount', 20, 6)->nullable();
                $table->decimal('difference', 20, 6)->nullable();
                $table->char('company_currency', 3)->nullable();
                $table->decimal('company_amount', 20, 6)->nullable();
                $table->decimal('company_difference', 20, 6)->nullable();
                $table->unsignedBigInteger('odoo_matching_limit_id')->nullable();
                $table->json('aspects');
                $table->json('evidence');
                $table->char('mark', 64);
                $table->boolean('is_pending')->default(false);
                $table->string('case_state', 16)->nullable();
                $table->unique(['odoo_matching_closing_id', 'event_key'], 'odoo_matching_closing_event');
            });
        }
        // The trail. It is only ever added to.
        if (!Schema::hasTable('odoo_matching_steps')) {
            Schema::create('odoo_matching_steps', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('odoo_scope_id');
                $table->string('about', 16);
                $table->unsignedBigInteger('about_id');
                $table->string('what', 32);
                $table->unsignedBigInteger('by_admin')->nullable();
                $table->text('note')->nullable();
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                // Said once however often it is seen: an event that came late to a frozen month.
                $table->char('once', 64)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique('once', 'odoo_matching_steps_once');
                $table->index(['about', 'about_id', 'id'], 'odoo_matching_steps_about');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('odoo_matching_steps');
        Schema::dropIfExists('odoo_matching_closing_items');
        Schema::dropIfExists('odoo_matching_closings');
        Schema::dropIfExists('odoo_matching_limits');
        Schema::dropIfExists('odoo_matching_proposals');
        Schema::dropIfExists('odoo_matching_cases');
        Schema::dropIfExists('odoo_matching_shares');
        Schema::dropIfExists('odoo_matching_refs');
        Schema::dropIfExists('odoo_matching_items');
        Schema::dropIfExists('odoo_matching_reads');
        Schema::dropIfExists('odoo_matching_runs');
        Schema::dropIfExists('odoo_matching_settings');
    }
};
