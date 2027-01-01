<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The accounts a shop holds at the companies it speaks to directly. One new table: a shop without such an account is as it was. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('direct_accounts')) {
            return;
        }
        Schema::create('direct_accounts', static function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 32);
            $table->string('service', 16);
            $table->string('environment', 8)->default('live');
            $table->string('name', 120);
            $table->boolean('enabled')->default(false);
            $table->char('country', 2)->default('');
            $table->char('currency', 3);
            $table->string('contract_number', 80)->nullable();
            $table->string('public_key', 40)->unique();
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('last_error_message', 255)->nullable();
            $table->timestamps();
            $table->index(['provider', 'service'], 'direct_accounts_of_a_service');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_accounts');
    }
};
