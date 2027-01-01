<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Models\Currency;
use App\Models\ExternalOrderLine;
use App\Models\ExternalOrderMapping;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Orders\Reconciliation\OrderMoney;
use App\Services\Storefront\OrderLegalEntitySnapshot;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads a sale of the shop, always as it stands now. An order that was made to ship an order of a marketplace is that order of the marketplace: one sale, under the name of the
 * marketplace's, whichever of the two is asked about.
 */
class SalesOfTheShop
{
    /** An order in one of these is not a sale any more. One marked returned still is: its goods come back by a return. */
    private const CANCELLED = ['canceled', 'failed'];

    private const LEFT = ['out_for_delivery', 'delivered', 'returned'];

    public function __construct(
        private readonly OrderStorefrontSnapshot $storefronts,
        private readonly OrderLegalEntitySnapshot $companies,
        private readonly TaxesOfAnOrder $taxes,
    ) {
    }

    /** The name a sale goes by, from the number of an order of ours. */
    public function refOfOrder(int|string $orderId): LocalRef
    {
        $mappingId = Schema::hasTable('external_order_mappings') ? DB::table('external_order_mappings')->where('order_id', $orderId)->value('id') : null;

        return $mappingId === null ? Refs::order(id: $orderId) : Refs::channelOrder(id: $mappingId);
    }

    public function read(LocalRef $ref): ?SaleOfTheShop
    {
        return match ($ref->type) {
            'order' => $this->ofTheStore(orderId: (int) $ref->id),
            'channel_order' => $this->ofAMarketplace(mappingId: (int) $ref->id),
            default => null,
        };
    }

    private function ofTheStore(int $orderId): ?SaleOfTheShop
    {
        $order = DB::table('orders')->where('id', $orderId)->first();
        $ref = $this->refOfOrder($orderId);
        if ($order === null || $ref->type !== 'order') {
            return $order === null ? null : $this->read($ref);
        }
        $money = OrderMoney::from((array) $order, $this->currencyOfThePlatform() ?? '');
        if ($money->isFromAMarketplace()) {
            return null;    // made to ship a marketplace's order and not tied to it yet: the sale is the marketplace's
        }

        return new SaleOfTheShop(
            ref: $ref,
            kind: match (true) {
                $money->isATillSale() => SaleOfTheShop::OF_A_TILL,
                ($order->seller_is ?? 'admin') === 'seller' => SaleOfTheShop::OF_A_SELLER,
                default => SaleOfTheShop::OF_THE_SHOP,
            },
            number: (string) $orderId,
            lines: $this->linesOf(order: $order, details: DB::table('order_details')->where('order_id', $orderId)->where('qty', '>', 0)->orderBy('id')->get()),
            total: Money::of((string) ($order->order_amount ?? 0))->plus((string) ($order->edit_due_amount ?? 0))->minus((string) ($order->edit_return_amount ?? 0)),
            currency: $this->storefronts->currencyOfRecord(orderId: $orderId) ?? $this->currencyOfThePlatform(),
            customerId: empty($order->is_guest) && (int) $order->customer_id > 0 ? (int) $order->customer_id : null,
            isPaid: $money->isPaid(),
            isCancelled: in_array($money->text('order_status'), self::CANCELLED, true),
            hasLeft: in_array($money->text('order_status'), self::LEFT, true),
            placedAt: $order->created_at,
            country: $money->market === '' ? null : $money->market,
            legalEntityId: $this->companies->companyOf(orderId: $orderId),
            channel: '',
            orderId: $orderId,
            tracking: $money->text('third_party_delivery_tracking_id') ?: null,
            movedAt: $order->updated_at,
            addressId: empty($order->is_guest) && (int) ($order->shipping_address ?? 0) > 0 ? (int) $order->shipping_address : null,
            sellerId: ($order->seller_is ?? 'admin') === 'seller' ? (int) ($order->seller_id ?? 0) : null,
        );
    }

