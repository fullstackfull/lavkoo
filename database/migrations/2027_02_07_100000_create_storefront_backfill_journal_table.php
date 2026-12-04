<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a storefront backfill did, batch by batch, so that it can be stopped, resumed and checked afterwards (M3-02).
 *
 * The historical rows of this platform were all sold in one market, and the storefront columns added for the six markets are null on every
 * one of them. Setting them is not a one-line update: the tables are the largest the installation has, a run has to be interruptible, and
 * afterwards somebody has to be able to say what was changed rather than take the word of a command that has finished.
 *
 * One row here is one BATCH: the table and column it touched, the primary-key range, how many rows were null before, how many it set, and a
 * fingerprint of the range taken before and after. A repeat of the same run reads these rows and skips what is already done; a verification
 * recomputes the fingerprints and compares.
 *
 * **Additive and dormant.** The table starts empty and nothing writes it until an operator runs `gcc:storefront:backfill-saudi --apply`,
 * which is dry by default and refuses the production environment unless told twice.
 */
return new class extends Migration
{
    private const TABLE = 'storefront_backfill_journal';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            // Which run this batch belongs to: an operator's own label, so two runs of different scopes are told apart.
            $table->string('run', 64);
            $table->string('table_name', 64);
            $table->string('column_name', 64);
            $table->char('country', 2);
            // The primary-key range this batch covered, inclusive.
            $table->unsignedBigInteger('from_id');
            $table->unsignedBigInteger('to_id');
            $table->unsignedInteger('rows_without_a_country');
            $table->unsignedInteger('rows_written');
            // sha256 of the shape of the range, before and after: rows, rows with no country, and the range's own bounds.
            $table->string('fingerprint_before', 64);
            $table->string('fingerprint_after', 64);
            $table->boolean('verified')->default(false);
            $table->unsignedBigInteger('applied_by')->nullable();
            $table->timestamps();

            $table->unique(['run', 'table_name', 'column_name', 'from_id'], 'storefront_backfill_one_batch_unique');
            $table->index(['table_name', 'column_name'], 'storefront_backfill_table_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
