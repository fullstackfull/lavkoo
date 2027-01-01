<?php

namespace App\Services\Refund;

use App\Models\CancellationReturn;
use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use App\Services\Staff\SensitiveAdminAction;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The cancelled orders that were paid and whose money nobody has given back: a guest's, one whose wallet would not take it, one of a country where money goes back
 * the way it was paid, and every one of a shop that leaves them to a person. It is the list the owner works through, and an order leaves it once.
 *
 * What the refund desk gave back of an order is off its amount here as it is for a cancellation ({@see WhatAnOrderStillHolds}), and an order that is written down as
 * given back is refused by the desk and by a second cancellation ({@see WhatACancellationGaveBack}).
 */
final class MoneyOwedAfterACancellation
{
    /** The customer said the wallet may have it. */
    public const INTO_THE_WALLET = 'into_the_wallet';

    public const THE_WAY_IT_WAS_PAID = 'the_way_it_was_paid';

    public const BY_BANK_TRANSFER = 'by_bank_transfer';

    public const IN_CASH = 'in_cash';

    /** It turned out that the customer is owed nothing: the payment never came, or it went back before this list was kept. */
    public const NOTHING_IS_OWED = 'nothing_is_owed';

    /** A person wrote that it went back by hand and nobody had handed it over ({@see MoneyGivenAnotherWay}): the order waits again with what is left. */
    public const NOT_HANDED_OVER = 'not_handed_over';

    public const WAYS = [self::INTO_THE_WALLET, self::THE_WAY_IT_WAS_PAID, self::BY_BANK_TRANSFER, self::IN_CASH, self::NOTHING_IS_OWED];

    public const GIVEN_BY_HAND = [self::THE_WAY_IT_WAS_PAID, self::BY_BANK_TRANSFER, self::IN_CASH];

    /** What nobody else can look up later has to be said in words. */
    public const NEED_A_WORD = [self::BY_BANK_TRANSFER, self::IN_CASH, self::NOTHING_IS_OWED];

    private const TABLE = 'cancellation_returns';

    public function __construct(
        private readonly MoneyHeldUntilDelivery $moneyHeld,
        private readonly CreditNotes $creditNotes,
        private readonly SensitiveAdminAction $sensitive,
        private readonly AuditLogger $audit,
        private readonly RefundsAtTheDesk $throughTheEngine,
    ) {
    }

    /** @return LengthAwarePaginator<int, Order> newest first, each with `still_owed` in the amounts the order is stored in */
    public function waiting(int $perPage): LengthAwarePaginator
    {
        $page = $this->orders()->with(['customer', 'seller.shop'])->orderByDesc('id')->paginate($perPage);
        $page->getCollection()->each(function (Order $order): void {
            $order->setAttribute('still_owed', $this->owedOn($order));
        });

        return $page;
    }

    public function count(): int
    {
        return Schema::hasTable(self::TABLE) ? $this->orders()->count() : 0;
    }

    /** What the customer of a cancelled order has still not got back, whatever door it went back through. */
    public function owedOn(Order $order): float
    {
        $left = WhatAnOrderStillHolds::of($order)->inAll - (float) (new WhatACancellationGaveBack())->forOrder($order);

        return max(0.0, round($left - $this->throughTheEngine->sentBeside(what: GivenBack::onCancellation($order->id), order: $order), 6));
    }

    /**
     * Writes down that a person gave the money of one order back, or that none is owed. False when somebody did already.
     *
     * @param string $way one of {@see WAYS} but the wallet's, which {@see CancellationRefund::payIntoTheWalletAsAgreed()} pays itself
     *
     * @throws \App\Exceptions\AuditLineNotWrittenException
     */
    public function close(Order $order, string $way, ?string $note, int|string|null $by): bool
    {
        return $this->sensitive->performMoneyAction(fn (): bool => DB::transaction(function () use ($order, $way, $note, $by): bool {
            DB::table('orders')->where('id', $order->getKey())->lockForUpdate()->value('id');
            $held = $this->orders()->withoutGlobalScopes()->whereKey($order->getKey())->first();
            if ($held === null) {
                return false;
            }

            $owed = $this->owedOn($held);
            // What a gateway was told to send from its own page was still held until now.
            $sent = $this->throughTheEngine->sentBeside(what: GivenBack::onCancellation($held->id), order: $held);
            $amount = match (true) {
                $way === self::NOTHING_IS_OWED => 0.0,
                // Of a gateway that is not asked from here the record says all that went back through it.
                $way === self::THE_WAY_IT_WAS_PAID && !$this->throughTheEngine->wasPaidHere(order: $held) => $owed + $sent,
                default => $owed,
            };
            if ($way !== self::NOTHING_IS_OWED && $amount <= 0.0) {
                return false;
            }
            if ($this->throughTheEngine->isMoreThanIsLeft(what: GivenBack::onCancellation($held->id), order: $held, stored: $way === self::NOTHING_IS_OWED ? 0.0 : $owed, isWrittenDown: false)) {
                return false;
            }
            CancellationReturn::query()->updateOrCreate(['order_id' => $held->id], ['way' => $way, 'amount' => $amount, 'note' => $note, 'admin_id' => $by]);

            $gone = $way === self::NOTHING_IS_OWED ? $sent : $owed + $sent;
            if ($gone > 0) {
                $this->moneyHeld->take(order: $held, amount: $gone);
                $this->creditNotes->afterMoneyWasGivenBack($held->id);
            }

            $this->audit->record(
                action: 'order.cancellation_paid_back_by_hand',
                subject: ['type' => 'order', 'id' => $held->id],
                context: array_filter(['way' => $way, 'amount' => $amount, 'note' => $note, 'customer_id' => $held->customer_id]),
                country: $held[OrderStorefrontSnapshot::COLUMN] ?: null,
            );

            return true;
        }));
    }

    /** The wallet has the money of a cancelled order. Where it had only its own part of it, the order stays on the list with the rest. */
    public function afterTheWalletWasPaid(Order $order, float $stored): void
    {
        if (!Schema::hasTable(self::TABLE) || round(WhatAnOrderStillHolds::of($order)->inAll - $stored, 6) > 0.0) {
            return;
        }

        $return = CancellationReturn::query()->firstOrNew(['order_id' => $order->id]);
        if (!$return->exists || $return->way === self::NOT_HANDED_OVER) {
            $return->fill(['way' => self::INTO_THE_WALLET, 'amount' => $stored])->save();
        }
    }

    /** @return Builder<Order> */
    private function orders(): Builder
    {
        $refundedByTheDesk = DB::table('refund_requests')->selectRaw('coalesce(sum(amount), 0)')->whereColumn('refund_requests.order_id', 'orders.id')->where('status', 'refunded');

        return Order::query()
            ->where(['order_status' => 'canceled', 'payment_status' => 'paid'])
            ->whereNot(static fn (Builder $till): Builder => $till->where('order_type', 'POS')->whereIn('payment_method', ['wallet', 'pay_by_wallet']))
            ->where('order_amount', '>', $refundedByTheDesk)
            ->whereNotIn('orders.id', CancellationReturn::query()->where('way', '!=', self::NOT_HANDED_OVER)->select('order_id'));
    }
}
