<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a rider earned and what cash they hold, in each currency the orders were in (i:140).
 *
 * `deliveryman_wallets` holds one row per rider and names no currency. That row stays, stays unlabelled, and is the PLATFORM'S OWN MONEY: every balance
 * already on it is that, so nothing is rewritten here. A rider who delivers an order sold in another currency gets a row of this table for it, whose four
 * figures mean what the four of the same names on the old row mean, in the currency the row names.
 *
 * The ledger gains the currency of each of its rows for the same reason `withdraw_requests` has one: 10.500 beside no name could be either money. A row
 * written before this, or while the setting is off, names none and is the platform's own.
 *
 * Nothing reads any of it until `gcc.couriers.cash_is_kept_per_currency` is on.
 */
return new class extends Migration
{
    private const BALANCES = 'deliveryman_balances';

    private const LEDGER = 'delivery_man_transactions';

    private const CURRENCY = 'currency_code';

    public function up(): void
    {
        if (!Schema::hasTable(self::BALANCES)) {
            Schema::create(self::BALANCES, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('delivery_man_id');
                $table->string(self::CURRENCY, 8);
                $table->decimal('current_balance', 40, 20)->default(0);
                $table->decimal('cash_in_hand', 40, 20)->default(0);
                $table->decimal('pending_withdraw', 40, 20)->default(0);
                $table->decimal('total_withdraw', 40, 20)->default(0);
                $table->timestamps();
                // One row for a rider and a currency: two deliveries credited at once must meet on it, not open two.
                $table->unique(['delivery_man_id', self::CURRENCY], 'deliveryman_balances_rider_currency_unique');
            });
        }

        if (Schema::hasTable(self::LEDGER) && !Schema::hasColumn(self::LEDGER, self::CURRENCY)) {
            Schema::table(self::LEDGER, fn (Blueprint $table) => $table->string(self::CURRENCY, 8)->nullable());
        }
    }

    /** Refused while a rider has a balance of their own in another currency, or a ledger row names one: neither can be told again from what would be left. */
    public function down(): void
    {
        $ledgerNamesCurrencies = Schema::hasTable(self::LEDGER) && Schema::hasColumn(self::LEDGER, self::CURRENCY);

        if (
            (Schema::hasTable(self::BALANCES) && DB::table(self::BALANCES)->exists())
            || ($ledgerNamesCurrencies && DB::table(self::LEDGER)->whereNotNull(self::CURRENCY)->exists())
        ) {
            throw new RuntimeException('A rider has money recorded in a currency of its own. Rolling this migration back would forget which.');
        }

        Schema::dropIfExists(self::BALANCES);

        if ($ledgerNamesCurrencies) {
            Schema::table(self::LEDGER, fn (Blueprint $table) => $table->dropColumn(self::CURRENCY));
        }
    }
};
