<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whose merchant account a MyFatoorah payment attempt was made through, and "one payment, one attempt" asked of that account alone.
 *
 * A payment id is MyFatoorah's number for a payment OF ONE MERCHANT ACCOUNT. While the platform had one account, a unique `payment_id` said exactly
 * that. A company's own account is another merchant, on a host of its own country, and may issue a number the platform's has issued too: that is
 * another payment, and it has to keep its number, because verification looks it up by it and a refund is asked for against it.
 *
 * `gateway_account_id` is the company's account (`payment_gateway_accounts.id`), or 0 for the platform's own, which is no row of that table. NOT
 * NULL on purpose: every engine here counts two nulls in a unique key as different, which would let one payment of the platform's be claimed twice.
 * `mode` is beside it because the sandbox is another merchant again. The number leads the key, so an attempt is still found by it alone.
 *
 * Nothing is backfilled. Every existing attempt takes 0, which is what it is, and rows that were unique without the account are unique with it.
 *
 * Rolling back is refused once an attempt is a company's, or once one number is held twice: the narrow key could not be put back, and which merchant
 * holds the money would be told by the payment's stamp alone.
 */
return new class extends Migration {
    private const TABLE = 'myfatoorah_payment_attempts';

    private const ACCOUNT = 'gateway_account_id';

    private const THE_PLATFORMS = 0;

    /** The key as `2026_11_08_100001` created it, which this widens. */
    private const UNIQUE_BEFORE = 'myfatoorah_payment_attempts_payment_id_unique';

    private const UNIQUE_AFTER = 'mf_attempts_one_payment_per_account';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, self::ACCOUNT)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unsignedBigInteger(self::ACCOUNT)->default(self::THE_PLATFORMS);
            });
        }

        // The wide key goes on first, so there is no moment at which one payment could be claimed by two attempts of one merchant.
        if (!Schema::hasIndex(self::TABLE, self::UNIQUE_AFTER)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique(['payment_id', self::ACCOUNT, 'mode'], self::UNIQUE_AFTER);
            });
        }

        if (Schema::hasIndex(self::TABLE, self::UNIQUE_BEFORE)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropUnique(self::UNIQUE_BEFORE);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::ACCOUNT)) {
            return;
        }

        $this->refuseToForgetWhosePaymentsTheyAre();

        if (!Schema::hasIndex(self::TABLE, self::UNIQUE_BEFORE)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->unique('payment_id', self::UNIQUE_BEFORE);
            });
        }

        // Before the column: SQLite rebuilds the table on a dropped column and refuses while an index still names it.
        if (Schema::hasIndex(self::TABLE, self::UNIQUE_AFTER)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropUnique(self::UNIQUE_AFTER);
            });
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropColumn(self::ACCOUNT);
        });
    }

    private function refuseToForgetWhosePaymentsTheyAre(): void
    {
        if (DB::table(self::TABLE)->where(self::ACCOUNT, '<>', self::THE_PLATFORMS)->exists()) {
            throw new RuntimeException('Payment attempts name the company account they were made through. Rolling this migration back would forget it.');
        }

        if (DB::table(self::TABLE)->whereNotNull('payment_id')->groupBy('payment_id')->havingRaw('COUNT(*) > 1')->select('payment_id')->exists()) {
            throw new RuntimeException('Two payment attempts hold one payment number, one of them in the sandbox. The key on the number alone cannot be put back.');
        }
    }
};
