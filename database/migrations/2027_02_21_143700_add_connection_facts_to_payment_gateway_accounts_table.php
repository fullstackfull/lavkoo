<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What has been learned about a company's own merchant account by calling it, kept on that account's row (D2-07).
 *
 * Three things are learned from a MyFatoorah account and are true of no other: which invoice lookups answer on it, which payment methods its merchant
 * has enabled, and how its last connection test went. The platform's own account keeps them in its settings row, which is one row for one account. A
 * company's account had nowhere to keep them, and written into the platform's row they would have been read back as facts about the platform's.
 *
 * Additive: one nullable column with no backfill. NULL is "nothing has been learned yet", which is the truth about every account there is, and it is what
 * App\Services\MyFatoorah\ConnectionFacts, its only writer and only reader, also answers on a host this migration has not reached. No secret is stored
 * here: each fact carries a SHA-256 fingerprint of the connection it was learned on, and never the key itself.
 */
return new class extends Migration {
    private const TABLE = 'payment_gateway_accounts';

    private const COLUMN = 'connection_facts';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->text(self::COLUMN)->nullable();
        });
    }

    /**
     * Refused while an account holds what was learned on it: without the proof that a lookup works there, an invoice the merchant does not know is no
     * longer told from a lookup it does not allow. A host that wants the column gone empties it deliberately first.
     */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::COLUMN)->exists()) {
            throw new RuntimeException('Gateway accounts hold what was learned about their connection. Rolling this migration back would forget it.');
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::COLUMN);
        });
    }
};
