<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whose books a queued Odoo entry belongs in (H2-10).
 *
 * `odoo_posting_queue` carried `odoo_company_id` -- a number read from whichever instance happened to be connected -- and nothing that said
 * which of the platform's own selling companies the fact was a fact OF. With one company that is the same thing. With a company per country
 * it is not: a Kuwaiti cost settled by a Kuwaiti channel account would have been drafted into the Saudi company's journal, under the Saudi
 * company's reference series, and the figures would have added up.
 *
 * The column is the company the entry is ATTRIBUTED to, derived from the account that produced it (`OdooEntryAttribution`) and frozen on
 * the queue row at the moment it is queued -- so a later change to the account cannot move an entry that is already in somebody's books.
 *
 * **Deliberately not part of the unique key.** That key is `(source_type, source_id, source_version)`, and it is what stops the same fact
 * being queued twice. Adding the company to it would mean the same cost could be queued once per company, which is the duplicate posting the
 * key exists to prevent; the entry for the wrong company is refused by `OdooPostingRun`, which never posts a row through a connection that
 * keeps another company's books.
 *
 * NULL is "no company was named", which is every row of every installation today and reads as the platform-wide connection's books.
 */
return new class extends Migration {
    private const TABLE = 'odoo_posting_queue';

    private const ENTITY = 'legal_entity_id';

    private const INDEX = 'opq_legal_entity_idx';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, self::ENTITY)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            // No foreign key, as nothing else in these tables has one: a queue row is a record of what was sent and must survive a
            // registry row being retired.
            $table->unsignedBigInteger(self::ENTITY)->nullable()->index(self::INDEX);
        });
    }

    /** The attribution of a posted entry cannot be worked out again once the account that produced it has moved, so it is not dropped lightly. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::ENTITY)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::ENTITY)->exists()) {
            throw new RuntimeException('Queued Odoo entries name the company whose books they belong in. Rolling this migration back would forget which.');
        }

        if (collect(Schema::getIndexes(self::TABLE))->contains(fn (array $index): bool => $index['name'] === self::INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropIndex(self::INDEX);
            });
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::ENTITY);
        });
    }
};
