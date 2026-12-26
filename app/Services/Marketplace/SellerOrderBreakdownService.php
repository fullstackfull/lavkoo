<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderItemCommissionEdit;
use App\Models\OrderTransaction;
use App\Models\VendorLedgerEntry;
use App\Services\DiscountShares\WhoBoreTheDiscounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What one order is actually worth to the seller who fulfilled it.
 *
 * A seller looking at an order sees the total the customer paid, which is not their number: out of
 * it come commission, tax and — depending on who bears it — shipping. Until now nothing in the app
 * or the panel said what was left, so a seller had to reconcile a payout against a month of orders
 * to find out what any single one earned them.
 *
 * The figures come from whichever record actually exists, and the answer says which:
 *
 *   `commission_ledger` — `order_item_commissions`, written per line when the order was placed. The
 *   most precise source: it names the rule that was applied and what it was applied to.
 *
 *   `order_transaction` — the older per-order row, which carries the same totals without the
 *   per-line rule.
 *
 *   `not_recorded` — neither exists yet. This is a real state, not an error: an order placed before
 *   settlement ran has no earning recorded, and the honest answer is to show what the order itself
 *   states and say the rest is not settled — never to compute a plausible number and present it as
 *   what the seller will receive.
 *
 * Every figure is in the currency the order was sold in and is shown to that currency's decimals (SellerMoney), so the
 * commission a seller reads here is the one the order itself records.
 */
class SellerOrderBreakdownService
{
    public const SOURCE_COMMISSION_LEDGER = 'commission_ledger';
    public const SOURCE_ORDER_TRANSACTION = 'order_transaction';
    public const SOURCE_NOT_RECORDED = 'not_recorded';

    public function __construct(
        private readonly SellerRevenueCurrency $currencies,
        private readonly SellerMoney $money,
        private readonly WhoBoreTheDiscounts $whoBore,
    ) {
    }

    /**
     * The money side of one order, for one seller.
     *
     * @return array<string, mixed>|null null when the order is not this seller's
     */
    public function breakdownFor(int|string $orderId, int|string $sellerId): ?array
    {
        $details = $this->detailsFor($orderId, $sellerId);

        if ($details->isEmpty()) {
            return null;
        }

        $order = Order::find($orderId);
        $currency = $this->currencies->codeOf($order?->{SellerRevenueCurrency::CURRENCY_COLUMN});
        $items = $this->itemTotals($details, $currency);
        $commission = $this->commissionFrom($orderId, $sellerId, $details, $currency);
        $entries = $this->entriesOf($details, $sellerId);

        return [
            'source' => $commission['source'],
            'currency' => $currency !== '' ? $currency : null,
            'items' => $items,
            // What the seller is judged to have sold, before the marketplace takes its share.
            'commissionable_amount' => $commission['commissionable_amount'],
            'commission_amount' => $commission['commission_amount'],
            'commission_rules' => $commission['rules'],
            'reversed_amount' => $commission['reversed_amount'],
            'seller_receives' => $this->withWhatThePlatformPays(commission: $commission, entries: $entries, currency: $currency),
            'discounts' => $this->whoPaidForTheDiscounts($order, $currency),
            // Present so a client can say "not settled yet" rather than showing a blank where a
            // number should be.
            'is_settled' => $commission['source'] !== self::SOURCE_NOT_RECORDED,
            'shipping' => $this->shipping($order, $currency),
            'order_total' => $order ? $this->money->shown(amount: $order->order_amount, currency: $currency) : null,
            'payment_method' => $order?->payment_method,
            'payment_status' => $order?->payment_status,
            'ledger' => $this->ledgerEntries($entries, $currency),
        ];
    }

    /**
     * @return Collection<int, OrderDetail>
     */
    private function detailsFor(int|string $orderId, int|string $sellerId): Collection
    {
        if (!Schema::hasTable('order_details')) {
            return collect();
        }

        // Scoped on the seller, so an order belonging to someone else is not found rather than
        // returned with somebody else's margins in it.
        // Without the digital-file storage rows the model eager-loads by default: this reads
        // quantities and money, and nothing here ever looks at a download link.
        return OrderDetail::ofSeller(sellerId: $sellerId)
            ->withoutEagerLoads()
            ->where('order_id', $orderId)
            ->get();
    }

