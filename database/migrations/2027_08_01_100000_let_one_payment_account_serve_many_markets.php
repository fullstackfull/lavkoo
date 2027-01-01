<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an account of a gateway needs to say of itself before it can serve several markets (docs/payments/PROGRAM.md).
 *
 * The key "one account in use for a country, gateway and environment" stays as it is. An account of the new way is stored with `in_use` null, so that key
 * has room for it, and with `governed_by_assignments` true, which is how it is told from the account of a merchant that was replaced.
 *
 * `external_merchant` is how the provider itself calls the merchant and stays when its keys are changed; `credentials_version` counts those changes.
 * `is_shared_outside` is said by a person: another shop, with a database of its own, takes money through the same merchant.
 */
return new class extends Migration {
    private const TABLE = 'payment_gateway_accounts';

    private const COLUMNS = ['governed_by_assignments', 'region', 'terminal', 'external_merchant', 'credentials_version', 'is_shared_outside', 'verified_at', 'verified_by'];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $missing = array_filter(self::COLUMNS, static fn (string $column): bool => !Schema::hasColumn(self::TABLE, $column));
        if ($missing === []) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table) use ($missing): void {
            foreach ($missing as $column) {
                match ($column) {
                    'governed_by_assignments', 'is_shared_outside' => $table->boolean($column)->default(false),
                    'region' => $table->string($column, 32)->nullable(),
                    'terminal', 'external_merchant' => $table->string($column, 100)->nullable(),
                    'credentials_version' => $table->unsignedInteger($column)->default(1),
                    'verified_at' => $table->timestamp($column)->nullable(),
                    'verified_by' => $table->unsignedBigInteger($column)->nullable(),
                };
            }
        });
    }

    /** An account of the new way has no other home: without the column it would be read as the account of a replaced merchant. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, 'governed_by_assignments')) {
            return;
        }

        if (DB::table(self::TABLE)->where('governed_by_assignments', true)->exists()) {
            throw new RuntimeException('Payment accounts that serve several markets are stored here. Rolling this migration back would forget which they are.');
        }

        Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn(array_values(array_filter(
            self::COLUMNS,
            static fn (string $column): bool => Schema::hasColumn(self::TABLE, $column),
        ))));
    }
};
