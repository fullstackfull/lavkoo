<?php

/**
 * Gives a test world one of everything a page needs before it draws its controls: a post to edit, a supplier, a contract of costs, a withdrawal of a rider.
 *
 *   php scripts/validation/occasions.php <release of the test world>
 *
 * Refused outside a declared test world. It writes rows, not decisions: what a control does with them is `press.js`'s to find out. Reset the world afterwards.
 */

use App\Services\TestWorld\DeclaredTestWorld;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

chdir($argv[1] ?? '.');
require 'vendor/autoload.php';
$application = require 'bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();
$application->make(DeclaredTestWorld::class)->assertConnected();

$stamps = ['created_at' => now(), 'updated_at' => now()];
$refused = [];
$put = static function (string $table, array ...$rows) use ($stamps, &$refused): int {
    $first = 0;
    foreach ($rows as $row) {
        try {
            $id = DB::table($table)->insertGetId($row + $stamps);
            $first = $first ?: $id;
        } catch (Throwable $refusal) {
            $refused[$table] = mb_substr($refusal->getMessage(), 0, 160);
        }
    }

    return $first;
};
$picture = static fn (string $folder): string => basename((string) (glob(storage_path("app/public/{$folder}/*"))[0] ?? 'def.webp'));

$seller = (int) DB::table('sellers')->where('email', 'seller1.sa@world.test')->value('id');
$shop = (int) DB::table('shops')->where('seller_id', $seller)->value('id');
$customer = (int) DB::table('users')->where('email', 'customer1.sa@world.test')->value('id');
$product = DB::table('products')->where(['added_by' => 'seller', 'user_id' => $seller])->orderBy('id')->first();
$ownProduct = DB::table('products')->where('added_by', 'admin')->where('storefront_country', 'SA')->orderBy('id')->first();
$order = DB::table('orders')->where(['seller_id' => $seller, 'seller_is' => 'seller', 'order_status' => 'processing'])->first()
    ?? DB::table('orders')->where(['seller_id' => $seller, 'seller_is' => 'seller'])->first();
$line = DB::table('order_details')->where('order_id', $order->id)->first();
$admin = (int) DB::table('admins')->where('email', 'owner@world.test')->value('id');

