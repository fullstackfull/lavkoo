<?php

namespace App\Services\Odoo\Documents\Recording;

use App\Services\Odoo\Documents\Corrections\RefundsOfTheEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** All that the documents of an order depend on, in one word that changes when any of it does. */
class MoneyOfAnOrder
{
    public const PAID = 'paid';

    private const DELIVERED = 'delivered';

    /** Where money taken for an order or given back of it is written down, and what of the row matters. */
    private const ROWS = [
        'order_payment_shares' => ['id', 'payment_id', 'covered_amount'],
        'refund_requests' => ['id', 'status', 'amount', 'payment_info'],
        'refund_transactions' => ['id', 'amount', 'payment_status', 'payment_method'],
        'cancellation_returns' => ['id', 'way', 'amount'],
        'order_edit_histories' => ['id', 'order_due_payment_status', 'order_return_payment_status', 'order_return_payment_method'],
        'myfatoorah_refunds' => ['id', 'status'],
    ];

    public function __construct(private readonly RefundsOfTheEngine $engine)
    {
    }

    /** Null while there is nothing to tell: neither was it paid, nor handed over, nor was anything given back. */
    public function version(object $order): ?string
    {
        $rows = [];
        foreach (self::ROWS as $table => $columns) {
            $rows[$table] = Schema::hasTable($table) ? DB::table($table)->where('order_id', $order->id)->orderBy('id')->get($columns)->all() : [];
        }
        $isGivenBack = $rows['refund_requests'] !== [] || $rows['cancellation_returns'] !== [] || $order->order_status === 'canceled' && $rows['order_payment_shares'] !== [];
        if ($order->payment_status !== self::PAID && $order->order_status !== self::DELIVERED && !$isGivenBack) {
            return null;
        }

        return substr(hash('sha256', json_encode([
            $order->payment_status, $order->order_status, $order->payment_method, $order->order_amount, $order->edit_due_amount ?? null, $order->edit_return_amount ?? null,
            $rows, $this->captured(payments: $payments = array_column($rows['order_payment_shares'], 'payment_id')), ...$this->sentBack(payments: $payments),
        ], JSON_THROW_ON_ERROR)), 0, 32);
    }

    /**
     * What a gateway sent back of these payments without naming an order, and whatever the engine of payments was asked to. Nothing at all where there is none, so that the version of every other order stays as it was.
     *
     * @param list<string> $payments
     * @return list<list<object>>
     */
    private function sentBack(array $payments): array
    {
        $sent = $payments !== [] && Schema::hasTable('myfatoorah_refunds') && Schema::hasTable('myfatoorah_payment_attempts')
            ? DB::table('myfatoorah_refunds')->whereNull('order_id')->whereIn('payment_attempt_id', DB::table('myfatoorah_payment_attempts')->whereIn('payment_request_id', $payments)->select('id'))
                ->orderBy('id')->get(['id', 'status'])->all()
            : [];

        $ofTheEngine = $this->engine->of(payments: $payments)->map(static fn (object $refund): array => [$refund->id, $refund->state])->all();

        return [...($sent === [] ? [] : [$sent]), ...($ofTheEngine === [] ? [] : [$ofTheEngine])];
    }

    /**
     * @param list<string> $payments
     * @return list<object>
     */
    private function captured(array $payments): array
    {
        return $payments !== [] && Schema::hasTable('bnpl_payment_attempts')
            ? DB::table('bnpl_payment_attempts')->whereIn('payment_request_id', $payments)->orderBy('id')->get(['id', 'captured_amount', 'refunded_amount'])->all()
            : [];
    }
}
