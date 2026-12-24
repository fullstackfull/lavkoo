<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The database refuses two companies with one invoice series (GCC-13, D1-03). A company's next invoice number is worked out from its series key alone, so two
 * companies with one key would be numbered in one sequence. `gcc:legal-entity:upsert` refuses it first and says who has the key; this is the floor under it,
 * and under any writer that comes later. A company with no series is outside the key: every engine lets NULL repeat.
 *
 * Where two companies share a key already, nothing is added and nothing is changed: which of them keeps it is a person's decision, and a migration that threw
 * here would stop every migration behind it over a key that nothing reads yet. `gcc:legal-entity:list` names them. Once each has its own series, the key can be
 * added by hand: ALTER TABLE legal_entities ADD UNIQUE legal_entities_invoice_series_unique (invoice_series_key).
 */
return new class extends Migration {
    private const TABLE = 'legal_entities';

    private const COLUMN = 'invoice_series_key';

    private const INDEX = 'legal_entities_invoice_series_unique';

    public function up(): void
    {
        if (!Schema::hasColumn(self::TABLE, self::COLUMN) || Schema::hasIndex(self::TABLE, self::INDEX) || $this->twoCompaniesShareASeries()) {
            return;
        }

        Schema::table(self::TABLE, fn (Blueprint $table) => $table->unique(self::COLUMN, self::INDEX));
    }

    /** Dropping the key loses no row: the command keeps refusing what it refused. */
    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropUnique(self::INDEX));
        }
    }

    /** Asked of the engine, because the key will compare the way the engine does and not the way PHP does. */
    private function twoCompaniesShareASeries(): bool
    {
        return DB::table(self::TABLE)->select(self::COLUMN)->whereNotNull(self::COLUMN)->groupBy(self::COLUMN)->havingRaw('COUNT(*) > 1')->exists();
    }
};
