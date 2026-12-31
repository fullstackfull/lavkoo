<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the connection of the shops with Odoo keeps: who this shop is, which Odoo databases it met, where each stream of work happens, what was decided for it, which record
 * here is which record there, what is to be told, what was sent, what was heard. No amount of the shop is kept here a second time.
 *
 * Text that is part of a unique key is never null: a unique key lets every null through.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('odoo_installations')) {
            Schema::create('odoo_installations', static function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('code', 8)->unique()->comment('names this shop in every reference it writes in Odoo');
                $table->boolean('is_on')->default(false);
                $table->string('home', 64)->comment('digest of the address this shop is served from; a copy of its database is told by it');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_databases')) {
            Schema::create('odoo_databases', static function (Blueprint $table): void {
                $table->id();
                $table->string('identity', 64)->unique()->comment('of the Odoo database itself, whatever key or address it is reached with');
                $table->string('basis', 16)->comment('uuid or fingerprint');
                $table->string('name', 120)->nullable();
                $table->string('series', 16)->nullable();
                $table->string('edition', 16)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_connections')) {
            Schema::create('odoo_connections', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('account_id')->unique();
                $table->unsignedBigInteger('database_id')->nullable()->index();
                $table->string('held_because', 64)->nullable();
                $table->unsignedInteger('failures')->default(0);
                $table->timestamp('rests_until')->nullable();
                $table->timestamp('last_success_at')->nullable();
                $table->timestamp('last_failure_at')->nullable();
                $table->string('last_failure', 190)->nullable();
                $table->json('found')->nullable()->comment('what the last look at the server found');
                $table->timestamp('looked_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_shapes')) {
            Schema::create('odoo_shapes', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->string('model', 80);
                $table->boolean('is_there')->default(false);
                $table->json('fields')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->unique(['account_id', 'model'], 'odoo_shapes_one');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_scopes')) {
            Schema::create('odoo_scopes', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('account_id')->index();
                $table->unsignedBigInteger('database_id');
                $table->unsignedBigInteger('company_id')->comment('the number Odoo gave the company');
                $table->string('company_name', 190)->nullable();
                $table->unsignedBigInteger('legal_entity_id')->nullable()->index();
                $table->string('storefront_country', 8)->default('')->comment('empty: every market');
                $table->string('channel', 24)->default('')->comment('empty: the shop itself and every channel');
                $table->boolean('is_open')->default(false);
                $table->unique(['database_id', 'company_id', 'storefront_country', 'channel'], 'odoo_scopes_one');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_policies')) {
            Schema::create('odoo_policies', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('domain', 24);
                $table->string('direction', 16)->default('off');
                $table->date('starts_on')->nullable();
                $table->unsignedInteger('batch_size')->default(100);
                $table->unsignedInteger('every_minutes')->default(10);
                $table->string('decides', 8)->default('ask');
                $table->json('fields')->nullable()->comment('a field that is decided apart from its domain');
                $table->json('operations')->nullable()->comment('the operations with a switch of their own that were opened');
                $table->json('settings')->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->timestamp('previewed_at')->nullable()->comment('nothing is taken in before a person saw what it would do');
                $table->unsignedBigInteger('previewed_by')->nullable();
                $table->unique(['scope_id', 'domain'], 'odoo_policies_one');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_stops')) {
            Schema::create('odoo_stops', static function (Blueprint $table): void {
                $table->id();
                $table->string('level', 16);
                $table->string('of', 100)->default('');
                $table->string('reason', 190)->nullable();
                $table->unsignedBigInteger('stopped_by')->nullable();
                $table->unique(['level', 'of'], 'odoo_stops_one');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_links')) {
            Schema::create('odoo_links', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('local_type', 40);
                $table->string('local_id', 64);
                $table->string('local_line', 64)->default('');
                $table->string('model', 80);
                $table->unsignedBigInteger('remote_id');
                $table->longText('agreed')->nullable()->comment('the values both sides held when they last agreed');
                $table->timestamp('agreed_at')->nullable();
                $table->unique(['scope_id', 'local_type', 'local_id', 'local_line', 'model'], 'odoo_links_here');
                $table->unique(['scope_id', 'model', 'remote_id', 'local_type'], 'odoo_links_there');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_events')) {
            Schema::create('odoo_events', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id')->nullable()->index();
                $table->string('domain', 24);
                $table->string('name', 80);
                $table->string('local_type', 40);
                $table->string('local_id', 64);
                $table->string('local_line', 64)->default('');
                $table->string('local_version', 64)->default('');
                $table->string('ordered_by', 120)->default('');
                $table->string('storefront_country', 8)->nullable();
                $table->unsignedBigInteger('legal_entity_id')->nullable();
                $table->string('channel', 24)->default('');
                $table->longText('facts')->nullable();
                $table->string('state', 16)->default('waiting');
                $table->string('reason', 190)->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('due_at')->nullable();
                $table->timestamp('claimed_at')->nullable();
                $table->string('claimed_by', 36)->nullable();
                $table->unsignedBigInteger('asked_by')->nullable()->comment('the employee whose act it was; their right is asked again when it is told');
                $table->timestamp('told_at')->nullable();
                $table->unique(['domain', 'name', 'local_type', 'local_id', 'local_line', 'local_version'], 'odoo_events_once');
                $table->index(['state', 'due_at', 'id'], 'odoo_events_due');
                $table->index(['ordered_by', 'id'], 'odoo_events_order');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_writes')) {
            Schema::create('odoo_writes', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('event_id')->nullable()->index();
                $table->string('name', 80);
                $table->string('domain', 24);
                $table->string('model', 80);
                $table->string('method', 80);
                $table->string('local_type', 40);
                $table->string('local_id', 64);
                $table->string('local_line', 64)->default('');
                $table->string('local_version', 64)->default('');
                $table->string('digest', 64)->comment('of the target and the values; an approval is given for it and for nothing else');
                $table->unsignedBigInteger('on_id')->nullable();
                $table->unsignedBigInteger('remote_id')->nullable();
                $table->string('state', 16)->default('waiting');
                $table->string('reason', 190)->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->string('sent_by', 36)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->unique(['scope_id', 'name', 'local_type', 'local_id', 'local_line', 'local_version'], 'odoo_writes_once');
                $table->index(['state', 'id'], 'odoo_writes_state');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_heard')) {
            Schema::create('odoo_heard', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('domain', 24);
                $table->string('model', 80);
                $table->unsignedBigInteger('remote_id');
                $table->string('digest', 64)->default('');
                $table->string('written_at', 32)->nullable();
                $table->string('state', 16)->default('waiting');
                $table->string('result', 16)->nullable();
                $table->string('reason', 190)->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('due_at')->nullable();
                $table->timestamp('taken_at')->nullable();
                $table->unique(['scope_id', 'domain', 'model', 'remote_id'], 'odoo_heard_once');
                $table->index(['state', 'due_at', 'id'], 'odoo_heard_due');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_cursors')) {
            Schema::create('odoo_cursors', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('domain', 24);
                $table->string('model', 80);
                $table->string('second', 19)->nullable()->comment('read to here, by the clock of Odoo');
                $table->longText('walk')->nullable()->comment('where a reading that was cut off goes on');
                $table->string('claimed_by', 36)->nullable();
                $table->timestamp('claimed_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamp('swept_at')->nullable()->comment('when the whole was last read, for what no date tells');
                $table->string('reason', 190)->nullable();
                $table->unique(['scope_id', 'domain', 'model'], 'odoo_cursors_one');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_conflicts')) {
            Schema::create('odoo_conflicts', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('domain', 24);
                $table->string('local_type', 40);
                $table->string('local_id', 64);
                $table->string('local_line', 64)->default('');
                $table->string('model', 80);
                $table->unsignedBigInteger('remote_id');
                $table->string('field', 80);
                $table->text('here')->nullable();
                $table->text('there')->nullable();
                $table->text('agreed')->nullable();
                $table->string('state', 16)->default('open');
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->unique(['scope_id', 'local_type', 'local_id', 'local_line', 'model', 'field'], 'odoo_conflicts_one');
                $table->index(['state', 'id'], 'odoo_conflicts_state');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_approvals')) {
            Schema::create('odoo_approvals', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->string('kind', 80);
                $table->string('name', 80);
                $table->string('local_type', 40);
                $table->string('local_id', 64);
                $table->string('local_line', 64)->default('');
                $table->string('local_version', 64)->default('');
                $table->string('digest', 64);
                $table->decimal('amount', 24, 6)->nullable();
                $table->string('currency', 8)->nullable();
                $table->string('state', 16)->default('asked');
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->string('reason', 190)->nullable();
                $table->unique(['scope_id', 'name', 'local_type', 'local_id', 'local_line', 'digest'], 'odoo_approvals_one');
                $table->index(['state', 'id'], 'odoo_approvals_state');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odoo_trail')) {
            Schema::create('odoo_trail', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id')->nullable()->index();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('what', 80);
                $table->string('of', 190)->default('');
                $table->longText('before')->nullable();
                $table->longText('after')->nullable();
                $table->string('reason', 190)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('odoo_trail');
        Schema::dropIfExists('odoo_approvals');
        Schema::dropIfExists('odoo_conflicts');
        Schema::dropIfExists('odoo_cursors');
        Schema::dropIfExists('odoo_heard');
        Schema::dropIfExists('odoo_writes');
        Schema::dropIfExists('odoo_events');
        Schema::dropIfExists('odoo_links');
        Schema::dropIfExists('odoo_stops');
        Schema::dropIfExists('odoo_policies');
        Schema::dropIfExists('odoo_scopes');
        Schema::dropIfExists('odoo_shapes');
        Schema::dropIfExists('odoo_connections');
        Schema::dropIfExists('odoo_databases');
        Schema::dropIfExists('odoo_installations');
    }
};
