<?php

namespace App\Services\DeliverySyria;

use App\Models\Order;
use App\Models\ShippingMethod;
use App\Services\Payments\WhatTheCourierCollects;
use App\Services\Storefront\StorefrontShippingMethods;
use Illuminate\Support\Facades\Log;

/** One order as the courier Delivery Syria is told about it, whether the checkout sends it or a person of the administration does. */
class ParcelOfAnOrder
{
    public function __construct(
        private readonly DeliverySyriaConfigService $config,
        private readonly StorefrontShippingMethods $methods,
    ) {
    }

    /** The shipping method the customer chose, where it is this courier's and the courier serves the market of the order. Null otherwise. */
    public function methodOf(Order $order): ?ShippingMethod
    {
        if (empty($order->shipping_method_id)) {
            return null;
        }

        $method = ShippingMethod::where(['id' => $order->shipping_method_id, 'status' => 1])->first();

        if ($method === null || !MethodOfTheCourier::is(method: $method)) {
            return null;
        }

        // A till or a channel may write an order without an address: the courier has nowhere to go with it.
        if (empty($order->shipping_address_data)) {
            return null;
        }

        $about = ['order_id' => $order->id, 'shipping_method_id' => $order->shipping_method_id];

        // H1-11: only a DISAGREEMENT is refused. An order that records no market, and every order while storefronts are off, goes on.
        if (!$this->methods->mayBeUsedBy(methodId: $order->shipping_method_id, market: $order->storefront_country)) {
            Log::warning('Delivery Syria: the order belongs to a market this shipping method does not', $about + ['market' => $order->storefront_country]);

            return null;
        }

        if (!$this->config->isReadyForOutbound()) {
            Log::warning('Delivery Syria: selected but integration is not ready', $about);

            return null;
        }

        Log::info('Delivery Syria: shipping cost loaded', $about);

        return $method;
    }

    /** The weight the courier is told; the shop charges nothing by it. */
    public function weightOf(Order $order): float
    {
        $weight = (float) $order->details->sum(static function ($detail): float {
            $product = json_decode((string) $detail->product_details, true);

            return (float) ($product['weight'] ?? 0) * (float) ($detail->qty ?? 1);
        });

        return $weight > 0 ? $weight : 1.0;
    }

    public function governorateOf(Order $order): string
    {
        $address = $order->shipping_address_data;

        return trim((string) ($address->state ?? '')) ?: trim((string) ($address->city ?? ''));
    }

    /** @return array<string, mixed> the body of the create-parcel call; what the order does not say is taken from the saved defaults and nothing is made up */
    public function payload(Order $order, string $governorate, float $weight, float $deliveryCost): array
    {
        $address = $order->shipping_address_data;
        $toCollect = (string) WhatTheCourierCollects::amountOf(order: $order);
        $cost = number_format($deliveryCost, 2, '.', '');

        return [
            'hub_id' => $this->config->get('hub_id'),
            'delivery_type_id' => $this->config->get('delivery_type_id', '1'),
            'packaging_id' => $this->config->get('packaging_id', '1'),
            'weight' => (string) $weight,
            'pickup_phone' => $this->config->get('pickup_phone'),
            'pickup_address' => $this->config->get('pickup_address'),
            'pickup_lat' => $this->config->get('pickup_lat'),
            'pickup_long' => $this->config->get('pickup_long'),
            'invoice_no' => (string) $order->id,
            'cash_collection' => $toCollect,
            'cod_amount2' => $toCollect,
            'selling_price' => (string) (float) $order->order_amount,
            'customer_name' => (string) ($address->contact_person_name ?? ''),
            'customer_address' => trim(($address->address ?? '') . ' ' . ($address->city ?? '')),
            'lat' => (string) ($address->latitude ?? ''),
            'long' => (string) ($address->longitude ?? ''),
            'customer_phone' => (string) ($address->phone ?? ''),
            'note' => (string) ($order->order_note ?? ''),
            'Governorate' => $governorate,
            'chargeDetails' => json_encode([
                'deliveryChargeAmount' => $cost,
                'totalDeliveryChargeAmount' => $cost,
                'currentPayable' => $cost,
                'VatAmount' => '0.00',
                'vatTex' => 0,
                'codChargeAmount' => '0.00',
                'packagingAmount' => '0.00',
                'liquidFragileAmount' => '0.00',
            ]),
        ];
    }
}
