<?php

use App\Services\Identity\PasswordOfAPendingAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A guest who opens an account while paying types a password, and the payment kept it as it was typed. It keeps the hash now. This does the same for the
 * payments that are there: one of the last weeks may still open its account and is left the hash, an older one is left neither. It can run again.
 */
return new class extends Migration {
    private const TABLE = 'payment_requests';

    private const DAYS_AN_ACCOUNT_MAY_STILL_BE_OPENED = 30;

    public function up(): void
    {
        if (!Schema::hasColumn(self::TABLE, 'additional_data')) {
            return;
        }

        DB::table(self::TABLE)
            ->where('additional_data', 'like', '%"new_customer_info"%"password":%')
            ->select(['id', 'additional_data', 'created_at'])
            ->chunkById(200, static function (Collection $payments): void {
                foreach ($payments as $payment) {
                    $kept = self::withoutThePassword($payment);
                    $kept === null ?: DB::table(self::TABLE)->where(['id' => $payment->id, 'additional_data' => $payment->additional_data])->update(['additional_data' => $kept]);
                }
            });
    }

    /** Deliberately empty: a password that was taken out of a payment is kept nowhere, so it cannot be put back, and it is not to come back. */
    public function down(): void
    {
    }

    private static function withoutThePassword(object $payment): ?string
    {
        $kept = json_decode((string) $payment->additional_data, true);
        if (!is_array($kept['new_customer_info'] ?? null)) {
            return null;
        }

        $kept['new_customer_info'] = PasswordOfAPendingAccount::withoutTheTyped(
            newCustomer: $kept['new_customer_info'],
            mayStillBeOpened: $payment->created_at !== null && now()->subDays(self::DAYS_AN_ACCOUNT_MAY_STILL_BE_OPENED)->lte($payment->created_at),
        );

        return json_encode($kept);
    }
};
