<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A reminder of a left basket goes by letter, by push or by WhatsApp, and the value it names is in the money of its shop. What was sent before was a letter. */
return new class extends Migration
{
    private const TABLE = 'abandoned_cart_reminders';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }
        $isThere = Schema::hasColumn(self::TABLE, 'channel');
        $hasMoney = Schema::hasColumn(self::TABLE, 'currency');

        Schema::table(self::TABLE, static function (Blueprint $table) use ($isThere, $hasMoney): void {
            if (!$isThere) {
                $table->string('channel', 16)->default('email');
            }
            if (!$hasMoney) {
                $table->string('currency', 8)->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['channel', 'currency'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
