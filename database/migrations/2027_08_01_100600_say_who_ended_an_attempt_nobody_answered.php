<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An attempt the provider never answered for, and cannot be asked about, is ended by a person: who, when and why. All empty on every attempt that ended
 * by itself. Money that comes for one all the same is read by `ended_at`, and is shown to a person instead of writing an order.
 */
return new class extends Migration {
    private const TABLE = 'payment_attempts';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $columns = [
            'ended_by' => static fn (Blueprint $table) => $table->unsignedBigInteger('ended_by')->nullable(),
            'ended_at' => static fn (Blueprint $table) => $table->timestamp('ended_at')->nullable(),
            'ended_because' => static fn (Blueprint $table) => $table->string('ended_because', 500)->nullable(),
        ];
        foreach ($columns as $name => $add) {
            if (!Schema::hasColumn(self::TABLE, $name)) {
                Schema::table(self::TABLE, static function (Blueprint $table) use ($add): void {
                    $add($table);
                });
            }
        }
    }

    /** Without it, money for an attempt a person ended would write an order beside the one that was paid instead. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }
        if (Schema::hasColumn(self::TABLE, 'ended_at') && DB::table(self::TABLE)->whereNotNull('ended_at')->exists()) {
            throw new RuntimeException('A person ended an attempt to pay. Rolling this migration back would forget who did, and why.');
        }
        foreach (['ended_by', 'ended_at', 'ended_because'] as $name) {
            if (Schema::hasColumn(self::TABLE, $name)) {
                Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn($name));
            }
        }
    }
};
