<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an employee is still writing in the settings of paying, and when a merchant account was last looked at.
 *
 * No table that stands can hold them: payment_settings_versions holds only what was published, and a draft there would be read as a version; the row of an
 * account holds how it is today, and not when it was looked at and what came of it. Neither holds a key of a provider.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!FinishedTable::stands('payment_settings_drafts', lastKey: 'payment_settings_drafts_admin_unique')) {
            Schema::create('payment_settings_drafts', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('admin_id')->unique('payment_settings_drafts_admin_unique');
                $table->unsignedInteger('based_on')->default(0);
                $table->longText('content');
                $table->timestamps();
            });
        }

        if (!FinishedTable::stands('payment_account_checks', lastKey: 'payment_account_checks_account_unique')) {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_account_checks');
        Schema::dropIfExists('payment_settings_drafts');
    }
};
