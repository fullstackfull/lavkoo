<?php

namespace App\Console\Commands;

use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplReconciliation;
use Illuminate\Console\Command;

/**
 * Asks buy-now-pay-later providers about what they were asked and never answered, finishes interrupted order releases, and gives up the
 * promises of cancelled orders (D2-09).
 *
 * It asks, records the answer and builds the order a confirmed promise is owed. It starts no payment, captures nothing and refunds nothing:
 * what it settles is a request somebody already made, under the key that request was made with. The one thing it asks for by itself is the end
 * of what is left of a promise whose every order was cancelled.
 *
 * It does nothing at all while `gcc.payments.bnpl.mode` is off, which is how it ships, and it is on the schedule only while the mode is on.
 */
class ReconcileBnplPayments extends Command
{
    protected $signature = 'payments:reconcile-bnpl {--limit= : Consider at most this many of each kind}';

    protected $description = 'Ask buy-now-pay-later providers what became of unanswered requests, build owed orders, release cancelled ones';

    public function handle(BnplMode $mode, BnplReconciliation $reconciliation): int
    {
        if (!$mode->isOn()) {
            $this->warn('Buy-now-pay-later is switched off (gcc.payments.bnpl.mode). Nothing was asked and nothing was written.');

            return self::SUCCESS;
        }

        $limit = $this->option('limit') === null ? null : max(1, (int) $this->option('limit'));
        $found = $reconciliation->sweep(limit: $limit);

        $this->table(array_keys($found), [array_values($found)]);

        if ($found['no_order'] > 0) {
            $this->error(sprintf('%d paid payment(s) still have no order. Read hook_error on bnpl_payment_attempts.', $found['no_order']));
        }

        if ($found['waiting_for_a_person'] > 0) {
            $this->error(sprintf('%d payment(s) wait for a person: %s', $found['waiting_for_a_person'], route('admin.orders.pay-later-promises.index')));
        }

        if ($found['orders_without_payment'] > 0) {
            $this->error(sprintf('%d order(s) stand although the promise that paid for them is over.', $found['orders_without_payment']));
        }

        return self::SUCCESS;
    }
}
