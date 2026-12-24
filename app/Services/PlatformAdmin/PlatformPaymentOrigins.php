<?php

namespace App\Services\PlatformAdmin;

use App\Services\Payments\PaymentReturnsToItsStorefront;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which market a started payment belongs to, and which order it is for when it is for one that already stands.
 *
 * **A checkout's payment has no order.** The order is made when the money arrives, so until then all the payment knows is the storefront it was
 * started in, which it records. `payment_requests.attribute_id` is not an order either: every writer puts the moment of the start in it.
 *
 * **What an edited order still owes is paid for that order**, which the payment names, and the market is the order's own record.
 *
 * A payment that records no market has none here. It is never read as the default one.
 */
final class PlatformPaymentOrigins
{
    /** What `payment_requests.attribute` says of a checkout. */
    public const CHECKOUT = 'order';

    /** What it says of the payment of what an edited order still owes. */
    public const EDITED_ORDER = 'customer_order_edit_pay_due_amount';

    public function __construct(
        private readonly PlatformMarkets $markets,
        private readonly PaymentReturnsToItsStorefront $startedIn,
    ) {
    }

    /**
     * @param Collection<array-key, object> $payments rows of `payment_requests` with their `attribute` and `additional_data`
     *
     * @return Collection<array-key, array{market: ?string, order_id: ?int}> under the keys the payments came with
     */
    public function of(Collection $payments): Collection
    {
        $orderIds = $payments->map(fn (object $payment): ?int => $this->orderNamedBy(payment: $payment));
        $marketOfOrder = $this->marketsOfOrders(ids: $orderIds->filter()->unique()->values()->all());

        return $payments->map(function (object $payment, int|string $key) use ($orderIds, $marketOfOrder): array {
            $orderId = $orderIds[$key];

            if ($orderId === null) {
                return ['market' => $this->markets->normalise($this->startedIn->countryOf(payment: ['additional_data' => $payment->additional_data])), 'order_id' => null];
            }

            return array_key_exists($orderId, $marketOfOrder)
                ? ['market' => $marketOfOrder[$orderId], 'order_id' => $orderId]
                : ['market' => null, 'order_id' => null];
        });
    }

    /** The order a payment is for, by the payment's own record; null for one that was started before there was an order. */
    private function orderNamedBy(object $payment): ?int
    {
        if ($payment->attribute !== self::EDITED_ORDER) {
            return null;
        }

        $orderId = (int) (json_decode((string) $payment->additional_data, true)['order_id'] ?? 0);

        return $orderId > 0 ? $orderId : null;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, ?string> the recorded market of each of the orders that exist
     */
    private function marketsOfOrders(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $recorded = Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN);
        $orders = DB::table('orders')->whereIntegerInRaw('id', $ids)->get($recorded ? ['id', OrderStorefrontSnapshot::COLUMN] : ['id']);

        return $orders->mapWithKeys(fn (object $order): array => [
            (int) $order->id => $recorded ? $this->markets->normalise($order->{OrderStorefrontSnapshot::COLUMN}) : null,
        ])->all();
    }
}