    private function ofAMarketplace(int $mappingId): ?SaleOfTheShop
    {
        $mapping = ExternalOrderMapping::query()->with(['lines', 'account'])->find($mappingId);
        if ($mapping === null) {
            return null;
        }
        // A tax of a marketplace is an amount and never one of our own classes, so it is not known which it is.
        $lines = $mapping->lines->filter(static fn (ExternalOrderLine $line): bool => $line->activeQuantity() > 0)->sortBy('id')->flatMap(static function (ExternalOrderLine $line): array {
            $share = static fn (?string $amount): Money => Money::of($amount ?? '0')->times($line->activeQuantity())->dividedBy(max(1, $line->quantity));
            $goods = new SaleLine(kind: SaleLine::GOODS, key: (string) $line->id, quantity: $line->activeQuantity(), unitPrice: Money::of((string) ($line->unit_price ?? '0')), taxes: null, productId: $line->product_id, variant: (string) $line->variant_key);
            $discount = $share($line->discount_total);

            return $discount->isZero() ? [$goods] : [$goods, new SaleLine(kind: SaleLine::DISCOUNT, key: SaleLine::DISCOUNT . '-' . $line->id, quantity: 1, unitPrice: $discount->negated(), taxes: null)];
        })->values()->all();
        $shipping = Money::of((string) ($mapping->shipping_total ?? '0'));

        return new SaleOfTheShop(
            ref: Refs::channelOrder(id: $mappingId),
            kind: SaleOfTheShop::OF_A_MARKETPLACE,
            number: $mapping->external_order_id,
            lines: $shipping->isZero() ? $lines : [...$lines, new SaleLine(kind: SaleLine::SHIPPING, key: SaleLine::SHIPPING, quantity: 1, unitPrice: $shipping, taxes: null)],
            total: Money::of((string) ($mapping->order_total ?? '0')),
            currency: $mapping->currency ?? null,
            customerId: null,
            isPaid: true,
            isCancelled: in_array($mapping->orderStatus(), [ChannelOrderStatus::Cancelled, ChannelOrderStatus::Failed], true),
            hasLeft: in_array($mapping->orderStatus(), [ChannelOrderStatus::Shipped, ChannelOrderStatus::Delivered, ChannelOrderStatus::Returned], true),
            placedAt: $mapping->purchased_at?->format('Y-m-d H:i:s'),
            country: $mapping->account?->storefront_country ?: null,
            legalEntityId: $mapping->account?->legal_entity_id === null ? null : (int) $mapping->account->legal_entity_id,
            channel: $mapping->sales_channel,
            orderId: $mapping->order_id,
            tracking: $mapping->tracking_number ?: null,
            // Not our own hour: it moves at every reading of the marketplace.
            movedAt: $mapping->external_updated_at?->format('Y-m-d H:i:s'),
        );
    }

    /**
     * The lines at their price, and what was taken off as lines of their own, each discount beside the goods of the same tax: a discount of the whole order takes the tax off with it, in the
     * shares of what was sold.
     *
     * @param Collection<int, object> $details
     * @return list<SaleLine>
     */
    private function linesOf(object $order, Collection $details): array
    {
        $taxes = $this->taxes->of(order: $order, details: $details);
        $lines = $net = $off = [];
        foreach ($details as $detail) {
            $taxesOfIt = $taxes->ofLine((int) $detail->id);
            $group = json_encode($taxesOfIt);
            $price = Money::of((string) $detail->price);
            $discount = Money::of((string) ($detail->discount ?? 0));
            $lines[] = new SaleLine(kind: SaleLine::GOODS, key: (string) $detail->id, quantity: (int) $detail->qty, unitPrice: $price, taxes: $taxesOfIt, productId: (int) $detail->product_id, variant: (string) $detail->variant, name: self::nameOf($detail));
            $net[$group] = ($net[$group] ?? Money::zero())->plus($price->times((int) $detail->qty)->minus($discount));
            $off[$group] = ($off[$group] ?? Money::zero())->plus($discount);
        }

        $goods = Money::sum($net);
        $coupon = Money::of((string) ($order->discount_amount ?? 0));
        $extra = Money::of((string) ($order->extra_discount ?? 0));
        $isOffTheGoods = ($order->order_type ?? '') === 'POS';
        if ($isOffTheGoods) {
            $coupon = $coupon->plus(($order->extra_discount_type ?? '') === 'percent' ? $goods->minus($coupon)->percent($extra) : $extra);
        }
        foreach ($coupon->allocate($net) as $group => $share) {
            $off[$group] = $off[$group]->plus($share);
        }
        foreach ($off as $group => $amount) {
            if (!$amount->isZero()) {
                $lines[] = new SaleLine(kind: SaleLine::DISCOUNT, key: SaleLine::DISCOUNT . '-' . (array_search($group, array_keys($off), true) + 1), quantity: 1, unitPrice: $amount->negated(), taxes: json_decode($group, true));
            }
        }

        $shipping = Money::of((string) ($order->shipping_cost ?? 0))->minus($isOffTheGoods ? 0 : $extra);
        if (!$shipping->isZero()) {
            $lines[] = new SaleLine(kind: SaleLine::SHIPPING, key: SaleLine::SHIPPING, quantity: 1, unitPrice: $shipping, taxes: $taxes->ofShipping());
        }
        // Taken off after the tax was worked out, so there is none on it.
        $invited = Money::of((string) ($order->refer_and_earn_discount ?? 0));
        if (!$invited->isZero()) {
            $lines[] = new SaleLine(kind: SaleLine::DISCOUNT, key: SaleLine::DISCOUNT . '-invited', quantity: 1, unitPrice: $invited->negated(), taxes: []);
        }

        return $lines;
    }

    private static function nameOf(object $detail): ?string
    {
        $name = json_decode((string) ($detail->product_details ?? ''), associative: true)['name'] ?? null;

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    private function currencyOfThePlatform(): ?string
    {
        return Currency::find(getWebConfig(name: 'system_default_currency'))?->code;
    }
}
