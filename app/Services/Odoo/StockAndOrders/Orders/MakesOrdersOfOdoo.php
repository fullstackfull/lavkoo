<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Writes an order that began in Odoo. Past the checkout on purpose: no units are taken, no customer is written to, no points or commission are earned and no payment is asked for. Its units
 * are marked as sold. Odoo counted the sale already, so from the next figure on that shows it they are not taken off a second time.
 */
class MakesOrdersOfOdoo
{
    public const PAID_WITH = 'odoo';

    public function __construct(private readonly OrderStorefrontSnapshot $storefrontSnapshot)
    {
    }

    /** @return array{order: int, lines: array<int, int>} the order, and the line in Odoo by the line here */
    public function make(OrderThatBeganInOdoo $sale): array
    {
        return OrderManager::writeOrderRetryingOnDuplicateId(function () use ($sale): array {
            $orderId = (int) OrderManager::generateNewOrderID();
            $address = OrderManager::getOrderAddressSnapshot(addressId: $sale->addressId);
            $amounts = ['order_amount' => $sale->total, 'init_order_amount' => $sale->total, 'discount_amount' => $sale->discount, 'shipping_cost' => $sale->shipping, 'total_tax_amount' => $sale->tax];
            DB::table('orders')->insert(self::whatFits('orders', array_map(strval(...), $amounts) + [
                'id' => $orderId, 'verification_code' => random_int(100000, 999999), 'customer_id' => $sale->customerId, 'is_guest' => 0, 'customer_type' => 'customer', 'seller_id' => 1, 'seller_is' => 'admin',
                'payment_status' => 'unpaid', 'payment_method' => self::PAID_WITH, 'order_status' => 'confirmed', 'transaction_ref' => $sale->number, 'order_group_id' => OrderManager::generateUniqueOrderID(),
                'paid_amount' => 0, 'admin_commission' => 0, 'tax_model' => 'exclude', 'order_type' => 'default_type', 'order_note' => 'Odoo ' . $sale->number,
                'shipping_address' => $sale->addressId ?? 0, 'billing_address' => $sale->addressId ?? 0, 'shipping_address_data' => $address, 'billing_address_data' => $address, 'created_at' => now(), 'updated_at' => now(),
            ]));

            $products = DB::table('products')->whereIn('id', array_column($sale->lines, 'product'))->get()->keyBy('id');
            $lines = [];
            foreach ($sale->lines as $line) {
                $product = $products[$line['product']];
                $lines[DB::table('order_details')->insertGetId(self::whatFits('order_details', [
                    'order_id' => $orderId, 'product_id' => $line['product'], 'seller_id' => $product->user_id ?? 1, 'product_details' => json_encode($product, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'qty' => $line['units'], 'price' => (string) $line['price'], 'tax' => (string) $line['tax'], 'tax_model' => 'exclude', 'discount' => 0, 'discount_type' => 'discount_on_product',
                    'variant' => $line['variant'], 'variation' => '[]', 'delivery_status' => 'pending', 'payment_status' => 'unpaid', 'is_stock_decreased' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]))] = $line['there'];
            }
            $this->storefrontSnapshot->record($orderId);
            $this->storefrontSnapshot->stampTheRowsOfASale($orderId);
            $recorded = $this->storefrontSnapshot->currencyOfRecord($orderId);
            if ($recorded !== null && $recorded !== $sale->currency) {
                throw new SaleInDoubt('currency_differs');
            }

            return ['order' => $orderId, 'lines' => $lines];
        });
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function whatFits(string $table, array $row): array
    {
        return array_intersect_key($row, array_flip(Schema::getColumnListing($table)));
    }
}
