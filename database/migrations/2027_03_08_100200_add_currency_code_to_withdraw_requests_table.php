<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A withdrawal request says what its amount is counted in (d:144).
 *
 * The amount is drawn from the shop's one wallet, whose currency is that of the sales behind it and moves with them: a shop that has sold only in
 * Kuwait holds dinars, and the day it sells in Riyadh too its wallet holds a number that is in neither. What was asked for before that day was asked
 * for in dinars and stays so, which only the request itself can say.
 *
 * The wallet is given no such column, because there is no one currency it could name for a shop of two countries.
 *
 * Empty where the wallet has no currency to name, and on every request already filed: nothing is filled in here. A courier's request is a row of this
 * table too, and what it is counted in is the courier's wallet's to say.
 */
return new class extends Migration
{
    private const TABLE = 'withdraw_requests';

    private const CURRENCY = 'currency_code';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, self::CURRENCY)) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->string(self::CURRENCY, 8)->nullable());
        }
    }

    /** Refused while a request names its currency: the amount alone cannot tell it again. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::CURRENCY)) {
            return;
        }

        if (DB::table(self::TABLE)->whereNotNull(self::CURRENCY)->exists()) {
            throw new RuntimeException('A withdrawal request names the currency of its amount. Rolling this migration back would forget it.');
        }

        Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn(self::CURRENCY));
    }
};
