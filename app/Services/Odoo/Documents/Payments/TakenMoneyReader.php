<?php

namespace App\Services\Odoo\Documents\Payments;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\Data\TakenMoney;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\WhatAPaymentCovered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The payments of an order from where each was written down: the shares of a gateway and of the wallet, and what was handed over by hand. */
class TakenMoneyReader
{
    public const WALLET = 'wallet';

    /** The ways that leave no row of a payment. What of the order no other payment covered was handed over this way. */
    private const BY_HAND = ['cash_on_delivery', 'cash', 'card'];

    /** What a customer says they sent. The line of the bank is the payment, and it is matched there. */
    private const A_CLAIM = 'offline_payment';

    public function __construct(private readonly WhatAPaymentCovered $covered)
    {
    }

    /** @return list<TakenMoney> */
    public function of(PaidOrder $order): array
    {
        $taken = $this->covered->of($order->id)->map(fn (object $share): TakenMoney => $this->ofAShare(order: $order, share: $share))->values()->all();
        $left = $order->total->minus(Money::sum(array_map(static fn (TakenMoney $one): Money => $one->ofTheOrder, $taken)));
        if (!$order->isPaid || !$left->isPositive()) {
            return $taken;
        }
        if (!in_array($order->paidWith, self::BY_HAND, true)) {
            throw new DocumentWaits(reason: $order->paidWith === self::A_CLAIM ? DocumentWaits::THE_BANK_PROVES_IT : DocumentWaits::PAYMENT_NOT_RECORDED, about: $order->paidWith);
        }

        return [...$taken, new TakenMoney(
            ref: new LocalRef(type: 'payment', id: "order.{$order->id}"),
            amount: $left,
            currency: $order->currency,
            ofTheOrder: $left,
            way: $order->paidWith,
            takenAt: (string) (DB::table('order_status_histories')->where('order_id', $order->id)->where('status', 'delivered')->min('created_at') ?? $order->placedAt),
        )];
    }

    private function ofAShare(PaidOrder $order, object $share): TakenMoney
    {
        $isFromTheWallet = $share->payment_type === WhatAPaymentCovered::WALLET;
        $ofTheOrder = Money::of($share->covered_amount)->times($order->rate)->round($order->decimals);

        return new TakenMoney(
            ref: new LocalRef(type: $isFromTheWallet ? 'wallet_entry' : 'payment', id: (string) $share->payment_id),
            // The wallet is debited in the stored unit, which is not the money of the order. What it paid is what it covered.
            amount: $isFromTheWallet ? Money::of($share->covered_in_all)->times($order->rate)->round($order->decimals) : $this->captured(share: $share, decimals: $order->decimals),
            currency: $isFromTheWallet ? $order->currency : (string) ($share->payment_currency ?? ''),
            ofTheOrder: $ofTheOrder,
            way: $isFromTheWallet ? self::WALLET : (string) DB::table('payment_requests')->where('id', $share->payment_id)->value('payment_method'),
            takenAt: (string) $share->created_at,
        );
    }

    /** A promise to pay later is no money until it is captured, and then it is what was captured. */
    private function captured(object $share, int $decimals): ?Money
    {
        $promise = Schema::hasTable('bnpl_payment_attempts')
            ? DB::table('bnpl_payment_attempts')->where('payment_request_id', $share->payment_id)->whereNotNull('authorised_at')->orderByDesc('id')->first()
            : null;
        if ($promise === null) {
            return Money::of($share->payment_amount)->round($decimals);
        }
        $captured = Money::of($promise->captured_amount ?? 0);

        return $captured->isPositive() ? $captured->round($decimals) : null;
    }
}
