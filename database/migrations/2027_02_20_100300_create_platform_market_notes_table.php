<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One market's operational log: what an operator wrote down for the next operator (GCC-20 level 2, L2-4).
 *
 * **Nothing reads it but a person.** No figure is derived from it, no gate consults it, no notification is sent for it, and the storefront of the
 * market it names cannot see it at all. It is the handover note a rota leaves itself -- "the courier is late in Kuwait, chased them at 11" -- and the
 * one thing it changes is that the next operator can read it instead of being told.
 *
 * **Why a table of its own rather than a line of the audit trail**, which is where the candidate list pointed. The trail's `context` is documented as
 * holding the status and the few parameters the API takes and "never ... any other value the request carried", and every other act of this class obeys
 * that: the trail records identifiers and never content. A two-thousand-character note IS content the request carried, so putting it there would have
 * meant rewriting that rule, which is a safety property and not a wording. The act still writes its own audit line -- with the note's id and its
 * length, not its text -- so the trail says that somebody wrote a note and this table says what it said.
 */
return new class extends Migration {
    private const TABLE = 'platform_market_notes';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();

            $market = $table->char('storefront_country', 2);
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $market->charset('ascii')->collation('ascii_bin');
            }

            $table->unsignedBigInteger('written_by');
            $table->timestamp('written_at');
            $table->text('note');
            $table->timestamps();

            $table->index(['storefront_country', 'id'], 'platform_market_notes_market_index');
        });
    }

    /** The table and its rows go: nothing is derived from a note, and half a handover log is worse than none. */
    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
