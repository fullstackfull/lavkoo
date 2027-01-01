<?php

namespace App\Services\Payments\Settlements;

use App\Models\Order;
use App\Models\PaymentRequest;
use App\Models\PaymentSettlementItem;
use App\Services\Payments\Settlements\Enums\ItemKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Which orders a payment paid for, and which payments an order was paid by. One payment may cover the orders of several shops, and one order may be paid twice. */
class OrdersOfAPayment
{
    /** What an order that was placed alone carries in place of a group. */
    private const NO_GROUP = 'def-order-group';

    /** @return Collection<int, string> what each order comes to, by its id; empty where the payment became no order that is known */
    public function of(PaymentSettlementItem $item): Collection
    {
        $first = $item->kind === ItemKind::Collected ? $item : ($item->parent ?? $item);
        $orders = Order::query()->withoutGlobalScopes()->select(['id', 'order_amount']);

        $orders = match (true) {
            $first->order_id !== null => $orders->whereKey($first->order_id),
            $first->order_group_id !== null && $first->order_group_id !== self::NO_GROUP => $orders->where('order_group_id', $first->order_group_id),
            $first->provider_reference !== null => $orders->where('transaction_ref', $this->numberOfItsOrders($first))->where('payment_method', $first->gateway),
            default => null,
        };

        return $orders === null ? collect() : $orders->toBase()->pluck('order_amount', 'id')->map(static fn (mixed $amount): string => (string) $amount);
    }

    /** @return Collection<int, PaymentSettlementItem> real money only, each collection with its refunds and disputes */
    public function collectedFor(int $order): Collection
    {
        $row = Order::query()->withoutGlobalScopes()->toBase()->where('id', $order)->first(['id', 'order_group_id', 'transaction_ref', 'payment_method']);
        if ($row === null) {
            return collect();
        }

        return PaymentSettlementItem::query()->ofLiveMoney()->where('kind', ItemKind::Collected->value)->with(['children.ties', 'ties', 'profile'])
            ->where(static function (Builder $either) use ($row): void {
                $either->where('order_id', $row->id);
                if (!in_array(trim((string) $row->order_group_id), ['', self::NO_GROUP], true)) {
                    $either->orWhere(static fn (Builder $of) => $of->whereNull('order_id')->where('order_group_id', (string) $row->order_group_id));
                }
                // Two gateways, or two merchants of one, may give two payments the same number: the payment itself says which one its orders carry.
                if (trim((string) $row->transaction_ref) !== '') {
                    $either->orWhere(static fn (Builder $of) => $of->whereNull('order_id')->where('gateway', (string) $row->payment_method)->where(static fn (Builder $by) => $by
                        ->whereIn('payment_key', PaymentRequest::query()->select('id')->where('transaction_id', (string) $row->transaction_ref))
                        ->orWhere(static fn (Builder $gone) => $gone->where('provider_reference', (string) $row->transaction_ref)
                            ->whereNotExists(static fn ($payment) => $payment->from('payment_requests')->whereColumn('payment_requests.id', 'payment_settlement_items.payment_key')))));
                }
            })->orderBy('id')->get();
    }

    private function numberOfItsOrders(PaymentSettlementItem $item): string
    {
        return (string) (PaymentRequest::query()->whereKey($item->payment_key)->value('transaction_id') ?? $item->provider_reference);
    }
}