    /**
     * What the seller sold, from the order lines themselves.
     *
     * A line stores the price of one unit, and the discount and the tax of the whole line: every writer of a line saves them that way, and
     * Revenue::NET_LINE reads them that way. Multiplying those two by the quantity again told the seller of three units that nine units' worth of
     * discount had been given.
     *
     * @param  Collection<int, OrderDetail>  $details
     * @return array<string, mixed>
     */
    private function itemTotals(Collection $details, string $currency): array
    {
        $price = (float) $details->sum(fn (OrderDetail $line) => (float) $line->price * (int) $line->qty);
        $discount = (float) $details->sum(fn (OrderDetail $line) => (float) $line->discount);

        return [
            'count' => $details->count(),
            'quantity' => (int) $details->sum('qty'),
            'price' => $this->money->shown(amount: $price, currency: $currency),
            'discount' => $this->money->shownDiscount(price: $price, discount: $discount, currency: $currency),
            'tax' => $this->money->shown(amount: $details->sum(fn (OrderDetail $line) => (float) $line->tax), currency: $currency),
        ];
    }

    /**
     * The commission, from the best record that exists.
     *
     * @param  Collection<int, OrderDetail>  $details
     * @return array<string, mixed>
     */
    private function commissionFrom(int|string $orderId, int|string $sellerId, Collection $details, string $currency): array
    {
        if (Schema::hasTable('order_item_commissions')) {
            $lines = DB::table('order_item_commissions')
                ->where(['order_id' => $orderId, 'seller_id' => $sellerId])
                ->get();

            if ($lines->isNotEmpty()) {
                return [
                    'source' => self::SOURCE_COMMISSION_LEDGER,
                    'commissionable_amount' => $this->money->shown(amount: $lines->sum('commissionable_amount'), currency: $currency),
                    'commission_amount' => $this->money->shown(amount: $lines->sum('commission_amount'), currency: $currency),
                    'seller_net_amount' => $this->money->shown(amount: $lines->sum('seller_net_amount'), currency: $currency),
                    'reversed_amount' => $this->money->shown(amount: $lines->sum('reversed_amount'), currency: $currency),
                    // Named, so a seller can see which rule took what rather than one lump sum.
                    'rules' => $lines->map(fn ($line) => [
                        'label' => $line->rule_label === null ? null : translateIfKnown($line->rule_label),
                        'scope' => $line->rule_scope_type,
                        'rate_type' => $line->rate_type,
                        'percentage' => $line->percentage === null ? null : (float) $line->percentage,
                        'fixed_amount' => $line->fixed_amount === null ? null : (float) $line->fixed_amount,
                        'commissionable_amount' => $this->money->shown(amount: $line->commissionable_amount, currency: $currency),
                        'commission_amount' => $this->money->shown(amount: $line->commission_amount, currency: $currency),
                    ])->values()->all(),
                ];
            }
        }

        $transaction = Schema::hasTable('order_transactions')
            ? OrderTransaction::where(['order_id' => $orderId, 'seller_id' => $sellerId])->first()
            : null;

        if ($transaction) {
            return [
                'source' => self::SOURCE_ORDER_TRANSACTION,
                'commissionable_amount' => $this->money->shown(amount: $transaction->order_amount, currency: $currency),
                'commission_amount' => $this->money->shown(amount: $transaction->admin_commission, currency: $currency),
                'seller_net_amount' => $this->money->shown(amount: $transaction->seller_amount, currency: $currency),
                'reversed_amount' => 0.0,
                'rules' => [],
            ];
        }

        // Nothing recorded. Said plainly rather than estimated: a number a seller reads as "what I
        // will be paid" must come from the record that will pay them.
        return [
            'source' => self::SOURCE_NOT_RECORDED,
            'commissionable_amount' => null,
            'commission_amount' => null,
            'seller_net_amount' => null,
            'reversed_amount' => null,
            'rules' => [],
        ];
    }

