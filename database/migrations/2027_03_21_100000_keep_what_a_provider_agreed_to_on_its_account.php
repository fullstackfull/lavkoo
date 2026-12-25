<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The currencies a provider confirmed for a company's own account with it, kept with that account (D2-05, D2-09).
 *
 * One JSON object, by currency code: who confirmed it, on which day and under which reference, and the smallest and the largest order it takes where
 * the provider sets such limits. It is a `text` because no engine is asked to look into it: MariaDB has no JSON type of its own, and MySQL's compares
 * unlike the text it was written as.
 *
 * Nothing is backfilled. Null is "nothing is on record", which is every account of today, and the register of config/gcc.php goes on answering for it.
 */
return new class extends Migration {
    private const TABLE = 'payment_gateway_accounts';

    private const AGREED = 'agreed_currencies';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, self::AGREED)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->text(self::AGREED)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, self::AGREED)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropColumn(self::AGREED);
            });
        }
    }
};
