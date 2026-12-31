<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two decisions of the owner, stored as answers of the page of operating rules, where each can be changed: the money of a cancelled order goes to the customer's
 * wallet by itself ({@see \App\Services\Refund\WhenACancellationRefundsTheWallet}), and the coupon of a cancelled order may be used again
 * ({@see \App\Services\Coupon\CouponsOfCancelledOrders}). An answer that is stored already is left as it is.
 */
return new class extends Migration {
    private const TABLE = 'business_settings';

    private const DECIDED = [
        'money_of_a_cancelled_order' => 'every_paid_cancellation',
        'coupon_comes_back_when_an_order_is_cancelled' => '1',
    ];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach (self::DECIDED as $rule => $answer) {
            if (!DB::table(self::TABLE)->where('type', $rule)->exists()) {
                DB::table(self::TABLE)->insert(['type' => $rule, 'value' => $answer, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            DB::table(self::TABLE)->whereIn('type', array_keys(self::DECIDED))->delete();
            Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
        }
    }
};