    /**
     * Who pays to move the order, and how much.
     *
     * @return array<string, mixed>
     */
    private function shipping(?Order $order, string $currency): array
    {
        return [
            'cost' => $order ? $this->money->shown(amount: $order->shipping_cost, currency: $currency) : null,
            // The marketplace decides who bears shipping per order; a seller reading a margin needs
            // to know whether this came out of theirs.
            'borne_by' => $order?->shipping_responsibility,
            'is_free' => (bool) ($order?->is_shipping_free),
            'deliveryman_charge' => $order ? $this->money->shown(amount: $order->deliveryman_charge, currency: $currency) : null,
        ];
    }

    /**
     * What the shop is paid for the order: the goods less their commission, and what the platform bore of the discounts it gave on them.
     *
     * @param array<string, mixed> $commission
     * @param Collection<int, VendorLedgerEntry> $entries
     */
    private function withWhatThePlatformPays(array $commission, Collection $entries, string $currency): ?float
    {
        if ($commission['source'] !== self::SOURCE_COMMISSION_LEDGER) {
            return $commission['seller_net_amount'];
        }

        $paidForDiscounts = $entries->where('entry_type', VendorLedgerEntry::TYPE_DISCOUNT_SHARE)
            ->sum(fn (VendorLedgerEntry $entry): float => $entry->credit - $entry->debit);

        return $this->money->shown(amount: $commission['seller_net_amount'] + $paidForDiscounts, currency: $currency);
    }

    /**
     * Each discount of the order that has a record, with the part the platform bore and the part this shop did.
     *
     * @return list<array{source: string, discount: float, paid_by_the_platform: float, paid_by_the_shop: float}>
     */
    private function whoPaidForTheDiscounts(?Order $order, string $currency): array
    {
        return $order === null ? [] : collect($this->whoBore->recordedOf($order))
            ->map(fn (array $borne, string $source): array => [
                'source' => $source,
                'discount' => $this->money->shown(amount: $borne['platform'] + $borne['shop'], currency: $currency),
                'paid_by_the_platform' => $this->money->shown(amount: $borne['platform'], currency: $currency),
                'paid_by_the_shop' => $this->money->shown(amount: $borne['shop'], currency: $currency),
            ])->values()->all();
    }

    /**
     * The ledger lines this order produced, which is where the money actually moves.
     *
     * @param  Collection<int, OrderDetail>  $details
     * @return Collection<int, VendorLedgerEntry>
     */
    private function entriesOf(Collection $details, int|string $sellerId): Collection
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return collect();
        }

        $edits = Schema::hasTable('order_item_commission_edits')
            ? OrderItemCommissionEdit::whereIn('order_id', $details->pluck('order_id')->unique())->pluck('id')
            : collect();

        return VendorLedgerEntry::query()
            ->where('seller_id', $sellerId)
            ->where(fn (Builder $entries) => $entries
                ->where(fn (Builder $sale) => $sale->where('reference_type', 'order_details')->whereIn('reference_id', $details->pluck('id')->all()))
                ->when($edits->isNotEmpty(), fn (Builder $either) => $either->orWhere(
                    fn (Builder $edit) => $edit->where('reference_type', OrderItemCommissionEdit::LEDGER_REFERENCE)->whereIn('reference_id', $edits->all()),
                )))
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, VendorLedgerEntry>  $entries
     * @return array<int, array<string, mixed>>
     */
    private function ledgerEntries(Collection $entries, string $currency): array
    {
        return $entries
            ->map(fn (VendorLedgerEntry $entry) => [
                'entry_type' => $entry->entry_type,
                'credit' => $this->money->shown(amount: $entry->credit, currency: $currency),
                'debit' => $this->money->shown(amount: $entry->debit, currency: $currency),
                'status' => $entry->status,
                // When a pending earning becomes withdrawable. The single most asked question about
                // a seller's balance, and it has never been visible per order.
                'available_at' => $entry->available_at,
                'description' => $entry->description,
                'created_at' => $entry->created_at,
            ])->values()->all();
    }
}
