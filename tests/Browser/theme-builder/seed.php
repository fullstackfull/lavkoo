<?php

/**
 * Rows a test shop needs so that every component of the theme studio has something to draw. For an isolated test database only: it refuses production, and any
 * database whose name does not say that it is one. Safe to run again.
 *
 *   php tests/Browser/theme-builder/seed.php
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($app->environment('production', 'live') || preg_match('/(test|studio|local|dev|_ci)/i', DB::getDatabaseName()) !== 1) {
    exit('This is not a test database: ' . DB::getDatabaseName() . PHP_EOL);
}

$now = now();
$stamps = ['created_at' => $now, 'updated_at' => $now];
$products = DB::table('products')->where('status', 1)->orderBy('id')->limit(6)->pluck('id')->all();
$put = static function (string $table, array $key, array $values) use ($stamps): int {
    $values = array_intersect_key($values + $stamps, array_flip(Schema::getColumnListing($table)));
    DB::table($table)->updateOrInsert($key, $values);

    return (int) DB::table($table)->where($key)->value('id');
};

foreach (['flash_deal' => 'Test flash deal', 'feature_deal' => 'Test featured deal'] as $kind => $title) {
    $deal = $put('flash_deals', ['title' => $title], ['status' => 1, 'featured' => 0, 'deal_type' => $kind, 'slug' => str_replace('_', '-', $kind), 'start_date' => $now->copy()->subDay(), 'end_date' => $now->copy()->addDays(20)]);
    foreach (array_slice($products, 0, 4) as $product) {
        $put('flash_deal_products', ['flash_deal_id' => $deal, 'product_id' => $product], ['discount' => 10, 'discount_type' => 'percent']);
    }
}
$put('deal_of_the_days', ['title' => 'Test deal of the day'], ['product_id' => $products[1], 'discount' => 10, 'discount_type' => 'percent', 'status' => 1]);
$put('coupons', ['code' => 'TESTONLY'], ['added_by' => 'admin', 'title' => 'Test coupon', 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'inhouse', 'seller_id' => 0, 'customer_id' => 0, 'start_date' => $now->copy()->subDay(), 'expire_date' => $now->copy()->addDays(20), 'min_purchase' => 100, 'max_discount' => 20, 'discount' => 10, 'discount_type' => 'percentage', 'status' => 1, 'limit' => 5]);
$setup = $put('stock_clearance_setups', ['setup_by' => 'admin'], ['user_id' => 1, 'shop_id' => 0, 'is_active' => 1, 'discount_type' => 'flat', 'discount_amount' => 5, 'offer_active_time' => 'always', 'show_in_homepage' => 1, 'show_in_shop' => 1, 'duration_start_date' => $now->copy()->subDay(), 'duration_end_date' => $now->copy()->addDays(20)]);
foreach (array_slice($products, 2, 3) as $product) {
    $put('stock_clearance_products', ['product_id' => $product], ['added_by' => 'admin', 'setup_id' => $setup, 'user_id' => 1, 'shop_id' => 0, 'is_active' => 1, 'discount_type' => 'flat', 'discount_amount' => 5]);
}
$customer = (int) DB::table('users')->orderByDesc('id')->value('id');
foreach (array_slice($products, 0, 3) as $position => $product) {
    $put('reviews', ['product_id' => $product, 'customer_id' => $customer], ['status' => 1, 'comment' => 'A test review, written for a test shop, number ' . ($position + 1), 'rating' => 5 - $position % 2, 'added_by' => 'customer']);
}
foreach (['instagram', 'facebook', 'twitter'] as $network) {
    $put('social_medias', ['name' => $network], ['link' => "https://{$network}.com/", 'icon' => "fa fa-{$network}", 'status' => 1, 'active_status' => 1]);
}
if (Schema::hasTable('blogs')) {
    $category = Schema::hasTable('blog_categories') ? $put('blog_categories', ['name' => 'Test'], ['status' => 1]) : 0;
    foreach ([1, 2, 3] as $number) {
        $put('blogs', ['slug' => "test-article-{$number}"], ['readable_id' => "test-{$number}", 'category_id' => $category, 'writer' => 'Test', 'title' => "Test article {$number}", 'description' => '<p>Written for a test shop.</p>', 'publish_date' => $now->copy()->subDay(), 'is_published' => 1, 'status' => 1]);
    }
}
if (Schema::hasTable('analytics_daily')) {
    foreach (['serum' => 30, 'cream' => 20, 'perfume' => 12] as $term => $searches) {
        $put('analytics_daily', ['dimension' => 'search_term', 'dimension_key' => $term, 'date' => $now->toDateString()], ['events' => $searches, 'day' => $now->toDateString()]);
    }
}
$put('product_collections', ['slug' => 'test-collection'], ['name' => 'Test collection', 'status' => 1, 'rules' => json_encode([]), 'sort_by' => 'newest']);

$put('business_settings', ['type' => 'app_deep_link'], ['value' => json_encode(['playstore_redirect_url' => 'https://play.google.com/store', 'app_store_redirect_url' => 'https://www.apple.com/app-store/'])]);
cacheRemoveByType(type: 'business_settings');

$ofTheVendor = DB::table('products')->where('added_by', 'seller')->count();
if ($ofTheVendor === 0) {
    $vendor = DB::table('shops')->where('seller_id', '>', 0)->value('seller_id');
    foreach (array_slice($products, 0, 3) as $product) {
        $row = (array) DB::table('products')->find($product);
        DB::table('products')->insert(array_diff_key(['added_by' => 'seller', 'user_id' => $vendor, 'slug' => $row['slug'] . '-of-a-vendor', 'code' => $row['code'] . 'V'] + $row, ['id' => 0]));
    }
}
echo 'ready: ' . DB::getDatabaseName() . PHP_EOL;
