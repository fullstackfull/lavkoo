<?php

namespace App\Services\Odoo\Documents\Invoicing;

use App\Services\Markets\WorldCurrency;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads what a customer paid for each line of an order, in the money and at the rate frozen in the order.
 *
 * The total of the order is the truth. The lines are cut from it, so that they add up to it to the last unit; an order whose own parts do not
 * come to its total by more than a rounding is not told at all.
 */
final class PaidOrderReader
{
    private const SENT_BY_THE_SELLER = 'sellerwise_shipping';

    private const A_MARKETPLACE = 'marketplace_prepaid';

    public function read(int $orderId): ?PaidOrder
    {
        $order = DB::table('orders')->where('id', $orderId)->first();
        if ($order === null) {
            return null;
        }

        $currency = strtoupper(trim((string) ($order->currency_code ?? '')));
        $decimals = WorldCurrency::decimalsOf(code: $currency);
        $rate = Money::of($order->currency_rate ?? 0);
        if ($currency === '' || $decimals === null || !$rate->isPositive()) {
            throw new DocumentWaits(reason: DocumentWaits::CURRENCY_NOT_FROZEN);
        }

        $details = DB::table('order_details')->where('order_id', $orderId)->orderBy('id')->get();
        $isIncluded = ($order->tax_model ?? 'exclude') === 'include' || $details->contains(static fn (object $detail): bool => $detail->tax_model === 'include');
        $parts = $this->parts(order: $order, details: $details, isIncluded: $isIncluded);
        $stored = Money::of($order->order_amount ?? 0)->plus($order->edit_due_amount ?? 0)->minus($order->edit_return_amount ?? 0);

        // What may differ is the rounding of each line to a unit of the currency. Anything more is a figure nobody wrote down.
        $rounding = Money::of(1)->dividedBy(10 ** $decimals)->times($parts->count());
        if ($parts->isEmpty() || Money::sum($parts->pluck('paid'))->minus($stored)->times($rate)->abs()->compareTo($rounding) > 0) {
            throw new DocumentWaits(reason: DocumentWaits::DOES_NOT_ADD_UP);
        }

        $total = $stored->times($rate)->round($decimals);
        $paid = $this->toTheLastUnit(total: $total, exact: $parts->map(static fn (array $part): Money => $part['paid']->times($rate))->all(), decimals: $decimals);

        $isOfASeller = ($order->seller_is ?? 'admin') === 'seller';
        $sellerId = $isOfASeller ? (int) $order->seller_id : null;

        return new PaidOrder(
            id: $orderId,
            customerId: $order->is_guest || !$order->customer_id ? null : (int) $order->customer_id,
            legalEntityId: $order->legal_entity_id === null ? null : (int) $order->legal_entity_id,
            country: strtoupper((string) ($order->storefront_country ?? '')),
            currency: $currency,
            decimals: $decimals,
            total: $total,
            hasTheTaxInItsPrices: $isIncluded,
            isOfASeller: $isOfASeller,
            sellerId: $sellerId,
            isATillSale: ($order->order_type ?? '') === 'POS',
            isFromAMarketplace: ($order->payment_method ?? '') === (string) config('sales_channels.dispatch.payment_method', self::A_MARKETPLACE),
            isASale: InvoiceNumberAllocator::isDue($order),
            placedAt: (string) $order->created_at,
            rate: (string) $rate,
            paidWith: (string) ($order->payment_method ?? ''),
            isPaid: ($order->payment_status ?? '') === 'paid',
            lines: $parts->map(static fn (array $part, int $place): PaidLine => new PaidLine(
                kind: $part['kind'],
                line: $part['line'],
                productId: $part['product'],
                variant: $part['variant'],
                name: $part['name'],
                quantity: $part['quantity'],
                paid: $paid[$place],
                discount: $part['discount']->times($rate)->round($decimals),
                chargedTax: $part['tax']?->times($rate)->round($decimals),
            ))->values()->all(),
            isSentByTheSeller: $isOfASeller && ($order->shipping_responsibility ?? '') === self::SENT_BY_THE_SELLER,
        );
    }

    /**
     * The lines in the stored unit: what each one was paid with its tax, its own discount and its share of the discounts of the whole order.
     *
     * @param Collection<int, object> $details
     * @return Collection<int, array{kind: string, line: string, product: ?int, variant: string, name: string, quantity: int, paid: Money, discount: Money, tax: ?Money}>
     */
    private function parts(object $order, Collection $details, bool $isIncluded): Collection
    {
        $goods = $details->map(static fn (object $detail): Money => Money::of($detail->price ?? 0)->times((int) $detail->qty)->minus($detail->discount ?? 0));
        $ofTheOrder = Money::of($order->discount_amount ?? 0)->plus($order->extra_discount ?? 0)->plus($order->refer_and_earn_discount ?? 0);
        $shipping = Money::of($order->shipping_cost ?? 0);
        $onGoods = $ofTheOrder->min(Money::sum($goods))->max(Money::zero());
        $shares = $goods->isEmpty() ? [] : $onGoods->allocate($goods->all());
        $onShipping = $ofTheOrder->minus($onGoods);

        $parts = $details->map(static function (object $detail, int $place) use ($goods, $shares, $isIncluded): array {
            $onTop = $isIncluded ? Money::zero() : Money::of($detail->tax ?? 0);

            return [
                'kind' => PaidLine::GOODS,
                'line' => (string) $detail->id,
                'product' => $detail->product_id === null ? null : (int) $detail->product_id,
                'variant' => (string) ($detail->variant ?? ''),
                'name' => (string) (json_decode((string) $detail->product_details, associative: true)['name'] ?? ''),
                'quantity' => (int) $detail->qty,
                'paid' => $goods[$place]->minus($shares[$place])->plus($onTop),
                'discount' => Money::of($detail->discount ?? 0)->plus($shares[$place]),
                'tax' => $isIncluded ? Money::ofNullable($detail->included_tax ?? null) : $onTop,
            ];
        });

        $taxOnShipping = $isIncluded ? Money::zero() : Money::of($order->total_tax_amount ?? 0)->minus(Money::sum($details->pluck('tax')));
        $paidForShipping = $shipping->minus($onShipping)->plus($taxOnShipping);
        if (!$paidForShipping->round()->isZero()) {
            $parts->push([
                'kind' => PaidLine::SHIPPING, 'line' => PaidLine::SHIPPING, 'product' => null, 'variant' => '', 'name' => '', 'quantity' => 1,
                'paid' => $paidForShipping, 'discount' => $onShipping, 'tax' => $isIncluded ? null : $taxOnShipping,
            ]);
        }

        return $parts->values();
    }

    /**
     * @param array<int, Money> $exact
     * @return array<int, Money>
     */
    private function toTheLastUnit(Money $total, array $exact, int $decimals): array
    {
        if (array_filter($exact, static fn (Money $part): bool => $part->isNegative()) !== []) {
            throw new DocumentWaits(reason: DocumentWaits::DOES_NOT_ADD_UP);
        }

        return $total->acrossParts(exactParts: $exact, scale: $decimals);
    }
}
