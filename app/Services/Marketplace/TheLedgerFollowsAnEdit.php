<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderItemCommission;
use App\Models\OrderItemCommissionEdit;
use App\Models\Product;
use App\Models\VendorLedgerEntry;
use App\Services\DiscountShares\OrderDiscountShares;
use App\Utils\OrderManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Writes on a seller's ledger what an edit changed of a sale that is already there.
 *
 * An order is recorded on the ledger when it is placed. An edit then changes the order, its payment and what the shop's wallet is paid, so without this the
 * ledger, the statement, the reconciliation and the commission of the breakdown go on stating the sale as it was placed.
 *
 *   gcc.ledgers.follows_an_edit = false   the default: an edit writes nothing here
 *   gcc.ledgers.follows_an_edit = true    an edit that is saved writes the difference, as entries of its own
 *
 * No entry is rewritten. The earning and the commission of the sale stay as they were placed, and the difference is an `order_earning` and a
 * `commission_charge` of the edit, each a credit or a debit by the way it went. The commission recorded for the line moves to what the line is worth now, with
 * what it was before kept in `order_item_commission_edits`.
 *
 * The difference is between what the line is worth now and what is RECORDED of it, and not between the two versions of the order: an order that was edited
 * once before this was on is therefore right after its next edit, and an edit that changes nothing writes nothing.
 *
 * It runs in the edit's own transaction, after the order's row is locked, and it does not swallow a failure: an edit whose books cannot be written is not
 * saved. What it reads it reads under a lock, so a second edit that waited sees what the first one wrote.
 */
final class TheLedgerFollowsAnEdit
{
    public const SETTING = 'gcc.ledgers.follows_an_edit';

    public function __construct(
        private readonly CommissionEngine $engine,
        private readonly VendorLedger $ledger,
        private readonly OrderDiscountShares $discountShares,
        private readonly SellerMoney $money,
    ) {
    }

    /** @param int|string $editId the `order_edit_histories` row of the edit, which is what makes it one edit however often it is asked for */
    public function record(int|string $orderId, int|string $editId): void
    {
        if (config(self::SETTING) !== true || !$this->tablesExist()) {
            return;
        }

        $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();
        if ($order?->seller_is !== 'seller') {
            return;
        }

        $recorded = OrderItemCommission::query()->where(['order_id' => $order->id, 'seller_is' => 'seller'])->lockForUpdate()->get();
        $sales = $recorded->mapWithKeys(fn (OrderItemCommission $line): array => [$line->order_details_id => $this->saleOnTheLedger(line: $line)])->filter();
        if ($sales->isEmpty()) {
            return;
        }

        $lines = OrderDetail::query()->where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
        foreach ($recorded->whereIn('order_details_id', $sales->keys()) as $line) {
            $this->recordTheDifference(
                line: $line,
                sale: $sales[$line->order_details_id],
                now: $lines->firstWhere('id', $line->order_details_id),
                editId: $editId,
            );
        }

        $this->recordTheLinesAnEditAdded(order: $order, lines: $lines, recorded: $recorded);
    }

    private function tablesExist(): bool
    {
        return Schema::hasTable('order_item_commissions') && Schema::hasTable('vendor_ledger_entries') && Schema::hasTable('order_item_commission_edits');
    }

    private function saleOnTheLedger(OrderItemCommission $line): ?VendorLedgerEntry
    {
        return $this->ledger->eventAlreadyRecorded(
            sellerId: $line->seller_id,
            entryType: VendorLedgerEntry::TYPE_ORDER_EARNING,
            referenceType: 'order_details',
            referenceId: $line->order_details_id,
        );
    }

    private function recordTheDifference(OrderItemCommission $line, VendorLedgerEntry $sale, ?OrderDetail $now, int|string $editId): void
    {
        $inTheBooks = $now === null ? ['sold' => 0.0, 'owed' => 0.0] : $this->inTheBooks(line: $now);
        $worth = $this->engine->calculate(
            line: [
                'product_id' => $line->product_id,
                'category_id' => $now === null ? null : $this->categoryOf(line: $now),
                'seller_id' => $line->seller_id,
                'seller_is' => $line->seller_is,
                'currency' => $sale->currency,
            ],
            commissionableAmount: $inTheBooks['sold'],
        );
        // A line the edit dropped earns nothing, and a rule with a fixed amount would charge it all the same.
        $commission = $now === null ? 0.0 : (float) $worth['commission_amount'];

        $earned = round((float) $worth['commissionable_amount'] - $line->commissionable_amount, 4);
        $charged = round($commission - $line->commission_amount, 4);
        $due = $this->money->kept(amount: $inTheBooks['sold'] + $inTheBooks['owed'], currency: $sale->currency);
        $owed = round($due - (float) $worth['commissionable_amount'] - $this->owedForDiscounts(line: $line), 4);
        $asked = ['order_edit_history_id' => $editId, 'order_details_id' => $line->order_details_id];
        if (($earned === 0.0 && $charged === 0.0 && $owed == 0) || OrderItemCommissionEdit::query()->where($asked)->exists()) {
            return;
        }

        $edit = OrderItemCommissionEdit::query()->create($asked + [
            'order_id' => $line->order_id,
            'seller_id' => $line->seller_id,
            'seller_is' => $line->seller_is,
            'commissionable_before' => $line->commissionable_amount,
            'commissionable_after' => $worth['commissionable_amount'],
            'commission_before' => $line->commission_amount,
            'commission_after' => $commission,
            'currency' => $line->currency,
        ]);

        $this->write(type: VendorLedgerEntry::TYPE_ORDER_EARNING, toTheSeller: $earned, edit: $edit, sale: $sale);
        $this->write(type: VendorLedgerEntry::TYPE_COMMISSION_CHARGE, toTheSeller: -$charged, edit: $edit, sale: $sale);
        $this->write(type: VendorLedgerEntry::TYPE_DISCOUNT_SHARE, toTheSeller: $owed, edit: $edit, sale: $sale);

        $line->update([
            'commission_rule_id' => $worth['rule_id'],
            'rule_scope_type' => $worth['rule_scope_type'],
            'rule_label' => $worth['rule_label'],
            'rate_type' => $worth['rate_type'],
            'percentage' => $worth['percentage'],
            'fixed_amount' => $worth['fixed_amount'],
            'commissionable_amount' => $worth['commissionable_amount'],
            'commission_amount' => $commission,
            'seller_net_amount' => round((float) $worth['commissionable_amount'] - $commission, 4),
        ]);
    }

