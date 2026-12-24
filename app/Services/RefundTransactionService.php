<?php

namespace App\Services;

use App\Models\Order;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Reports\RowsByCurrency;
use App\Services\Settlement\AWalletSaleAtAShopsTill;
use App\Services\Storefront\RefundOrderMoney;
use App\Services\Storefront\RefundPayout;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class RefundTransactionService
{
    /**
     * `amount` is the refund in the amounts the order is stored in, as it has always been: the seller's earnings, the reports and the exports read it and
     * it is not touched. Beside it the row records what the order was sold in and by whom, the merchant account the original payment was taken through,
     * and — while the refund payout switch is on — the share of that payment this refund gives back, in the currency it was taken in.
     */
    public function getData(object $request, object $refund, object $order): array
    {
        $payout = app(RefundPayout::class)->forRefund(order: $order, refund: $refund);
        $isBorneByThePlatform = $order instanceof Order && app(AWalletSaleAtAShopsTill::class)->isBorneByThePlatform(order: $order);

        return [
            'order_id' => $refund['order_id'],
            'payment_for' => 'Refund Request',
            'payer_id' => $isBorneByThePlatform ? PlatformWalletChain::PLATFORM_ADMIN_ID : $order['seller_id'],
            'payment_receiver_id' => $refund['customer_id'],
            'paid_by' => $isBorneByThePlatform ? 'admin' : $order['seller_is'],
            'paid_to' => 'customer',
            'payment_method' => $request['payment_method'],
            'payment_status' => $request['payment_method'] != null ? 'paid' : 'unpaid',
            'amount' => $refund['amount'],
            'transaction_type' => 'Refund',
            'order_details_id' => $refund['order_details_id'],
            'refund_id' => $refund['id'],
        ] + app(RefundOrderMoney::class)->of(order: $order, table: 'refund_transactions')
            + ($payout === null ? [] : app(RefundPayout::class)->recordOn(table: 'refund_transactions', payout: $payout));
    }

    /**
     * The figures the refund summary prints, named as its own document reads them.
     *
     * It used to answer `total_amount` and no period at all, while the document read `duration`, `total_expense`, `free_delivery` and
     * `coupon_discount` -- it is an unadapted copy of the EXPENSE summary, and those three money rows are an expense report's and have no
     * refund counterpart. The keys are the document's now, and `EveryDocumentIsPrintedFromItsOwnFiguresTest` holds every document of the
     * panel to that: a figure a template prints must be a figure something hands it.
     */
    public function getPDFData(
        string $companyPhone,
        string $companyEmail,
        string $companyName,
        string $companyWebLogo,
        string $duration,
        object $refundTransactions,
    ): array {
        return [
            'total_refund_blocks' => $this->refundedInBlocks(refundTransactions: $refundTransactions),
            'duration' => $duration,
            'company_phone' => $companyPhone,
            'company_email' => $companyEmail,
            'company_name' => $companyName,
            'company_web_logo' => $companyWebLogo,
        ];
    }

    /**
     * The days the refunds of the paper stand between. Neither the screen nor the paper takes a period to filter by, so the paper names the one
     * its own rows cover rather than one nothing was asked for.
     *
     * @param Collection<int, object> $refundTransactions
     */
    public function periodOf(Collection $refundTransactions): string
    {
        $days = $refundTransactions->pluck('created_at')->filter()->map(static fn (mixed $moment): string => Carbon::parse($moment)->format('Y-m-d'));

        return $days->isEmpty() ? '-' : $days->min() . ' - ' . $days->max();
    }

    /**
     * What was refunded, as one figure, or as one per currency once owner-register decision §3.7 is on.
     *
     * A refund records the currency its order was sold in, and the paper added riyals to dinars and printed the sum in the panel's own. Each block names the
     * currency of its refunds the way an order does, for `orderMoney()` and `orderCurrencyCode()` to read. The one block of the default reading names none and holds
     * the sum the paper has always printed.
     *
     * @param iterable<object|array<string, mixed>> $refundTransactions
     *
     * @return list<array{currency_code: ?string, currency_rate: float|int|string|null, total_refund: float|int}>
     */
    private function refundedInBlocks(iterable $refundTransactions): array
    {
        $groups = app(HowATotalOverManyCurrenciesIsPrinted::class)->aBlockPerCurrency()
            ? RowsByCurrency::groupsOf(rows: $refundTransactions)
            : [['currency_code' => null, 'currency_rate' => null, 'rows' => [...$refundTransactions]]];

        return array_map(static fn (array $group): array => [
            'currency_code' => $group['currency_code'],
            'currency_rate' => $group['currency_rate'],
            'total_refund' => collect($group['rows'])->sum('amount'),
        ], $groups);
    }
}
