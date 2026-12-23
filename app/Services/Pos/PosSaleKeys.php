<?php

namespace App\Services\Pos;

use Illuminate\Support\Facades\DB;

/**
 * The keys the seller app sends its till sales under, one row for each sale of a shop.
 *
 * A key belongs to the sale that claimed it, in the transaction that wrote the order. A key that was committed WITHOUT an order was claimed by
 * {@see UnsentSaleWriteOff}: the shop has declared that sale lost, and it is never written afterwards.
 */
class PosSaleKeys
{
    private const TABLE = 'pos_sale_idempotency_keys';

    /** False when the key is held already, whether its sale has been written or another request is still writing it. */
    public function claim(int $sellerId, string $key): bool
    {
        return DB::table(self::TABLE)->insertOrIgnore([
            'seller_id' => $sellerId, 'idempotency_key' => $key, 'order_id' => null, 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    /** The order the key placed, or null when it placed none. After a refused claim ask with the lock, which reads what the other request committed. */
    public function orderOf(int $sellerId, string $key, bool $lock = false): ?int
    {
        $sale = DB::table(self::TABLE)->where(['seller_id' => $sellerId, 'idempotency_key' => $key]);
        $orderId = $lock ? $sale->lockForUpdate()->value('order_id') : $sale->value('order_id');

        return $orderId === null ? null : (int) $orderId;
    }

    public function recordOrder(int $sellerId, string $key, int $orderId): void
    {
        DB::table(self::TABLE)->where(['seller_id' => $sellerId, 'idempotency_key' => $key])->update(['order_id' => $orderId, 'updated_at' => now()]);
    }

    public function isWrittenOff(int $sellerId, string $key): bool
    {
        return DB::table(self::TABLE)->where(['seller_id' => $sellerId, 'idempotency_key' => $key])->whereNull('order_id')->exists();
    }
}
