<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an employee is still writing in the settings of paying, when a merchant account was last looked at, and which accounts each version has switched on.
 *
 * No table that stands can hold them: payment_settings_versions holds only what was published, and a draft there would be read as a version; the row of an
 * account holds how it is today, while a look at it and the switch of an older version have to stay as they were. None of the three holds a key of a provider.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('payment_settings_drafts')) {
            Schema::create('payment_settings_drafts', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('admin_id')->unique('payment_settings_drafts_admin_unique');
                $table->unsignedInteger('based_on')->default(0);
                $table->longText('content');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('payment_account_checks')) {
            Schema::create('payment_account_checks', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('merchant_account')->unique('payment_account_checks_account_unique');
                // False where only the shape of the fields was looked at and no provider was called.
                $table->boolean('asked');
                $table->boolean('passed');
                $table->string('words', 191);
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();
            });
        }

        // Whether an account is on is no part of a version, so it is kept beside each of them.
        if (!Schema::hasTable('payment_account_switches')) {
            Schema::create('payment_account_switches', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('version')->unique('payment_account_switches_version_unique');
                $table->text('accounts');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_account_switches');
        Schema::dropIfExists('payment_account_checks');
        Schema::dropIfExists('payment_settings_drafts');
    }
};
