<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The register of confirmations holds a reference under what its provider promises (docs/payments/PROGRAM.md, rule 8).
 *
 * Some providers number payments inside one merchant, so two merchants may be told of the same number, and test and live may repeat one. `environment` and
 * `merchant` are part of the key for those. Every row already held keeps two empty ones, and whatever is settled the old way goes on writing them empty,
 * so its key is exactly as narrow as it was. The wide key goes on before the narrow one goes.
 */
return new class extends Migration {
    private const TABLE = 'gateway_confirmations';

    private const BEFORE = 'gateway_confirmations_gateway_reference_unique';

    private const AFTER = 'gc_scope_reference_unique';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach (['environment' => 8, 'merchant' => 100] as $name => $length) {
            if (!Schema::hasColumn(self::TABLE, $name)) {
                Schema::table(self::TABLE, static fn (Blueprint $table) => $table->string($name, $length)->default(''));
            }
        }

        if (!Schema::hasIndex(self::TABLE, self::AFTER)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->unique(['gateway', 'reference', 'environment', 'merchant'], self::AFTER));
        }

        if (Schema::hasIndex(self::TABLE, self::BEFORE)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropUnique(self::BEFORE));
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, 'merchant')) {
            return;
        }

        if (DB::table(self::TABLE)->where('merchant', '<>', '')->orWhere('environment', '<>', '')->exists()) {
            throw new RuntimeException('Confirmations are held within their merchant. Rolling this migration back would let one of them settle another payment.');
        }

        if (!Schema::hasIndex(self::TABLE, self::BEFORE)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->unique(['gateway', 'reference'], self::BEFORE));
        }

        if (Schema::hasIndex(self::TABLE, self::AFTER)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropUnique(self::AFTER));
        }

        Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn(['environment', 'merchant']));
    }
};
