<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A customer's phone number in its one spelling, beside the spelling they typed (A2-06, decision D5).
 *
 * `users.phone` keeps what was typed, and every search for an account by its number has to guess the spellings that could have been typed. A number
 * stored with a space or a dash in it is none of them, so a second account for it could not be refused. This column holds the number once, as
 * {@see \App\Services\Identity\CustomerPhone::canonical()} writes it: a plus sign, the country code, and the national digits with no leading zero.
 *
 * Additive, and nothing that exists is touched. The column is nullable and filled for no row here: the model writes it when a phone number is saved, and
 * `php artisan gcc:identity:backfill-canonical-phone` fills the accounts that were there before. NULL means the number has not been read yet, or that
 * no market of ours can read it.
 *
 * INDEXED, because a creation path asks it on every registration, and NOT unique: accounts that already share a number have not been counted, and a
 * unique key would stop the deploy on the first pair of them. On MySQL and MariaDB it is compared byte for byte (ascii_bin): it holds a plus sign and
 * digits, and nothing in it has a case or an accent.
 */
return new class extends Migration {
    private const TABLE = 'users';

    private const COLUMN = 'canonical_phone';

    private const INDEX = 'users_canonical_phone_index';

    /** A plus sign and the fifteen digits an international number may have, with room to spare. */
    private const LENGTH = 20;

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $column = $table->string(self::COLUMN, self::LENGTH)->nullable();

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $column->charset('ascii')->collation('ascii_bin');
            }

            $table->index(self::COLUMN, self::INDEX);
        });
    }

    /**
     * Refused while any account holds one. Most of them could be read from `phone` again, but not all: a number typed without a country code was read in
     * the market its customer was shopping in, and that market is written nowhere else.
     */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException(
                'Customer accounts hold a canonical phone number. Rolling this migration back would forget which market a number with no '
                . 'country code was read in.',
            );
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (Schema::hasIndex(self::TABLE, self::INDEX)) {
                $table->dropIndex(self::INDEX);
            }

            $table->dropColumn(self::COLUMN);
        });
    }
};
