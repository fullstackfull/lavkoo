<?php

namespace App\Services\Privacy;

use App\Models\Order;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What is not settled between the shop and a customer. While something is, the conversations of a closed account stay: they are the proof of what was agreed.
 *
 * Read from the tables themselves and not through the models, which show an employee of one country only what is of that country.
 */
final class OpenMattersOfACustomer
{
    public const ORDER_ON_ITS_WAY = 'order_on_its_way';

    public const ORDER_UNPAID = 'order_unpaid';

    public const REFUND = 'refund';

    public const COMPLAINT = 'complaint';

    /** A refund is decided once it was refused, and over once the money went back. */
    private const REFUNDS_NOT_DECIDED = ['pending', 'approved'];

    /** @return list<string> */
    public function of(int $customerId): array
    {
        return $this->ofEach([$customerId])[$customerId] ?? [];
    }

    /**
     * @param list<int> $customerIds
     * @return array<int, list<string>> only the customers with something open
     */
    public function ofEach(array $customerIds): array
    {
        $open = [];
        foreach ($customerIds === [] ? [] : $this->questions() as $matter => $question) {
            foreach ($question?->whereIn('customer_id', $customerIds)->distinct()->pluck('customer_id') ?? [] as $customerId) {
                $open[(int) $customerId][] = $matter;
            }
        }

        return $open;
    }

    /** @param list<string> $matters @return list<string> */
    public static function inWords(array $matters): array
    {
        return array_map(static fn (string $matter): string => match ($matter) {
            self::ORDER_ON_ITS_WAY => translate('an_order_is_on_its_way'),
            self::ORDER_UNPAID => translate('an_order_is_not_paid'),
            self::REFUND => translate('a_refund_is_not_decided'),
            self::COMPLAINT => translate('a_complaint_is_open'),
        }, $matters);
    }

    /** @return array<string, ?Builder> null where this shop does not hold the table */
    private function questions(): array
    {
        $holdsOrders = Schema::hasColumns('orders', ['customer_id', 'is_guest', 'order_status']);

        return [
            self::ORDER_ON_ITS_WAY => $holdsOrders ? $this->orders()->whereIn('order_status', Order::ON_ITS_WAY) : null,
            self::ORDER_UNPAID => $holdsOrders && Schema::hasColumn('orders', 'payment_status')
                ? $this->orders()->where(['order_status' => 'delivered', 'payment_status' => 'unpaid']) : null,
            self::REFUND => Schema::hasColumns('refund_requests', ['customer_id', 'order_id', 'status']) ? $this->refunds() : null,
            self::COMPLAINT => Schema::hasColumns('support_tickets', ['customer_id', 'type', 'status']) ? DB::table('support_tickets')->where('type', 'Complaint')
                ->where(static fn (Builder $ticket): Builder => $ticket->where('status', '!=', 'close')->orWhereNull('status')) : null,
        ];
    }

    private function orders(): Builder
    {
        return DB::table('orders')->where('is_guest', 0);
    }

    /** A guest is numbered by a counter of their own, and a refund does not say which of the two its number is; its order does. */
    private function refunds(): Builder
    {
        return DB::table('refund_requests')->whereIn('status', self::REFUNDS_NOT_DECIDED)
            ->whereNotExists(static fn (Builder $order): Builder => $order->from('orders')->whereColumn('orders.id', 'refund_requests.order_id')->where('orders.is_guest', 1));
    }
}
