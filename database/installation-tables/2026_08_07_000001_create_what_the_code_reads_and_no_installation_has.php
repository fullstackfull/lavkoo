<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Six tables and two columns the application reads, and which neither the installation of these shops nor a migration made.
 *
 * A shop that has them was given them by hand, in types nothing here can know: what stands there stays as it is, with its rows, and `down()` takes nothing away. A shop
 * that has not could open neither its apps, whose configuration reads the accounts of Meta, nor a seller's page, because every query for a seller asks who was deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->create('meta_app_integrations', static function (Blueprint $table): void {
            $table->id();
            $table->string('app_type', 20);
            $table->string('platform', 20);
            $table->string('meta_app_id')->nullable();
            $table->text('client_token')->nullable();
            $table->string('package_name')->nullable();
            $table->string('bundle_id')->nullable();
            $table->boolean('is_active')->default(false);
            $table->json('events')->nullable();
            $table->timestamps();
            $table->unique(['app_type', 'platform']);
        });

        $this->create('zender_settings', static function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('base_url', 500)->nullable();
            $table->text('secret')->nullable();
            $table->string('type', 20)->default('sms');
            $table->text('message')->nullable();
            $table->integer('expire')->default(300);
            $table->integer('priority')->nullable();
            $table->string('account')->nullable();
            $table->string('mode', 20)->nullable();
            $table->string('device')->nullable();
            $table->string('gateway')->nullable();
            $table->integer('sim')->nullable();
            $table->timestamps();
        });

        $this->create('app_carousel_settings', static function (Blueprint $table): void {
            $table->id();
            $table->json('images')->nullable();
            $table->json('texts')->nullable();
            $table->boolean('show_text')->default(false);
            $table->boolean('show_carousel')->default(false);
            $table->timestamps();
        });

        $this->create('notification_template_mappings', static function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 50);
            $table->string('template_name', 150);
            $table->string('template_language', 20);
            $table->string('template_category', 50)->nullable();
            $table->string('event', 100)->nullable()->index();
            $table->string('event_condition', 100)->nullable();
            $table->string('recipient_field', 150)->nullable();
            $table->json('variable_mapping')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
            $table->unique(['provider', 'template_name', 'template_language'], 'notification_template_mappings_template_unique');
        });

        $this->create('mtn_cash_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('payment_id')->index();
            $table->unsignedBigInteger('invoice')->nullable()->index();
            $table->string('guid')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('operation_number')->nullable();
            $table->string('transaction_number')->nullable();
            $table->string('status', 50)->nullable();
            $table->json('mtn_response')->nullable();
            $table->timestamps();
        });

        $this->create('mtn_cash_terminals', static function (Blueprint $table): void {
            $table->id();
            $table->string('terminal_id')->unique();
            $table->text('private_key')->nullable();
            $table->text('public_key')->nullable();
            $table->boolean('is_activated')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->json('terminal_settings')->nullable();
            $table->timestamps();
        });

        if (Schema::hasTable('sellers') && !Schema::hasColumn('sellers', 'country_code')) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->string('country_code', 20)->nullable());
        }
        if (Schema::hasTable('sellers') && !Schema::hasColumn('sellers', 'deleted_at')) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->softDeletes());
        }
    }

    public function down(): void
    {
    }

    private function create(string $table, Closure $columns): void
    {
        if (!Schema::hasTable($table)) {
            Schema::create($table, $columns);
        }
    }
};
