<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The accounts a shop holds at OTO, and what each of them is kept for. The standing `integration_settings` holds one account of a carrier for a country, and OTO
 * needs several beside each other, each with its own test or live world, secrets and switches. Two new tables and nothing else: a shop without an account is as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('oto_accounts')) {
            Schema::create('oto_accounts', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);
                $table->string('environment', 8)->default('test');
                $table->boolean('enabled')->default(false);
                $table->char('country', 2)->default('');
                $table->string('public_key', 40)->unique();
                $table->text('credentials')->nullable();
                $table->json('settings')->nullable();
                $table->json('abilities')->nullable();
                $table->string('package_name', 60)->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->string('last_error_code', 40)->nullable();
                $table->string('last_error_message', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('oto_account_bindings')) {
            Schema::create('oto_account_bindings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('oto_account_id');
                $table->string('kind', 16);
                $table->string('value', 64);
                $table->timestamps();
                $table->unique(['oto_account_id', 'kind', 'value'], 'oto_account_bindings_once');
                $table->index(['kind', 'value'], 'oto_account_bindings_value');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('oto_account_bindings');
        Schema::dropIfExists('oto_accounts');
    }
};
