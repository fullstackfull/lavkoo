<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What this platform still owes the push service about a phone (L-16): the phones that are to be moved from one set of topics to another, and the ones
 * whose registration is over and that are still to be taken off.
 *
 * **A push goes to a topic and reaches whoever is on it**, so what a phone is on is a fact of the push service and not of this table. The service can be
 * away at the moment a phone is to be moved, and a row that said the work was done, or that was gone, would leave the phone hearing what its operator may
 * not. `unsettled_at` says since when the topics of a row are the ones the phone MAY be on, and not the ones it is known to be on. `ended_at` says since
 * when nobody holds the registration any more: the row is of no session, is shown to nobody, and is deleted when the phone is off.
 *
 * Both are null for the rows that stand: they were written by a platform that spoke to no push service.
 */
return new class extends Migration {
    private const TABLE = 'platform_admin_devices';

    private const COLUMNS = ['unsettled_at', 'ended_at'];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, 'unsettled_at')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dateTime('unsettled_at')->nullable();
            });
        }

        if (!Schema::hasColumn(self::TABLE, 'ended_at')) {
            Schema::table(self::TABLE, static function (Blueprint $table): void {
                $table->dateTime('ended_at')->nullable();
            });
        }
    }

    /** Refused while a phone is still to be moved: nothing else says that it may be on a topic its operator may not hear. */
    public function down(): void
    {
        if (!Schema::hasColumns(self::TABLE, self::COLUMNS)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull('unsettled_at')->orWhereNotNull('ended_at')->exists()) {
            throw new RuntimeException(self::TABLE . ' records phones the push service has still to move. Rolling this migration back would leave them on topics nobody knows they are on.');
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
