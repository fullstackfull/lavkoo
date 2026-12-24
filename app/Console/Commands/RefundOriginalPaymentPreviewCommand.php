<?php

namespace App\Console\Commands;

use App\Services\OperationalCosts\Support\Money;
use App\Services\Refund\HeldPayment;
use App\Services\Storefront\RefundFromOriginalPayment;
use App\Services\Storefront\RefundPayout;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RefundOriginalPaymentPreviewCommand extends Command
{
    protected $signature = 'refunds:preview-original-payment {refund : the id of a refund request}';

    protected $description = 'Read-only: what one refund request would give back if it were worked out from the original payment (its amount, its currency and its gateway record) and not by converting the stored amount at today\'s rate, next to what the platform converts it to today. It pays nothing, writes nothing and adopts no refund policy';

    public function handle(RefundFromOriginalPayment $computation, RefundPayout $payout): int
    {
        if (!Schema::hasTable('refund_requests') || !Schema::hasTable('orders')) {
            $this->error('The database has no refund requests or no orders: there is nothing to preview.');

            return self::FAILURE;
        }

        $refund = DB::table('refund_requests')->where('id', (int) $this->argument('refund'))->first();
        $order = $refund === null ? null : DB::table('orders')->where('id', $refund->order_id)->first();

        if ($refund === null || $order === null) {
            $this->error($refund === null ? 'There is no refund request with that id.' : 'The order of that refund request does not exist any more.');

            return self::FAILURE;
        }

        $alreadyRefunded = (string) DB::table('refund_requests')->where('order_id', $refund->order_id)->where('status', 'refunded')->where('id', '!=', $refund->id)->sum('amount');
        $worked = $payout->onTheRecord(order: $order, refund: $refund)
            ?? $computation->of(order: $order, refundAmount: (string) $refund->amount, alreadyRefunded: $alreadyRefunded);
        $today = usdToDefaultCurrency(amount: (float) $refund->amount);

        $this->line(sprintf('Refund request %d: order %d, %s in the amounts the order is stored in; the earlier refunds of the order gave back %s.', $refund->id, $order->id, $refund->amount, $alreadyRefunded));

        if ($worked === null) {
            $this->line(sprintf('No original payment can be worked out for this order: %s. The conversion the platform makes today stays what decides: %s %s.', $computation->refusalFor(order: $order), $this->number($today), getCurrencyCode()));
        } elseif ($worked['currency'] === null) {
            $this->line(sprintf('Worked out from the original payments, this refund gives back %s.', $this->outOfEachPayment($worked['parts'])));
            $this->line(sprintf('Converted today at the platform\'s rate it would give back %s %s.', $this->number($today), getCurrencyCode()));
        } else {
            $this->line(sprintf('Original payment: %s %s (%s%s).', $worked['paid'], $worked['currency'], str_replace('_', ' ', $worked['basis']), $worked['transaction'] === null ? '' : ', transaction ' . $worked['transaction']));
            $this->line(sprintf('Worked out from the original payment, this refund gives back %s %s%s.', $worked['amount'], $worked['currency'], $worked['capped'] ? ' (capped: the refunds of the order would take more than its amount)' : ''));
            $this->line(sprintf('Converted today at the platform\'s rate it would give back %s %s%s.', $this->number($today), getCurrencyCode(), strcasecmp($worked['currency'], getCurrencyCode()) === 0 ? sprintf(': the difference between the two is %s %s', $this->number($today - (float) $worked['amount']), $worked['currency']) : ', which is not the currency of the payment, so the two are not compared'));
        }

        $this->line(sprintf(
            'Nothing was written and nothing was paid. A refund gives back the share of the original payment while %s and '
            . 'gcc.storefronts.payment_accounts.enabled are on, and today\'s conversion while either is off.',
            RefundPayout::SETTING,
        ));

        return self::SUCCESS;
    }

    /**
     * What comes out of each payment, for an order whose payments are not all in one currency: they are never added.
     *
     * @param list<array{payment: HeldPayment, amount: Money}> $parts
     */
    private function outOfEachPayment(array $parts): string
    {
        return implode(' and ', array_map(static fn (array $part): string => sprintf(
            '%s %s out of %s payment %s',
            $part['payment']->inItsDecimals($part['amount']),
            $part['payment']->currency ?? 'in the unit the wallet is kept in',
            $part['payment']->paidBy,
            $part['payment']->paymentId,
        ), array_filter($parts, static fn (array $part): bool => $part['amount']->isPositive()))) ?: 'nothing, because the payments hold nothing any more';
    }

    private function number(float $amount): string
    {
        return number_format($amount, 3, '.', '');
    }
}
