<?php

namespace App\Services\Database;

/**
 * Nearly three hundred tables under each other say nothing to the person who has to choose among them. Here each is laid on the shelf of its
 * subject, told by the beginning of its name; a table no rule knows lies on the last shelf, so none is ever left out.
 */
class ShelvesOfTheDatabase
{
    /** The first rule that fits decides. The keys are words of the panel. */
    private const SHELVES = [
        'monitoring' => ['monitoring_', 'jobs', 'platform_', 'seller_webhook', 'v2_sidebar', 'storages'],
        'analytics' => ['analytic', 'ai_', 'experience_', 'product_metrics', 'seller_insights'],
        'sales_channels' => ['channel_', 'sales_channel', 'amazon_', 'external_', 'odoo_', 'provider_', 'meta_app', 'integration_', 'zender_'],
        'orders_and_returns' => ['order', 'refund', 'return_', 'cart', 'checkout_', 'pos_', 'transaction', 'digital_product_otp', 'abandoned_'],
        'payments' => ['payment', 'offline_', 'bnpl_', 'mtn_', 'myfatoorah_', 'paytabs_', 'gateway_', 'commission', 'exchange_', 'operational_', 'withdraw', 'legal_', 'tax', 'system_tax', 'admin_wallet', 'seller_wallet'],
        'customers' => ['customer', 'wishlist', 'wallet_', 'add_fund', 'guest', 'subscription', 'newsletter', 'review', 'support_', 'contact', 'chatting', 'referral', 'recent_', 'restock_product_customers', 'loyalty', 'shipping_address', 'billing_', 'product_compare'],
        'vendors' => ['seller', 'shop', 'vendor', 'supplier', 'brand_claim', 'purchase_order'],
        'stock_and_delivery' => ['inventory_', 'warehouse', 'stock_', 'restock_', 'shipment', 'shipping_', 'category_shipping', 'delivery', 'deliveryman', 'fulfillment', 'cross_border', 'address_', 'holds', 'product_stock', 'product_batches', 'emergency_', 'cart_shipping'],
        'offers' => ['coupon', 'flash_', 'feature_deal', 'deal_', 'discount', 'banner', 'most_demanded', 'auction_', 'app_carousel'],
        'products' => ['product', 'categor', 'brand', 'attribute', 'author', 'publishing_', 'tag', 'digital_', 'color', 'unit'],
        'pages_and_messages' => ['blog', 'business_page', 'help_', 'translation', 'notification', 'email_', 'seo_', 'robots_', 'redirect', 'theme', 'storefront_', 'attachment', 'error_', 'social_'],
    ];
    private const THE_REST = 'the_rest';

    /**
     * @param array<int, string> $tables
     * @param array<int, int> $rows how much lies in each, under the same number
     * @return array<string, array<int, array{table: string, rows: int}>> shelves with something on them, each table under the number it came with
     */
    public static function of(array $tables, array $rows): array
    {
        $shelves = array_fill_keys([...array_keys(self::SHELVES), self::THE_REST], []);
        foreach ($tables as $number => $table) {
            $shelves[self::shelfOf(table: $table)][$number] = ['table' => $table, 'rows' => (int) ($rows[$number] ?? 0)];
        }

        return array_filter($shelves);
    }

    private static function shelfOf(string $table): string
    {
        foreach (self::SHELVES as $shelf => $beginnings) {
            foreach ($beginnings as $beginning) {
                if (str_starts_with($table, $beginning)) {
                    return $shelf;
                }
            }
        }

        return self::THE_REST;
    }
}