$category = $put('blog_categories', ['name' => 'Skin care', 'slug' => 'skin-care', 'status' => 1], ['name' => 'Hair', 'slug' => 'hair', 'status' => 0]);
$post = ['category_id' => $category, 'writer' => 'World writer', 'description' => '<p>How to read the label of a cream.</p>', 'image' => '', 'publish_date' => now(), 'status' => 1, 'is_draft' => 0];
$put(
    'blogs',
    ['slug' => 'read-a-label', 'readable_id' => 1001, 'title' => 'Read a label', 'is_published' => 1] + $post,
    ['slug' => 'a-second-post', 'readable_id' => 1002, 'title' => 'A second post', 'is_published' => 1] + $post,
    ['slug' => 'a-draft', 'readable_id' => 1003, 'title' => 'A draft', 'is_published' => 0, 'is_draft' => 1, 'draft_data' => json_encode(['title' => 'A draft', 'description' => '<p>Not finished.</p>', 'writer' => 'World writer', 'category_id' => $category])] + $post,
);
$put('help_topics', ['type' => 'default', 'status' => 1, 'question' => 'Where is my order?', 'answer' => 'On the tracking page.', 'ranking' => 1], ['type' => 'vendor_registration', 'status' => 1, 'question' => 'What do I need?', 'answer' => 'A commercial register.', 'ranking' => 2]);
$put('vendor_registration_reasons', ['title' => 'One place to sell', 'description' => 'Six markets in one panel.', 'priority' => 1, 'status' => 1]);
$put('social_medias', ['name' => 'instagram', 'link' => 'http://127.0.0.1/instagram', 'status' => 1, 'icon' => 'fa fa-instagram', 'active_status' => 1]);
$put('contacts', ['seen' => 0, 'name' => 'Visitor', 'email' => 'visitor@world.test', 'subject' => 'A question', 'message' => 'Do you deliver on Friday?', 'mobile_number' => '500000000'], ['seen' => 1, 'name' => 'Visitor two', 'email' => 'visitor2@world.test', 'subject' => 'Thanks', 'message' => 'It arrived.', 'mobile_number' => '500000001']);
$put('emergency_contacts', ['user_id' => 0, 'name' => 'Office', 'country_code' => '+966', 'phone' => '500000010', 'status' => 1], ['user_id' => $seller, 'name' => 'Shop', 'country_code' => '+966', 'phone' => '500000011', 'status' => 1]);
$put('most_demandeds', ['banner' => $picture('banner'), 'product_id' => $ownProduct->id, 'status' => 1]);
$put('flash_deals', ['title' => 'Chosen for you', 'status' => 1, 'featured' => 1, 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'slug' => 'chosen-for-you', 'deal_type' => 'feature_deal', 'banner' => $picture('deal')]);
$put('add_fund_bonus_categories', ['title' => 'Ten more', 'description' => 'For a top-up of a hundred.', 'bonus_type' => 'percentage', 'bonus_amount' => 10, 'min_add_money_amount' => 100, 'max_bonus_amount' => 50, 'start_date_time' => now()->subDay(), 'end_date_time' => now()->addMonth(), 'is_active' => 1]);
$put('cross_border_shipping_rates', ['source' => 'SA', 'destination' => 'KW', 'currency' => 'SAR', 'min_weight' => 0, 'max_weight' => 10, 'base_cost' => 30, 'per_kg_cost' => 5, 'is_active' => 1, 'recorded_by' => $admin]);
$put('shipping_rule_drafts', ['source_method_id' => DB::table('shipping_methods')->value('id'), 'source_country' => 'SA', 'target_country' => 'KW', 'title' => 'Copied rule', 'cost' => 2, 'duration' => '2 days', 'copied_by' => $admin, 'copied_by_name' => 'owner']);
$put('platform_market_notes', ['storefront_country' => 'EG', 'written_by' => $admin, 'written_at' => now(), 'note' => 'Waiting for the licence.']);

foreach (['admin' => [0, null, $ownProduct], 'vendor' => [$seller, $shop, $product]] as $by => [$user, $shopId, $on]) {
    $setup = $put('stock_clearance_setups', ['setup_by' => $by, 'user_id' => $user ?: null, 'shop_id' => $shopId ?? 0, 'is_active' => 1, 'discount_type' => 'flat', 'discount_amount' => 5, 'offer_active_time' => 'always', 'show_in_homepage' => 1, 'show_in_shop' => 1, 'duration_start_date' => now()->subDay(), 'duration_end_date' => now()->addMonth()]);
    $put('stock_clearance_products', ['added_by' => $by, 'product_id' => $on->id, 'setup_id' => $setup, 'user_id' => $user ?: null, 'shop_id' => $shopId ?? 0, 'is_active' => 1, 'discount_type' => 'percentage', 'discount_amount' => 5]);
}

$riders = [];
foreach ([0, $seller] as $owner) {
    $rider = DB::table('delivery_men')->where('seller_id', $owner)->value('id');
    if ($rider === null) {
        $like = (array) DB::table('delivery_men')->first();
        unset($like['id'], $like['created_at'], $like['updated_at']);
        $rider = $put('delivery_men', ['seller_id' => $owner, 'phone' => '55500077' . $owner, 'full_phone' => null, 'email' => "rider.of.{$owner}@world.test", 'auth_token' => bin2hex(random_bytes(20)), 'fcm_token' => ''] + $like);
    }
    $riders[$owner] = $rider;
    $put('deliveryman_wallets', ['delivery_man_id' => $rider, 'current_balance' => 200, 'cash_in_hand' => 90, 'pending_withdraw' => 30, 'total_withdraw' => 10]);
    $put('withdraw_requests', ['seller_id' => $owner ?: null, 'delivery_man_id' => $rider, 'amount' => 30, 'transaction_note' => 'For the rider', 'approved' => 0]);
    $put('delivery_man_transactions', ['delivery_man_id' => $rider, 'user_id' => $owner ?: $admin, 'user_type' => $owner ? 'seller' : 'admin', 'transaction_id' => uniqid(), 'debit' => 0, 'credit' => 40, 'transaction_type' => 'deliveryman_charge']);
}
$put('delivery_histories', ['order_id' => $order->id, 'deliveryman_id' => $riders[$seller], 'time' => now(), 'longitude' => '46.67', 'latitude' => '24.71', 'location' => 'Riyadh']);

