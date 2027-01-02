<?php

namespace App\Console\Commands;

use App\Services\Odoo\Documents\Entries\RecordsEntries;
use App\Services\Odoo\Documents\Recording\AsksAgain;
use App\Services\Odoo\Documents\Recording\RecordsDues;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\Tills\RecordsTillDays;
use App\Services\Odoo\Engine\Installation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Much of the money is written past the models, so nothing announces it. This looks over the rows that moved lately and notes what was missed. */
class OdooNoteMoneyCommand extends Command
{
    protected $signature = 'odoo:note-money {--hours=26 : how far back}';

    protected $description = 'Notes the payments, refunds and settlements that moved lately, for Odoo';

    private const AT_ONCE = 500;

    /** Where a movement is seen, by the column that moves with it and the one that names the order. */
    private const SEEN_IN = [
        'orders' => ['updated_at', 'id'],
        'order_payment_shares' => ['created_at', 'order_id'],
        'refund_requests' => ['updated_at', 'order_id'],
        'refund_transactions' => ['updated_at', 'order_id'],
        'cancellation_returns' => ['updated_at', 'order_id'],
        'order_edit_histories' => ['updated_at', 'order_id'],
        'myfatoorah_refunds' => ['updated_at', 'order_id'],
    ];

    public function handle(Installation $installation, RecordsMoney $records, RecordsDues $dues, RecordsTillDays $tills, RecordsEntries $entries, AsksAgain $asks): int
    {
        if (!$installation->isOn()) {
            return self::SUCCESS;
        }
        $since = now()->subHours(max(1, (int) $this->option('hours')));
        foreach (self::SEEN_IN as $table => [$moves, $order]) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where($moves, '>=', $since)->select(array_unique(['id', $order]))->lazyById(self::AT_ONCE)
                    ->each(static fn (object $row) => $records->orderMoved(orderId: $row->{$order}));
            }
        }
        if (Schema::hasTable('bnpl_payment_attempts') && Schema::hasTable('order_payment_shares')) {
            DB::table('bnpl_payment_attempts')->where('updated_at', '>=', $since)->select(['id', 'payment_request_id'])->lazyById(self::AT_ONCE)->each(
                static fn (object $attempt) => DB::table('order_payment_shares')->where('payment_id', $attempt->payment_request_id)->pluck('order_id')
                    ->each(static fn (int|string $orderId) => $records->orderMoved(orderId: $orderId)),
            );
        }
        if (Schema::hasTable('myfatoorah_refunds') && Schema::hasTable('myfatoorah_payment_attempts') && Schema::hasTable('order_payment_shares')) {
            DB::table('myfatoorah_refunds')->join('myfatoorah_payment_attempts', 'myfatoorah_payment_attempts.id', '=', 'myfatoorah_refunds.payment_attempt_id')
                ->join('order_payment_shares', 'order_payment_shares.payment_id', '=', 'myfatoorah_payment_attempts.payment_request_id')
                ->whereNull('myfatoorah_refunds.order_id')->where('myfatoorah_refunds.updated_at', '>=', $since)->distinct()->pluck('order_payment_shares.order_id')
                ->each(static fn (int|string $orderId) => $records->orderMoved(orderId: $orderId));
        }
        if (Schema::hasTable('payment_attempt_refunds') && Schema::hasTable('payment_attempts')) {
            DB::table('payment_attempt_refunds')->join('payment_attempts', 'payment_attempts.id', '=', 'payment_attempt_refunds.attempt_id')->where('payment_attempt_refunds.updated_at', '>=', $since)
                ->distinct()->pluck('payment_attempts.payment_request_id')->each(static fn (string $paymentId) => $records->paymentMoved(paymentId: $paymentId));
        }
        $dues->since(moment: $since);
        $tills->since(moment: $since);
        $entries->since(moment: $since);
        $asks->aboutWhatWaits();

        return self::SUCCESS;
    }
}
