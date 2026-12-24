<?php

namespace App\Services\Settlement;

use App\Services\Marketplace\VendorLedger;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the platform owes each shop for the sales of its own till that customers paid from their wallets and nobody recorded as owed
 * ({@see AWalletSaleAtAShopsTill}): in each currency on its own, and read only. Whether and how a shop is paid for them is a person's decision.
 *
 * What is owed for one sale is what the customer paid, less the commission recorded on the order and less what was refunded. It is owed once the goods were
 * handed over. A sale that was cancelled is owed nothing: the money went back. And a refund that was taken out of the shop's earnings is owed whatever became
 * of the sale, because it was taken for money the shop had never been given.
 */
final class WalletSalesOwedToShops
{
    public function __construct(
        private readonly VendorLedger $ledger,
        private readonly StorefrontCurrency $currencies,
    ) {
    }

    /**
     * @return Collection<int, array{seller_id: int, currency: string, sales: int, not_delivered: int, paid: string, commission: string, refunded: string,
     *     taken_for_refunds: string, owed: string}>
     */
    public function rows(int|string|null $sellerId = null): Collection
    {
        $base = $this->ledger->baseCurrency();
        $sales = $this->salesNobodyRecorded($sellerId)->orderBy('id')->get(['id', 'seller_id', 'currency_code', 'order_status', 'order_amount', 'admin_commission']);
        $refunds = $sales->pluck('id')->chunk(500)
            ->flatMap(static fn (Collection $ids): Collection => DB::table('refund_transactions')->whereIn('order_id', $ids)->get(['order_id', 'amount', 'paid_by']))
            ->groupBy('order_id');

        return $sales
            ->groupBy(static fn (object $sale): string => $sale->seller_id . '|' . ($sale->currency_code ?: $base))
            ->map(fn (Collection $ofOneShop, string $key): array => $this->row(sales: $ofOneShop, refunds: $refunds, currency: explode('|', $key)[1]))
            ->sortBy(['seller_id', 'currency'])
            ->values();
    }

    private function salesNobodyRecorded(int|string|null $sellerId): Builder
    {
        return DB::table('orders')
            ->where(['order_type' => 'POS', 'seller_is' => 'seller', 'payment_method' => 'wallet'])
            ->where('is_guest', 0)
            ->where('customer_id', '!=', 0)
            ->when($sellerId !== null, static fn (Builder $query): Builder => $query->where('seller_id', $sellerId))
            ->whereNotExists(static fn (Builder $row): Builder => $row->from('order_transactions')->whereColumn('order_transactions.order_id', 'orders.id'));
    }

    /**
     * @param Collection<int, object> $sales
     * @param Collection<int|string, Collection<int, object>> $refunds
     * @return array<string, int|string>
     */
    private function row(Collection $sales, Collection $refunds, string $currency): array
    {
        $delivered = $sales->where('order_status', 'delivered');
        $refundsOf = static fn (Collection $orders): Collection => $orders->flatMap(static fn (object $sale) => $refunds->get($sale->id, collect()));

        $paid = $this->sum($delivered->pluck('order_amount'));
        $commission = $this->sum($delivered->pluck('admin_commission'));
        $refunded = $this->sum($refundsOf($delivered)->pluck('amount'));
        $taken = $this->sum($refundsOf($sales)->where('paid_by', 'seller')->pluck('amount'));

        $shown = fn (Money $amount): string => $amount->toScale($this->currencies->decimalsKeptIn($currency));

        return [
            'seller_id' => (int) $sales->first()->seller_id,
            'currency' => $currency,
            'sales' => $sales->count(),
            'not_delivered' => $sales->whereNotIn('order_status', ['delivered', 'canceled'])->count(),
            'paid' => $shown($paid),
            'commission' => $shown($commission),
            'refunded' => $shown($refunded),
            'taken_for_refunds' => $shown($taken),
            'owed' => $shown($paid->minus($commission)->minus($refunded)->plus($taken)),
        ];
    }

    /** @param Collection<int, mixed> $amounts */
    private function sum(Collection $amounts): Money
    {
        return Money::sum($amounts->map(static fn (mixed $amount): Money => Money::of($amount ?? 0)));
    }
}
