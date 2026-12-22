<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What proves that a caller is the guest it names (A2-07, `docs/address/README.md` decision 9).
 *
 * A guest of the mobile API is known by `guest_users.id` and by nothing else, so whoever holds the number is that guest. This column holds the
 * SHA-256 of a secret given to the guest beside its id and told to nobody again: 64 hexadecimal characters, and never the secret itself, so
 * reading this table answers for no guest. {@see \App\Services\Identity\GuestIdentifier} writes it and asks for it.
 *
 * Additive, and nothing that exists is touched: the column is nullable with no backfill, and a guest without a secret is every guest there has
 * been. No index, because the row is always found by its primary key and the hash is only ever compared.
 */
return new class extends Migration {
    private const TABLE = 'guest_users';

    private const COLUMN = 'secret_hash';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->string(self::COLUMN, 64)->nullable();
        });
    }

    /**
     * Refused while any guest holds a secret. Dropping the column would leave that guest's cart, addresses and orders to anybody who knows its
     * id, and the secret could not be given back: nobody but the guest has it. A host that wants the column gone empties it deliberately first.
     */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException('Guests hold a secret. Rolling this migration back would leave each of them to whoever knows its id.');
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::COLUMN);
        });
    }
};