$talk = ['status' => 1, 'seen_by_customer' => 0, 'seen_by_seller' => 0, 'seen_by_admin' => 0, 'seen_by_delivery_man' => 0, 'attachment' => '[]'];
$put(
    'chattings',
    ['user_id' => $customer, 'seller_id' => $seller, 'shop_id' => $shop, 'message' => 'Is it in stock?', 'sent_by_customer' => 1, 'notification_receiver' => 'seller'] + $talk,
    ['user_id' => $customer, 'admin_id' => 0, 'message' => 'A question for the office.', 'sent_by_customer' => 1, 'notification_receiver' => 'admin'] + $talk,
    ['delivery_man_id' => $riders[0], 'admin_id' => 0, 'message' => 'I am at the door.', 'sent_by_delivery_man' => 1, 'notification_receiver' => 'admin'] + $talk,
    ['delivery_man_id' => $riders[$seller], 'seller_id' => $seller, 'shop_id' => $shop, 'message' => 'On my way.', 'sent_by_delivery_man' => 1, 'notification_receiver' => 'seller'] + $talk,
    ['delivery_man_id' => $riders[0], 'user_id' => $customer, 'message' => 'Which floor?', 'sent_by_delivery_man' => 1, 'notification_receiver' => 'customer'] + $talk,
);
$ticket = $put('support_tickets', ['customer_id' => $customer, 'subject' => 'A broken jar', 'type' => 'Complaint', 'priority' => 'High', 'description' => 'It leaked.', 'status' => 'open']);
$put('support_ticket_convs', ['support_ticket_id' => $ticket, 'customer_message' => 'Here is more.', 'position' => 0], ['support_ticket_id' => $ticket, 'admin_id' => $admin, 'admin_message' => 'We are looking.', 'position' => 0]);

