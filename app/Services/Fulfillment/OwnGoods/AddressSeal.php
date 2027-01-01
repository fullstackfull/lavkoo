<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Models\Order;

/** Says whether an order still goes where it went when something was decided for it, without keeping the address a second time. */
final class AddressSeal
{
    public static function of(Order $order): string
    {
        $address = $order->shipping_address_data;
        $address = is_string($address) ? (json_decode($address, true) ?? $address) : $address;
        $address = is_object($address) ? json_decode((string) json_encode($address), true) : $address;
        if (is_array($address)) {
            unset($address['updated_at'], $address['created_at']);
            ksort($address);
        }

        return hash_hmac('sha256', (string) json_encode($address, JSON_UNESCAPED_UNICODE), (string) config('app.key'));
    }
}
