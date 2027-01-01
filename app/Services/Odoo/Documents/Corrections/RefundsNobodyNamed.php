<?php

namespace App\Services\Odoo\Documents\Corrections;

use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\MyFatoorahRefund;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Data\GivenMoney;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\WhatAPaymentCovered;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Money a gateway sent back that a person asked for at its own page, so no request of the refund desk stands behind it. */
class RefundsNobodyNamed
{
    public function __construct(private readonly WhatAPaymentCovered $covered, private readonly RefundsOfTheEngine $engine)
    {
    }

    /** @return list<GivenMoney> */
    public function of(PaidOrder $order): array
    {
        $payments = $this->covered->of($order->id)->where('payment_type', WhatAPaymentCovered::GATEWAY)->pluck('payment_id')->map(strval(...))->all();

        return $this->throughMyFatoorah(order: $order, payments: $payments)->concat($this->ofAPromiseToPayLater(payments: $payments))->concat($this->ofTheEngine(order: $order, payments: $payments))
            ->map(fn (object $refund): ?GivenMoney => $this->read(order: $order, refund: $refund))->filter()->values()->all();
    }

    private function read(PaidOrder $order, object $refund): ?GivenMoney
    {
        $paidFor = $refund->order_id === null ? $this->covered->byThePayment(WhatAPaymentCovered::GATEWAY, (string) $refund->payment)->pluck('order_id')->map(intval(...)) : collect([$order->id]);
        // Of a payment for several orders it is asked about once, at the first of them.
        if ($paidFor->min() !== $order->id) {
            return null;
        }

        return new GivenMoney(
            ref: new LocalRef(type: $refund->type, id: (string) $refund->id),
            amount: Money::of($refund->amount ?? 0)->round($order->decimals),
            line: null,
            quantity: null,
            way: match (true) {
                $refund->is_by_hand ?? false => null,
                filled($refund->way) => (string) $refund->way,
                default => $order->paidWith ?: null,
            },
            isCarriedOut: (bool) $refund->is_done,
            givenAt: (string) ($refund->done_at ?? $refund->updated_at),
            because: match (true) {
                $paidFor->count() > 1 => DocumentWaits::REFUND_NOT_NAMED,
                strtoupper((string) $refund->currency) !== $order->currency => DocumentWaits::PAID_IN_ANOTHER_CURRENCY,
                default => null,
            },
        );
    }

    /** @param list<string> $payments */
    private function throughMyFatoorah(PaidOrder $order, array $payments): Collection
    {
        if (!Schema::hasTable('myfatoorah_refunds') || !Schema::hasTable('myfatoorah_payment_attempts')) {
            return collect();
        }

        return DB::table('myfatoorah_refunds')
            ->leftJoin('myfatoorah_payment_attempts', 'myfatoorah_payment_attempts.id', '=', 'myfatoorah_refunds.payment_attempt_id')
            ->leftJoin('payment_requests', 'payment_requests.id', '=', 'myfatoorah_payment_attempts.payment_request_id')
            ->whereNull('myfatoorah_refunds.refund_request_id')
            ->whereIn('myfatoorah_refunds.status', MyFatoorahRefund::COUNTS_AGAINST_PAID)
            ->where(static fn (Builder $mine) => $mine->where('myfatoorah_refunds.order_id', $order->id)->orWhere(
                static fn (Builder $ofThePayment) => $ofThePayment->whereNull('myfatoorah_refunds.order_id')->whereIn('myfatoorah_payment_attempts.payment_request_id', $payments),
            ))
            ->orderBy('myfatoorah_refunds.id')
            ->get([
                'myfatoorah_refunds.id', 'myfatoorah_refunds.order_id', 'myfatoorah_refunds.amount', 'myfatoorah_refunds.currency', 'myfatoorah_refunds.status', 'myfatoorah_refunds.executed_at as done_at',
                'myfatoorah_refunds.updated_at', 'myfatoorah_payment_attempts.payment_request_id as payment', 'payment_requests.payment_method as way',
            ])
            ->map(static fn (object $refund): object => (object) ((array) $refund + ['type' => GivenMoney::BY_THE_GATEWAY, 'is_done' => $refund->status === MyFatoorahRefund::STATUS_EXECUTED]));
    }

    /** @param list<string> $payments */
    private function ofTheEngine(PaidOrder $order, array $payments): Collection
    {
        return $this->engine->of(payments: $payments)
            ->filter(static fn (object $refund): bool => $refund->decided === null && RefundsOfTheEngine::mayHaveLeft(refund: $refund) && in_array((int) $refund->order_id, [0, $order->id], true))
            ->map(static fn (object $refund): object => (object) ((array) $refund + [
                'type' => GivenMoney::BY_THE_GATEWAY, 'is_done' => RefundsOfTheEngine::hasLeft(refund: $refund), 'is_by_hand' => RefundsOfTheEngine::wasByHand(refund: $refund),
            ]));
    }

    /** @param list<string> $payments */
    private function ofAPromiseToPayLater(array $payments): Collection
    {
        if ($payments === [] || !Schema::hasTable('bnpl_attempt_operations') || !Schema::hasTable('bnpl_payment_attempts')) {
            return collect();
        }

        return DB::table('bnpl_attempt_operations')
            ->join('bnpl_payment_attempts', 'bnpl_payment_attempts.id', '=', 'bnpl_attempt_operations.attempt_id')
            ->whereIn('bnpl_payment_attempts.payment_request_id', $payments)
            ->where('bnpl_attempt_operations.operation', Operation::Refund->value)
            ->whereIn('bnpl_attempt_operations.state', [BnplAttemptOperation::REQUESTED, BnplAttemptOperation::SUCCEEDED])
            ->orderBy('bnpl_attempt_operations.id')
            ->get([
                'bnpl_attempt_operations.id', 'bnpl_attempt_operations.amount', 'bnpl_attempt_operations.currency', 'bnpl_attempt_operations.state', 'bnpl_attempt_operations.settled_at as done_at',
                'bnpl_attempt_operations.updated_at', 'bnpl_attempt_operations.idempotency_key', 'bnpl_payment_attempts.payment_request_id as payment', 'bnpl_payment_attempts.provider as way',
            ])
            ->filter(static fn (object $refund): bool => BnplOrderDesk::refundRequestNamedBy((string) $refund->idempotency_key) === null)
            ->map(static fn (object $refund): object => (object) ((array) $refund + ['order_id' => null, 'type' => GivenMoney::BY_THE_PROVIDER, 'is_done' => $refund->state === BnplAttemptOperation::SUCCEEDED]));
    }
}