$supplier = $put('suppliers', ['name' => 'World supplier', 'contact_name' => 'Buyer', 'email' => 'supplier@world.test', 'phone' => '500000020', 'status' => 'active', 'created_by' => $admin]);
foreach (['draft', 'ordered'] as $at => $status) {
    $purchase = $put('purchase_orders', ['reference' => "PO-W-{$at}", 'supplier_id' => $supplier, 'status' => $status, 'currency' => 'SAR', 'subtotal' => 100, 'total' => 100, 'expected_at' => now()->addWeek(), 'ordered_at' => $status === 'ordered' ? now() : null, 'created_by' => $admin]);
    $put('purchase_order_items', ['purchase_order_id' => $purchase, 'product_id' => $ownProduct->id, 'description' => $ownProduct->name, 'qty_ordered' => 10, 'qty_received' => 0, 'unit_cost' => 10, 'line_total' => 100]);
}
$put('product_collections', ['name' => 'For dry skin', 'slug' => 'for-dry-skin', 'status' => 'active', 'rules' => '[]', 'sort_by' => 'newest']);
$put('customer_segments', ['name' => 'Came twice', 'key' => 'came-twice', 'status' => 'active', 'rules' => '[]']);
$put('experience_experiments', ['name' => 'Two heroes', 'key' => 'two-heroes', 'status' => 'draft', 'page' => 'home', 'variants' => '[]']);
$put('seo_templates', ['entity_type' => 'product', 'title_template' => '{name}', 'description_template' => '{name}', 'is_active' => 1]);
$put('redirects', ['from_path' => '/old-page', 'to_path' => '/', 'match_type' => 'exact', 'is_active' => 1, 'status_code' => 301]);
$put('brand_claims', ['brand_id' => $product->brand_id ?: 1, 'seller_id' => $seller, 'status' => 'submitted', 'submitted_at' => now(), 'claim_type' => 'distributor', 'statement' => 'We distribute it.']);
$put('vendor_payout_requests', ['reference' => 'PAY-W-1', 'seller_id' => $seller, 'seller_is' => 'seller', 'amount' => 25, 'currency' => 'SAR', 'status' => 'requested', 'method' => 'bank', 'country' => 'SA'], ['reference' => 'PAY-W-2', 'seller_id' => $seller, 'seller_is' => 'seller', 'amount' => 15, 'currency' => 'SAR', 'status' => 'approved', 'method' => 'bank', 'country' => 'SA']);
$put('return_shipments', ['reference' => 'RET-W-1', 'order_id' => $order->id, 'order_details_id' => $line?->id, 'product_id' => $line?->product_id, 'seller_id' => $seller, 'qty' => 1, 'reason' => 'Broken', 'status' => 'requested']);
$put('order_fulfillments', ['reference' => 'FUL-W-1', 'order_id' => $order->id, 'seller_id' => $seller, 'status' => 'pending', 'created_by' => $admin], ['reference' => 'FUL-W-2', 'order_id' => $order->id, 'seller_id' => $seller, 'status' => 'packed', 'created_by' => $admin]);
$put('product_batches', ['product_id' => $ownProduct->id, 'batch_number' => 'B-W-1', 'expiry_date' => now()->addMonths(3)->toDateString(), 'quantity' => 5, 'initial_quantity' => 10, 'status' => 'active']);
$put('approval_requests', ['reference' => 'APR-W-1', 'workflow' => 'refund', 'subject_type' => 'order', 'subject_id' => $order->id, 'status' => 'pending', 'amount' => 500, 'currency' => 'SAR', 'required_approvals' => 1, 'approvals_count' => 0, 'requested_by_type' => 'admin', 'requested_by' => $admin]);

$party = ['party_type' => 'carrier', 'provider_code' => 'torod', 'party_name' => 'World carrier', 'currency' => 'SAR'];
foreach (['draft', 'active'] as $status) {
    $contract = $put('operational_cost_contracts', $party + ['reference' => "C-{$status}", 'version' => 1, 'effective_from' => now()->startOfYear()->toDateString(), 'status' => $status, 'created_by' => $admin]);
    $put('operational_cost_rules', ['contract_id' => $contract, 'service_type' => 'shipping', 'label' => 'Each parcel', 'calc_method' => 'per_shipment', 'params' => json_encode(['amount' => 12]), 'currency' => 'SAR', 'priority' => 1, 'is_active' => 1]);
}
foreach (['draft', 'under_review'] as $status) {
    $invoice = $put('operational_cost_invoices', $party + ['kind' => 'invoice', 'invoice_number' => "I-{$status}", 'invoice_date' => now()->toDateString(), 'subtotal' => 12, 'tax_total' => 0, 'total' => 12, 'status' => $status, 'source' => 'manual', 'created_by' => $admin]);
    $put('operational_cost_invoice_items', ['invoice_id' => $invoice, 'line_no' => 1, 'dedupe_key' => "w-{$status}", 'description' => 'A parcel', 'cost_component' => 'shipping', 'quantity' => 1, 'unit_price' => 12, 'amount' => 12, 'currency' => 'SAR', 'order_id' => $order->id]);
}
foreach (['estimated', 'disputed', 'missing'] as $state) {
    $put('operational_cost_entries', ['dedupe_key' => "w-{$state}", 'slot_key' => "w-{$state}", 'subject_type' => 'order', 'subject_id' => $order->id, 'order_id' => $order->id, 'period_date' => now()->toDateString(), 'cost_component' => 'shipping', 'cost_class' => 'fulfillment', 'state' => $state, 'is_effective' => 1, 'amount' => $state === 'missing' ? null : 12, 'currency' => 'SAR', 'source' => 'manual']);
}
$put('operational_cost_reconciliations', ['status' => 'open', 'estimated_amount' => 12, 'actual_amount' => 15, 'variance_amount' => 3, 'variance_percent' => 25, 'tolerance_percent' => 5, 'currency' => 'SAR']);

