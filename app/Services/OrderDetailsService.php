<?php

namespace App\Services;

use Modules\TaxModule\app\Traits\VatTaxManagement;

class OrderDetailsService
{
    use VatTaxManagement;

    /**
     * One line of a till sale, as the row the receipt and every later reading of it are made from.
     *
     * `$discount` is the line's WHOLE discount -- the per-unit figure times the quantity -- and it is handed in rather than worked out
     * here from `$item['discount']`, which is the discount the CART froze when the cashier added the line. The sale's total is derived
     * from the product row at the moment of the sale, so a discount corrected while the line sat on the counter left the line claiming
     * one figure and the order charging another: measured at 20.00 on a line of a sale whose own total had 50.00 of discount in it.
     * `TheReceiptAddsUpToWhatIsChargedTest` is that measurement.
     */
    public function getPOSOrderDetailsData(int|string $orderId, array $item, object|array $product, float $price, float $tax, float $discount, string $fulfillment = 'instant', string $paymentType = 'cash'): array
    {
        $taxConfig = self::getTaxSystemType();
        $isDelivery = $fulfillment === 'delivery';

        $relationshipKeys = ['order_details', 'order_delivered', 'seo_info', 'reviews'];
        if (is_array($product)) {
            foreach ($relationshipKeys as $key) {
                unset($product[$key]);
            }
        } elseif ($product instanceof \Illuminate\Database\Eloquent\Model) {
            $product = $product->makeHidden($relationshipKeys);
        }

        return [
            'order_id' => $orderId,
            'product_id' => $item['id'],
            'product_details' => $product,
            'qty' => $item['quantity'],
            'price' => $price,
            'seller_id' => $product['user_id'],
            'tax' => $tax,
            'tax_model' => $taxConfig['is_included'] ? 'include' : 'exclude',
            'discount' => $discount,
            'discount_type' => 'discount_on_product',
            'delivery_status' => $isDelivery ? 'pending' : 'delivered',
            'payment_status' => ($isDelivery && $paymentType === 'cash') ? 'unpaid' : 'paid',
            'variant' => $item['variant'],
            'variation' => json_encode($item['variations']),
            'created_at' => now(),
            'updated_at' => now()
        ];
    }
}
