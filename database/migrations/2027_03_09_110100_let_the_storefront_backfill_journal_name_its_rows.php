<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a journalled batch say WHICH rows it wrote, lets its range be a range of text keys, and records that it was undone (M3-02).
 *
 *  - `from_key` / `to_key`: the range of a table whose key is text. A payment's id is a UUID and does not fit the two number columns, which
 *    keep holding the range of every table with a numeric key exactly as before; a batch fills one pair or the other, so the number pair may
 *    now be empty.
 *  - `written_rows`: the ids the batch wrote, under the market each was given. A range is not enough to go back by: a row inside it that
 *    already named a market was never this run's to empty. `country` keeps being the market the run falls back on.
 *  - `rows_emptied`, `kept_rows`, `fingerprint_undone`, `undone_by`, `undone_at`: the way back, journalled on the line of the batch it undoes,
 *    with the ids it left as they were because somebody else had written them since.
 *
 * Additive: every new column is nullable, no line is rewritten, and a batch journalled before this has no list of rows and is therefore
 * never undone by a guess.
 */
return new class extends Migration
{
    private const TABLE = 'storefront_backfill_journal';

    private const TEXT_RANGE_UNIQUE = 'storefront_backfill_one_text_batch_unique';

    private const COLUMNS = ['from_key', 'to_key', 'written_rows', 'rows_emptied', 'kept_rows', 'fingerprint_undone', 'undone_by', 'undone_at'];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, 'written_rows')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger('from_id')->nullable()->change();
            $table->unsignedBigInteger('to_id')->nullable()->change();
        });

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->string('from_key', 64)->nullable();
            $table->string('to_key', 64)->nullable();
            $table->longText('written_rows')->nullable();
            $table->unsignedInteger('rows_emptied')->nullable();
            $table->longText('kept_rows')->nullable();
            $table->string('fingerprint_undone', 64)->nullable();
            $table->unsignedBigInteger('undone_by')->nullable();
            $table->timestamp('undone_at')->nullable();

            $table->unique(['run', 'table_name', 'column_name', 'from_key'], self::TEXT_RANGE_UNIQUE);
        });
    }

    /** Without these columns a run could no longer be undone, so it is refused while any batch carries what they hold. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, 'written_rows')) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull('written_rows')->orWhereNotNull('from_key')->orWhereNotNull('undone_at')->exists()) {
            throw new RuntimeException('The backfill journal names the rows its batches wrote. Rolling this migration back would leave no way to undo them.');
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropUnique(self::TEXT_RANGE_UNIQUE);
        });

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNS);
        });

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger('from_id')->nullable(false)->change();
            $table->unsignedBigInteger('to_id')->nullable(false)->change();
        });
    }
};
