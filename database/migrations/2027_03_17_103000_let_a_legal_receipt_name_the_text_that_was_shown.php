<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A legal receipt names the text the customer was SHOWN (GCC-11, J-15), which is not always a numbered version of a storefront's document in force at the moment of the order.
 *
 * - `shown_version`: the version the customer's side named, as it was named.
 * - `shown_standing`: what that version is: in_force, replaced, revoked or unknown. Null when none was named, as on every row written before this.
 * - `page_slug` and `page_saved_at`: the page of the platform that was shown, which has no number, and the moment it was last saved.
 *
 * The document's id, version and hash may be empty from now on: a page of the platform has no document, and of a version nobody published nothing more is known.
 *
 * Additive: every row that exists keeps what it holds, and the receipts of today are written the same before this has run.
 */
return new class extends Migration {
    private const TABLE = 'storefront_legal_acceptances';

    private const SHOWN = ['shown_version', 'shown_standing', 'page_slug', 'page_saved_at'];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $missing = array_values(array_filter(self::SHOWN, static fn (string $column): bool => !Schema::hasColumn(self::TABLE, $column)));

        if ($missing === []) {
            return;
        }

        // Before the new columns, whose presence is what says that all of this has run.
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger('legal_document_id')->nullable()->change();
            $table->unsignedInteger('document_version')->nullable()->change();
            $table->char('document_hash', 64)->nullable()->change();
        });

        Schema::table(self::TABLE, function (Blueprint $table) use ($missing): void {
            foreach ($missing as $column) {
                match ($column) {
                    'shown_version' => $table->string($column, 80)->nullable(),
                    'shown_standing' => $table->string($column, 16)->nullable(),
                    'page_slug' => $table->string($column)->nullable(),
                    'page_saved_at' => $table->timestamp($column)->nullable(),
                };
            }
        });
    }

    /** Refused while a receipt says something only these columns hold: which text a customer was shown cannot be worked out again. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumns(self::TABLE, self::SHOWN)) {
            return;
        }

        $namesWhatWasShown = DB::table(self::TABLE)->whereNull('legal_document_id')->orWhereNull('document_version')->orWhereNull('document_hash');
        foreach (self::SHOWN as $column) {
            $namesWhatWasShown->orWhereNotNull($column);
        }

        if ($namesWhatWasShown->exists()) {
            throw new RuntimeException('Legal acceptances name the text that was shown. Rolling this migration back would forget what each customer agreed to.');
        }

        Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn(self::SHOWN));

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger('legal_document_id')->nullable(false)->change();
            $table->unsignedInteger('document_version')->nullable(false)->change();
            $table->char('document_hash', 64)->nullable(false)->change();
        });
    }
};
