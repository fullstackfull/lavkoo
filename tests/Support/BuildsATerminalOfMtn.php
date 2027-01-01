<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A terminal of MTN Cash that is activated and can sign what it asks. */
trait BuildsATerminalOfMtn
{
    /** Made once: it is a key to sign with, and no test is about what it says. */
    private static ?string $keyOfTheTerminal = null;

    /** MTN Cash keeps its terminal and its invoices in two tables of its own, which came with the installation and not with a migration. */
    private function buildATerminalOfMtn(): void
    {
        Schema::dropIfExists('mtn_cash_terminals');
        Schema::create('mtn_cash_terminals', function (Blueprint $table): void {
            $table->id();
            $table->string('terminal_id');
            $table->text('private_key')->nullable();
            $table->text('public_key')->nullable();
            $table->boolean('is_activated')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->text('terminal_settings')->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('mtn_cash_transactions');
        Schema::create('mtn_cash_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('payment_id', 36);
            $table->unsignedBigInteger('invoice')->nullable();
            $table->string('guid')->nullable();
            $table->string('phone')->nullable();
            $table->string('operation_number')->nullable();
            $table->string('transaction_number')->nullable();
            $table->string('status')->nullable();
            $table->text('mtn_response')->nullable();
            $table->timestamps();
        });
        if (self::$keyOfTheTerminal === null) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), self::$keyOfTheTerminal);
        }
        DB::table('mtn_cash_terminals')->insert(['terminal_id' => 'TERM-1', 'private_key' => Crypt::encryptString(self::$keyOfTheTerminal), 'is_activated' => 1, 'terminal_settings' => json_encode(['Currency' => ['Fractional' => 100]])]);
    }
}