foreach (['trendyol', 'noon', 'amazon'] as $channel) {
    $account = $put('sales_channel_accounts', ['channel' => $channel, 'name' => "World {$channel}", 'environment' => 'sandbox', 'market' => 'SA', 'currency' => 'SAR', 'enabled' => 0, 'write_enabled' => 0, 'dry_run' => 1, 'connection_status' => 'untested', 'storefront_country' => 'SA', 'created_by' => $admin]);
    $put('channel_listing_drafts', ['account_id' => $account, 'sales_channel' => $channel, 'product_id' => $ownProduct->id, 'state' => 'draft', 'payload' => '[]'], ['account_id' => $account, 'sales_channel' => $channel, 'product_id' => $product->id, 'state' => 'rejected', 'payload' => '[]', 'problems' => '[]']);
    $put('external_order_mappings', ['account_id' => $account, 'sales_channel' => $channel, 'external_order_id' => "W-{$channel}-1", 'external_status' => 'created', 'status' => 'needs_review', 'review_reason' => 'unmapped_product', 'shipment_link_state' => 'unlinked', 'currency' => 'SAR', 'items_total' => 50, 'order_total' => 50, 'purchased_at' => now(), 'snapshot' => '[]']);
}
foreach (['held', 'failed'] as $at => $status) {
    $provider = $put('provider_fulfillments', ['reference' => "PF-W-{$at}", 'order_id' => $order->id, 'provider' => 'torod_point', 'generation' => $at + 1, 'idempotency_key' => "w-pf-{$at}", 'status' => $status, 'hold_reason' => 'city_unmapped', 'payment_mode' => 'prepaid', 'currency' => 'SAR', 'items_total' => 50, 'total_amount' => 50]);
    $put('provider_fulfillment_items', ['provider_fulfillment_id' => $provider, 'order_id' => $order->id, 'order_detail_id' => (int) $line?->id, 'product_id' => (int) $line?->product_id, 'provider' => 'torod_point', 'name' => 'A line', 'quantity' => 1, 'unit_price' => 50]);
}
$put('fulfillment_routing_rules', ['name' => 'Riyadh first', 'priority' => 1, 'is_active' => 1, 'action' => 'hold']);
$put('seller_api_keys', ['seller_id' => $seller, 'name' => 'World key', 'prefix' => 'wrldkey', 'token_hash' => hash('sha256', uniqid()), 'scopes' => '[]']);
$put('seller_webhooks', ['seller_id' => $seller, 'name' => 'World hook', 'url' => 'https://hooks.world.test/one', 'events' => '["order.created"]', 'secret' => encrypt('world'), 'status' => 'active']);
$put('seller_automation_rules', ['seller_id' => $seller, 'name' => 'Low stock', 'trigger' => 'low_stock', 'action' => 'notify', 'trigger_settings' => '{"threshold":5}', 'action_settings' => '[]', 'scope' => '[]', 'status' => 'active']);
$put('wishlists', ['product_id' => $product->id, 'customer_id' => $customer], ['product_id' => $ownProduct->id, 'customer_id' => $customer]);
$put('shop_followers', ['shop_id' => $shop, 'user_id' => $customer]);

Artisan::call('cache:clear');
foreach ($refused as $table => $why) {
    echo "refused {$table}: {$why}\n";
}
echo 'customer ', $customer, ' ticket ', $ticket, ' order ', $order->id, ' product ', $product->id, PHP_EOL;
