<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an approval needs before it can stand for ONE change of the panel, made once (G-14).
 *
 *  - `permission` and `country` are who may decide: the modules of the action itself, and the market it belongs to, or none when it belongs to
 *    the whole platform. Kept on the row so the inbox can list by them.
 *  - `live_key` is the keyed fingerprint of the change for as long as this request answers for it, and is emptied when the request is refused or
 *    when the same change is asked for again. Unique, so two attempts at one moment open one request.
 *  - `expires_at` is when an unanswered request, or an answered one nobody used, stops counting.
 *  - `used_at` is when the approval let its change through, which happens once.
 *
 * Every column is empty on every row that exists. A payout names none of them and never lapses, as before.
 */
return new class extends Migration {
    private const TABLE = 'approval_requests';

    private const LIVE_KEY_INDEX = 'approval_requests_live_key_unique';

    /** @var list<string> */
    private const COLUMNS = ['permission', 'country', 'live_key', 'expires_at', 'used_at'];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $words = [];

            if (!Schema::hasColumn(self::TABLE, 'permission')) {
                $words[] = $table->string('permission', 191)->nullable();
            }

            if (!Schema::hasColumn(self::TABLE, 'country')) {
                $words[] = $table->char('country', 2)->nullable();
            }

            if (!Schema::hasColumn(self::TABLE, 'live_key')) {
                $words[] = $table->char('live_key', 64)->nullable();
                $table->unique('live_key', self::LIVE_KEY_INDEX);
            }

            foreach (['expires_at', 'used_at'] as $moment) {
                if (!Schema::hasColumn(self::TABLE, $moment)) {
                    $table->timestamp($moment)->nullable();
                }
            }

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                foreach ($words as $word) {
                    $word->charset('ascii')->collation('ascii_bin');
                }
            }
        });
    }

    /**
     * Refused while a request of the panel exists. Without these columns an approval would no longer say which change it was given for, when it
     * stops counting or that it has already been used, and what is left would read as an approval of anything.
     */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $present = array_values(array_filter(self::COLUMNS, static fn (string $column): bool => Schema::hasColumn(self::TABLE, $column)));

        foreach ($present as $column) {
            if (DB::table(self::TABLE)->whereNotNull($column)->exists()) {
                throw new RuntimeException("Approval requests hold a {$column}. Rolling this migration back would leave approvals that say nothing of what they are for.");
            }
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($present): void {
            if (in_array(self::LIVE_KEY_INDEX, collect(Schema::getIndexes(self::TABLE))->pluck('name')->all(), true)) {
                $table->dropUnique(self::LIVE_KEY_INDEX);
            }

            if ($present !== []) {
                $table->dropColumn($present);
            }
        });
    }
};