    /**
     * One entry of an edit: a credit when it leaves the seller more, a debit when it leaves them less, nothing when that side did not move.
     *
     * It is in the currency and the company of the sale it corrects, or the two would run in different chains, and it waits as long as that sale does: an
     * entry with no date of its own would never leave `pending` and the seller would be settled without it.
     */
    private function write(string $type, float $toTheSeller, OrderItemCommissionEdit $edit, VendorLedgerEntry $sale): void
    {
        if ($toTheSeller == 0) {
            return;
        }

        $this->ledger->record(
            sellerId: $edit->seller_id,
            entryType: $type,
            credit: max(0, $toTheSeller),
            debit: max(0, -$toTheSeller),
            status: $sale->status === VendorLedgerEntry::STATUS_PENDING ? VendorLedgerEntry::STATUS_PENDING : VendorLedgerEntry::STATUS_AVAILABLE,
            referenceType: OrderItemCommissionEdit::LEDGER_REFERENCE,
            referenceId: $edit->id,
            description: 'Edit of order #' . $edit->order_id,
            currency: $sale->currency,
            availableAt: $sale->available_at,
            legalEntityId: $this->ledger->companyOfEntry($sale->id),
        );
    }

    /**
     * A line of this order that nothing is recorded of was added by an edit: by this one, or by one saved before this was on. It is recorded as every line is
     * when it is placed. That writer keeps a failure to itself, because an order must not be lost over its books; here the books are the point, so a line
     * that did not reach them stops the edit.
     *
     * @param Collection<int, OrderDetail> $lines
     * @param Collection<int, OrderItemCommission> $recorded
     */
    private function recordTheLinesAnEditAdded(Order $order, Collection $lines, Collection $recorded): void
    {
        foreach ($lines->whereNotIn('id', $recorded->pluck('order_details_id')) as $line) {
            $inTheBooks = $this->inTheBooks(line: $line);
            OrderManager::recordOrderItemCommission(
                orderId: $order->id,
                orderDetailsId: $line->id,
                cartItem: ['product_id' => $line->product_id, 'seller_id' => $order->seller_id, 'seller_is' => $order->seller_is],
                product: ['id' => $line->product_id, 'category_id' => $this->categoryOf(line: $line)],
                netLineAmount: $inTheBooks['sold'],
                owedForDiscounts: $inTheBooks['owed'],
            );

            $written = OrderItemCommission::query()->where('order_details_id', $line->id)->first();
            if ($written === null || $this->saleOnTheLedger(line: $written) === null) {
                throw new RuntimeException("The line {$line->id} added to the order {$order->id} could not be recorded on the seller's ledger.");
            }
        }
    }

    /** @return array{sold: float, owed: float} */
    private function inTheBooks(OrderDetail $line): array
    {
        return $this->discountShares->lineInTheBooks(
            orderDetailsId: $line->id,
            lineAmount: (float) $line->price * (int) $line->qty - (float) $line->discount,
        );
    }

    /** What the ledger holds so far of the discounts the platform bears on this line. */
    private function owedForDiscounts(OrderItemCommission $line): float
    {
        $entries = $this->discountShares->onTheLedgerOf(sellerId: $line->seller_id, orderDetailsId: $line->order_details_id);

        return round($entries->sum('credit') - $entries->sum('debit'), 4);
    }

    /** The category the line was sold under, from its own copy of the product; the product itself only where that copy does not say. */
    private function categoryOf(OrderDetail $line): int|string|null
    {
        $copy = is_string($line->product_details) ? json_decode($line->product_details, true) : (array) $line->product_details;

        return $copy['category_id'] ?? Product::withoutGlobalScopes()->whereKey($line->product_id)->value('category_id');
    }
}
