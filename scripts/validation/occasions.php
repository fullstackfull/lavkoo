<?php

/**
 * Gives a test world one of everything a page needs before it draws its controls: a post to edit, a supplier, a contract of costs, a withdrawal of a rider.
 *
 *   php scripts/validation/occasions.php <release of the test world>
 *
 * Refused outside a declared test world. It writes rows, not decisions: what a control does with them is `press.js`'s to find out. Reset the world afterwards.
 */

use App\Services\TestWorld\DeclaredTestWorld;
use App\Services\Theme\Components\ComponentSamples;
use App\Services\Theme\SectionRegistry;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
$put('seller_automation_rules', ['seller_id' => $seller, 'name' => 'Low stock', 'trigger' => 'low_stock', 'action' => 'hide_listing', 'trigger_settings' => '{"threshold":5}', 'action_settings' => '[]', 'scope' => '[]', 'status' => 'active']);
$put('wishlists', ['product_id' => $product->id, 'customer_id' => $customer], ['product_id' => $ownProduct->id, 'customer_id' => $customer]);
$put('shop_followers', ['shop_id' => $shop, 'user_id' => $customer]);

/* What a shop meets more rarely: an order that was edited and is owed for, files in place of parcels, a payment that stopped half way, pictures in a complaint. */
$copy = static function (string $table, object|array|null $like, array $changes) use ($put): int {
    $row = (array) $like;
    unset($row['id'], $row['created_at'], $row['updated_at']);

    return $row === [] ? 0 : $put($table, $changes + $row);
};
$note = str_repeat('Please leave it with the neighbour if nobody opens. ', 8);
$address = ['id' => 1, 'contact_person_name' => 'World customer', 'phone' => implode('', ['+966', '500000001']), 'email' => 'customer1.sa@world.test', 'address' => 'King Fahd Road', 'city' => 'Riyadh', 'zip' => '11111', 'country' => 'Saudi Arabia', 'latitude' => '24.71', 'longitude' => '46.67', 'address_type' => 'home'];
$jpg = static fn (string $folder): string => json_encode([['image_name' => $picture($folder), 'storage' => 'public']]);
$file = static function (string $folder, string $name, string $content = 'world'): string {
    @mkdir(storage_path("app/public/{$folder}"), recursive: true);
    file_put_contents(storage_path("app/public/{$folder}/{$name}"), $content);

    return $name;
};
$file('chatting', 'world-notes.pdf', '%PDF-1.4 world');
$file('chatting', 'world-notes.zip');
$file('chatting', 'world-clip.mp4');
copy(public_path('assets/lavkoo/placeholders/tall-sage.webp'), storage_path('app/public/chatting/world-picture.webp'));
@mkdir(storage_path('app/public/review'), recursive: true);
foreach (['review', 'refund', 'support-ticket', 'delivery-man', 'delivery-man/verification-image', 'admin'] as $folder) {
    @mkdir(storage_path("app/public/{$folder}"), recursive: true);
    copy(public_path('assets/lavkoo/placeholders/tall-sage.webp'), storage_path("app/public/{$folder}/world-picture.webp"));
}
$worldPicture = json_encode([['image_name' => 'world-picture.webp', 'file_name' => 'world-picture.webp', 'storage' => 'public']]);
$attached = json_encode(array_map(static fn (string $name): array => ['file_name' => $name, 'storage' => 'public'], ['world-notes.pdf', 'world-notes.zip', 'world-clip.mp4', 'world-picture.webp']));

$sellers = ['seller' => [$seller, $shop, $product], 'admin' => [1, 0, $ownProduct]];
$file('product/digital-product', 'world-book.pdf', '%PDF-1.4 world');
foreach ($sellers as $by => [$sellerId, $shopId, $on]) {
    $digital = [];
    foreach (['ready_product' => 'world-book.pdf', 'ready_after_sell' => ''] as $kind => $ready) {
        $digital[$kind] = $copy('products', $on, ['name' => "World file {$kind}", 'slug' => "world-file-{$by}-{$kind}", 'product_type' => 'digital', 'digital_product_type' => $kind, 'digital_file_ready' => $ready, 'digital_file_ready_storage_type' => 'public', 'code' => strtoupper(substr(md5($by . $kind), 0, 6)), 'variation' => '[]', 'choice_options' => '[]', 'colors' => '[]', 'attributes' => null, 'current_stock' => 999]);
    }
    $common = ['customer_id' => $customer, 'customer_type' => 'customer', 'is_guest' => 0, 'seller_id' => $sellerId, 'seller_is' => $by, 'shop_id' => $shopId, 'order_type' => 'default_type', 'shipping_address_data' => json_encode($address), 'billing_address_data' => json_encode($address), 'order_note' => $note, 'payment_note' => $note, 'storefront_country' => 'SA', 'currency_code' => 'SAR'];
    $kinds = [
        'owed' => ['order_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'offline_payment', 'edited_status' => 1, 'edit_due_amount' => 20],
        'to-give-back' => ['order_status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'offline_payment', 'edited_status' => 1, 'edit_return_amount' => 10],
        'offline' => ['order_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'offline_payment'],
        'brought' => ['order_status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery', 'delivery_type' => 'self_delivery', 'delivery_man_id' => $riders[$by === 'admin' ? 0 : $seller], 'verification_status' => 1],
        'files' => ['order_status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => 'wallet'],
        'at-the-counter' => ['order_status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => 'cash', 'order_type' => 'POS'],
    ];
    foreach ($kinds as $kind => $is) {
        $made = $copy('orders', $order, $is + $common + ['order_group_id' => "w-{$by}-{$kind}", 'verification_code' => '123456']);
        $sold = match ($kind) {
            'files' => [$digital['ready_product'], $digital['ready_after_sell']],
            'at-the-counter' => [$on->id, $digital['ready_after_sell']],
            default => [$on->id],
        };
        foreach ($sold as $soldId) {
            $details = DB::table('products')->find($soldId);
            $lineId = $copy('order_details', $line, ['order_id' => $made, 'product_id' => $soldId, 'seller_id' => $sellerId, 'product_details' => json_encode($details), 'delivery_status' => $is['order_status'], 'payment_status' => $is['payment_status'], 'refund_request' => 0, 'refund_started_at' => $kind === 'brought' ? now() : null, 'digital_file_after_sell' => null]);
        }
        $history = ['u_id' => uniqid(), 'order_id' => $made, 'edit_by' => 'admin', 'edited_user_id' => $admin, 'edited_user_name' => 'owner', 'order_amount' => 70, 'currency_code' => 'SAR'];
        if ($kind === 'owed') {
            $put('order_edit_histories', $history + ['order_due_amount' => 20, 'order_due_payment_status' => 'unpaid', 'order_due_payment_method' => 'offline_payment', 'order_due_payment_info' => json_encode(['method_id' => 1, 'method_name' => 'Bank transfer', 'reference' => $note]), 'order_due_payment_note' => $note]);
        }
        if ($kind === 'to-give-back') {
            $put('order_edit_histories', $history + ['order_return_amount' => 10, 'order_return_payment_status' => 'pending']);
        }
        if (in_array($kind, ['offline', 'owed'], true)) {
            $put('offline_payments', ['order_id' => $made, 'payment_info' => json_encode(['method_id' => 1, 'method_name' => 'Bank transfer', 'reference' => 'W-1'])]);
        }
        if ($kind === 'brought') {
            $put('order_delivery_verifications', ['order_id' => $made, 'image' => 'world-picture.webp']);
            $review = $put('reviews', ['product_id' => $on->id, 'customer_id' => $customer, 'order_id' => $made, 'comment' => $note, 'attachment' => $worldPicture, 'rating' => 4, 'status' => 1, 'is_saved' => 0]);
            $put('review_replies', ['review_id' => $review, 'added_by_id' => $sellerId, 'added_by' => $by, 'reply_text' => $note]);
            $put('reviews', ['product_id' => null, 'delivery_man_id' => $is['delivery_man_id'], 'customer_id' => $customer, 'order_id' => $made, 'comment' => 'On time.', 'rating' => 5, 'status' => 1, 'attachment' => '[]']);
        }
        if ($kind === 'files') {
            DB::table('order_details')->where('id', $lineId)->update(['refund_request' => 1, 'digital_file_after_sell' => json_encode(['file_name' => $file('product/digital-product', 'world-after-sell.pdf', '%PDF-1.4 world'), 'storage' => 'public'])]);
            $put('refund_requests', ['order_details_id' => $lineId, 'customer_id' => $customer, 'status' => 'pending', 'amount' => 20, 'product_id' => $sold[1], 'order_id' => $made, 'refund_reason' => 'It does not open.', 'images' => $worldPicture, 'currency_code' => 'SAR', 'storefront_country' => 'SA']);
        }
        echo "order {$by} {$kind} {$made}\n";
    }
    $restock = $put('restock_products', ['product_id' => $on->id, 'variant' => '']);
    $put('restock_product_customers', ['restock_product_id' => $restock, 'customer_id' => $customer, 'variant' => '']);
}
$newcomer = $copy('sellers', DB::table('sellers')->where('id', $seller)->first(), ['email' => 'waiting.seller@world.test', 'phone' => implode('', ['+966', '500000777']), 'status' => 'pending', 'auth_token' => null]);
$copy('shops', DB::table('shops')->where('id', $shop)->first(), ['seller_id' => $newcomer, 'name' => 'Waiting shop', 'slug' => 'waiting-shop']);
echo "waiting seller {$newcomer}\n";

$put(
    'chattings',
    ['user_id' => $customer, 'seller_id' => $seller, 'shop_id' => $shop, 'message' => 'Here are the files.', 'sent_by_customer' => 1, 'notification_receiver' => 'seller', 'attachment' => $attached] + $talk,
    ['user_id' => $customer, 'seller_id' => $seller, 'shop_id' => $shop, 'message' => 'And ours.', 'sent_by_seller' => 1, 'notification_receiver' => 'customer', 'attachment' => $attached] + $talk,
    ['user_id' => $customer, 'admin_id' => 0, 'message' => 'Here are the files.', 'sent_by_customer' => 1, 'notification_receiver' => 'admin', 'attachment' => $attached] + $talk,
);
$put('support_ticket_convs', ['support_ticket_id' => $ticket, 'admin_id' => $admin, 'admin_message' => 'A picture of it.', 'position' => 0, 'attachment' => $worldPicture], ['support_ticket_id' => $ticket, 'customer_message' => 'Mine.', 'position' => 0, 'attachment' => $worldPicture]);
$put('delivery_country_codes', ['country_code' => 'SA', 'storefront_country' => 'SA']);
$put('delivery_zip_codes', ['zipcode' => '11111', 'storefront_country' => 'SA']);
$put('error_logs', ['status_code' => 404, 'url' => 'http://127.0.0.1/gone', 'hit_counts' => 3, 'redirect_url' => 'http://127.0.0.1/', 'redirect_status' => 301]);
DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'World job', 'job' => 'x', 'data' => []]), 'exception' => 'It stopped.', 'failed_at' => now()]);
$put('commission_rules', ['scope_type' => 'global', 'rate_type' => 'percentage', 'percentage' => 10, 'priority' => 1, 'is_active' => 1, 'label' => 'World rule', 'created_by' => $admin]);
$put('payment_routing_rules', ['name' => 'World rule', 'gateway_code' => 'cash_on_delivery', 'action' => 'hide', 'priority' => 1, 'status' => 'active', 'created_by' => $admin]);
$put('shipping_zones', ['name' => 'Riyadh', 'countries' => '["SA"]', 'regions' => '[]', 'base_cost' => 10, 'per_kg_cost' => 1, 'priority' => 1, 'status' => 'active', 'created_by' => $admin]);
$put('return_shipments', ['reference' => 'RET-W-2', 'order_id' => $order->id, 'order_details_id' => $line?->id, 'product_id' => $line?->product_id, 'seller_id' => $seller, 'qty' => 1, 'reason' => 'Broken', 'status' => 'authorized']);
$put('brand_claims', ['brand_id' => $ownProduct->brand_id ?: 2, 'seller_id' => $seller, 'status' => 'approved', 'submitted_at' => now(), 'claim_type' => 'owner', 'statement' => 'It is ours.']);
$put('seller_automation_rules', ['seller_id' => $seller, 'name' => 'Stopped by the platform', 'trigger' => 'low_stock', 'action' => 'hide_listing', 'trigger_settings' => '{"threshold":5}', 'action_settings' => '[]', 'scope' => '[]', 'status' => 'suspended', 'suspended_by' => 'marketplace']);
foreach (['approved', 'draft'] as $status) {
    $put('vendor_settlements', ['reference' => "SET-W-{$status}", 'seller_id' => $seller, 'seller_is' => 'seller', 'period_start' => now()->subMonth(), 'period_end' => now(), 'total_credits' => 100, 'total_debits' => 10, 'net_amount' => 90, 'closing_balance' => 90, 'entry_count' => 1, 'currency' => 'SAR', 'status' => $status]);
}
foreach ([[0, 'World warehouse'], [0, 'World second warehouse']] as $at => [$owner, $name]) {
    $warehouse = $put('warehouses', ['seller_id' => $owner, 'name' => $name, 'code' => "WW{$at}", 'address' => 'Riyadh', 'is_default' => 0, 'status' => 'active', 'created_by' => $admin]);
    $put('warehouse_stock', ['warehouse_id' => $warehouse, 'product_id' => $ownProduct->id, 'quantity' => 5]);
}
$put('product_destination_permissions', ['product_id' => $ownProduct->id, 'destination_country' => 'KW', 'may_ship' => 1, 'may_export' => 1, 'may_import' => 0, 'recorded_by' => $admin, 'recorded_at' => now()]);
$put('odoo_account_mappings', ['odoo_company_id' => 1, 'fact_kind' => 'sale', 'fact_code' => 'goods', 'currency' => 'SAR', 'odoo_account_id' => 1, 'odoo_account_code' => '400000', 'odoo_journal_id' => 1]);
$put('odoo_posting_queue', ['odoo_company_id' => 1, 'source_type' => 'order', 'source_id' => $order->id, 'source_version' => 1, 'odoo_ref' => 'W-1', 'state' => 'needs_review', 'needs_review_since' => now()]);
$put('provider_product_mappings', ['provider' => 'torod', 'product_id' => $ownProduct->id, 'variant_key' => '', 'external_id' => 'T-1', 'external_sku' => 'T-1', 'status' => 'approved', 'country' => 'SA', 'supplier_cost' => 5, 'supplier_cost_currency' => 'SAR']);
foreach (['torod', 'm5azn'] as $provider) {
    $put('provider_catalog_items', ['provider' => $provider, 'external_id' => "{$provider}-1", 'source' => 'api', 'payload' => '{}', 'payload_hash' => md5($provider), 'name' => 'A parcel of theirs', 'sku' => "{$provider}-1", 'stock' => 5, 'cost' => 5, 'retail_price' => 9, 'status' => 'new', 'country' => 'SA', 'first_seen_at' => now(), 'last_seen_at' => now()]);
}
$account = DB::table('sales_channel_accounts')->where('channel', 'trendyol')->value('id');
foreach (['suggested' => $ownProduct->id, 'ignored' => null, 'mapped' => null] as $status => $suggested) {
    $put('sales_channel_product_mappings', ['account_id' => $account, 'product_id' => $status === 'mapped' ? $ownProduct->id : null, 'listing_key' => "W-{$status}", 'external_sku' => "W-{$status}", 'external_title' => "World {$status}", 'status' => $status, 'suggested_product_id' => $suggested]);
}
$put('channel_taxonomy_mappings', ['channel' => 'trendyol', 'market' => 'SA', 'kind' => 'category', 'local_id' => 1, 'remote_id' => '10', 'remote_label' => 'Cream', 'recorded_by' => $admin]);
foreach (['approved', 'draft'] as $at => $status) {
    $text = (array) DB::table('storefront_legal_documents')->where(['country_code' => 'SA', 'document_type' => $at ? 'privacy' : 'refund', 'locale' => 'en'])->first() ?: (array) DB::table('storefront_legal_documents')->first();
    $copy('storefront_legal_documents', $text, ['country_code' => 'AE', 'document_type' => $at ? 'privacy' : 'refund', 'locale' => 'en', 'status' => $status, 'version' => 2, 'published_at' => null, 'revoked_at' => null, 'approved_at' => $at ? null : now(), 'approved_by' => $at ? null : $admin]);
}
$put('seo_meta_translations', ['seoable_type' => 'product', 'seoable_id' => $ownProduct->id, 'language_code' => 'sa', 'title' => 'World']);
$put('robots_meta_contents', ['page_title' => 'Brands', 'page_name' => 'brands', 'page_url' => 'brands', 'index' => 'index']);
foreach (['authorised', 'captured', 'pending'] as $at => $status) {
    $paidLater = $copy('orders', $order, ['customer_id' => $customer, 'order_group_id' => "w-later-{$at}", 'payment_method' => 'tabby', 'payment_status' => $status === 'captured' ? 'paid' : 'unpaid', 'transaction_ref' => "w-later-{$at}", 'order_status' => 'confirmed']);
    $copy('order_details', $line, ['order_id' => $paidLater]);
    $request = (string) Str::uuid();
    $put('payment_requests', ['id' => $request, 'payer_id' => $customer, 'payment_amount' => 70, 'currency_code' => 'SAR', 'payment_method' => 'tabby', 'attribute_id' => $paidLater, 'transaction_id' => "w-later-{$at}", 'is_paid' => $status === 'captured' ? 1 : 0]);
    $put('bnpl_payment_attempts', ['provider' => 'tabby', 'payment_request_id' => $request, 'external_identifier' => "w-later-{$at}", 'provider_reference' => "w-later-{$at}", 'storefront_country' => 'SA', 'requested_amount' => 70, 'requested_currency' => 'SAR', 'authorised_amount' => 70, 'authorised_currency' => 'SAR', 'captured_amount' => $status === 'captured' ? 70 : 0, 'refunded_amount' => 0, 'status' => $status, 'mode' => 'test', 'authorised_at' => now()]);
    echo "order later {$status} {$paidLater}\n";
}
foreach (['created', 'paid', 'paid'] as $at => $status) {
    $attempt = $put('myfatoorah_payment_attempts', ['payment_request_id' => (string) Str::uuid(), 'external_identifier' => "w-mf-{$at}", 'expected_amount' => 70, 'expected_currency' => 'SAR', 'captured_amount' => $status === 'paid' ? 70 : null, 'captured_currency' => 'SAR', 'status' => $status, 'live_slot' => $status === 'paid' ? null : 1, 'mode' => 'test', 'hook_started_at' => $at === 1 ? now()->subHour() : null, 'hook_completed_at' => $at === 2 ? now() : null, 'payment_url' => null]);
    if ($at === 2) {
        $put('myfatoorah_refunds', ['payment_attempt_id' => $attempt, 'external_identifier' => 'w-mf-r', 'amount' => 10, 'currency' => 'SAR', 'status' => 'requested', 'requested_by' => $admin, 'requested_at' => now()]);
    }
}
$put('payment_gateway_accounts', ['storefront_country' => 'KW', 'gateway' => 'myfatoorah', 'environment' => 'test', 'label' => 'World account', 'status' => 'active', 'in_use' => 0, 'connection_facts' => '{}', 'agreed_currencies' => json_encode(['KWD' => ['minimum' => 1, 'maximum' => 500, 'confirmed_by' => 'owner', 'confirmed_on' => now()->toDateString(), 'reference' => 'W']])]);
$put('discount_agreements', ['seller_id' => $seller, 'source' => 'flash_deal', 'reference' => '1', 'terms_hash' => md5('w'), 'terms' => '{}', 'who_pays' => 'shared', 'shop_percent' => 50, 'decision' => 'accepted', 'decided_by_type' => 'seller', 'decided_by_id' => $seller, 'decided_by_name' => 'World', 'decided_through' => 'panel']);
$put('email_templates', (array) (DB::table('email_templates')->select('template_name', 'user_type', 'template_design_name', 'title', 'body')->first() ?? []) + ['storefront_country' => 'KW', 'status' => 1]);
$put('app_carousel_settings', ['images' => json_encode(['world-picture.webp']), 'texts' => '[]', 'show_text' => 1, 'show_carousel' => 1]);
$put('notifications', ['sent_by' => 'admin', 'sent_to' => 'seller', 'title' => 'A new rule', 'description' => 'Read it.', 'status' => 1, 'notification_count' => 1]);
DB::table('products')->where('id', $product->id)->update(['request_status' => 0]);
DB::table('delivery_men')->whereIn('id', $riders)->update(['identity_image' => $worldPicture]);
DB::table('admins')->where('admin_role_id', '!=', 1)->limit(3)->update(['identify_image' => $worldPicture]);
$put('business_pages', ['title' => 'Our story', 'slug' => 'our-story', 'description' => 'World', 'status' => 1, 'default_status' => 0]);
$withdraws = DB::table('withdrawal_methods')->value('id') ?: $put('withdrawal_methods', ['method_name' => 'World bank', 'method_fields' => json_encode([['input_type' => 'string', 'input_name' => 'iban', 'placeholder' => 'IBAN', 'is_required' => 1], ['input_type' => 'string', 'input_name' => 'name', 'placeholder' => 'Name', 'is_required' => 0]]), 'is_default' => 1, 'is_active' => 1]);
foreach ([1, 0] as $isDefault) {
    $put('vendor_withdraw_method_infos', ['user_id' => $seller, 'withdraw_method_id' => $withdraws, 'method_name' => "World way {$isDefault}", 'method_info' => json_encode(['iban' => 'SA00', 'name' => 'World']), 'is_active' => 1, 'is_default' => $isDefault, 'country' => 'SA']);
}
$put('withdraw_requests', ['seller_id' => $seller, 'amount' => 12, 'withdrawal_method_id' => $withdraws, 'withdrawal_method_fields' => json_encode(['iban' => 'SA00', 'name' => 'World']), 'transaction_note' => 'Soon please', 'approved' => 0, 'currency_code' => 'SAR']);
DB::table('stock_clearance_setups')->update(['discount_type' => 'product_wise']);

/* Every component of the theme editor, filled with its own sample, on the shop of one market; a product with shades, one that is sold out. */
$dressed = DB::table('theme_versions')->join('themes', 'themes.id', '=', 'theme_versions.theme_id')->where(['themes.storefront_country' => 'SY', 'theme_versions.status' => 'published'])->value('theme_versions.id');
$samples = $application->make(ComponentSamples::class);
$pairOfThatMarket = DB::table('products')->where(['storefront_country' => 'SY', 'added_by' => 'admin', 'choice_options' => '[]', 'status' => 1])->where('current_stock', '>', 5)->orderBy('id')->limit(2)->pluck('id')->all();
$places = [];
foreach ($application->make(SectionRegistry::class)->types() as $type => $component) {
    foreach (array_unique([$component['pages'][0], in_array('home', $component['pages'], true) ? 'home' : $component['pages'][0]]) as $page) {
        $sample = $samples->section(type: $type, isLong: $type === 'rich_text');
        $extra = match ($type) {
            'rich_text' => ['fold_after' => 40, 'folds' => 40],
            'faq' => ['with_search' => true],
            'video_banner' => ['video' => '/storage/app/public/chatting/world-clip.mp4'],
            'bundle' => ['product_ids' => $pairOfThatMarket],
            'interest_tiles' => ['style' => 'circles', 'arrangement' => 'rail'],
            'content_columns' => ['arrangement' => 'rail'],
            'main_menu' => ['phone_departments' => 'side_and_pictures'],
            default => [],
        };
        $section = $put('theme_sections', ['theme_version_id' => $dressed, 'uuid' => (string) Str::uuid(), 'page' => $page, 'type' => $type, 'sort_order' => 500 + count($places), 'is_visible' => 1, 'settings' => json_encode($extra + $sample['settings'])]);
        foreach ($sample['blocks'] as $at => $block) {
            $put('theme_blocks', ['theme_section_id' => $section, 'type' => $block['type'], 'sort_order' => $at, 'is_visible' => 1, 'settings' => json_encode($block['settings'])]);
        }
        $places[] = "{$page}:{$type}";
    }
}
$look = json_decode((string) DB::table('theme_versions')->where('id', $dressed)->value('settings'), associative: true) ?: [];
$look['experience']['components'] = ['shades' => 'pick', 'sold_out' => 'tell_me', 'page_shades' => 'sheet'] + ($look['experience']['components'] ?? []);
DB::table('theme_versions')->where('id', $dressed)->update(['settings' => json_encode($look)]);
foreach (DB::table('theme_sections')->where(['theme_version_id' => $dressed, 'type' => 'page_core'])->where('page', 'like', 'shop-%')->get(['id', 'settings']) as $core) {
    DB::table('theme_sections')->where('id', $core->id)->update(['settings' => json_encode(['bought_together' => 'pair', 'related_products' => 'compact', 'shopper_may_change_columns' => true] + (json_decode($core->settings, associative: true) ?: []))]);
}
DB::table('theme_sections')->where(['theme_version_id' => $dressed, 'type' => 'main_menu'])->update(['settings->phone_departments' => 'side_and_pictures']);
$put('theme_sections', ['theme_version_id' => $dressed, 'uuid' => (string) Str::uuid(), 'page' => 'footer', 'type' => 'newsletter', 'sort_order' => 900, 'is_visible' => 1, 'settings' => json_encode(['title' => 'World news'])]);
$shades = ['#AA3344', '#33AA44', '#3344AA', '#AAAA33', '#AA33AA', '#33AAAA', '#111111', '#EEEEEE'];
$ofThatMarket = DB::table('products')->where('storefront_country', 'SY')->orderByDesc('id')->limit(40)->get(['id', 'unit_price']);
foreach ($ofThatMarket as $at => $one) {
    $variants = array_map(static fn (string $shade, int $number): array => ['type' => ltrim($shade, '#'), 'price' => (float) $one->unit_price, 'sku' => "W-{$one->id}-{$number}", 'qty' => 5], $shades, array_keys($shades));
    DB::table('products')->where('id', $one->id)->update(match ($at % 4) {
        0 => ['current_stock' => 0, 'variation' => '[]', 'colors' => '[]', 'choice_options' => '[]'],
        1 => ['current_stock' => 0, 'colors' => json_encode($shades), 'variation' => '[]'],
        default => ['current_stock' => 40, 'choice_options' => '[]', 'colors' => json_encode($shades), 'variation' => json_encode($variants)],
    });
}

$region = $put('address_regions', ['country_code' => 'SA', 'code' => 'SA-01', 'name_ar' => 'Riyadh', 'name_en' => 'Riyadh', 'normalized_ar' => 'Riyadh', 'normalized_en' => 'riyadh', 'is_active' => 1, 'source' => 'manual']);
$city = $put('address_cities', ['region_id' => $region, 'name_ar' => 'Riyadh', 'name_en' => 'Riyadh', 'normalized_ar' => 'Riyadh', 'normalized_en' => 'riyadh', 'is_active' => 1, 'source' => 'manual']);
$put('address_cities', ['region_id' => $region, 'name_ar' => 'Al Kharj', 'name_en' => 'Al Kharj', 'normalized_ar' => 'Al Kharj', 'normalized_en' => 'al kharj', 'is_active' => 1, 'source' => 'manual']);
foreach (['approved', 'needs_review'] as $at => $status) {
    $put('provider_city_mappings', ['provider' => 'torod_point', 'address_city_id' => $city + $at, 'external_city_id' => (string) (10 + $at), 'external_region_id' => '1', 'country_code' => 'SA', 'status' => $status, 'method' => 'name', 'approved_slot' => $status === 'approved' ? 1 : null, 'approved_by' => $status === 'approved' ? $admin : null]);
}
$put('provider_product_mappings', ['provider' => 'torod_point', 'product_id' => $ownProduct->id, 'variant_key' => '', 'external_id' => 'T-2', 'external_sku' => 'T-2', 'status' => 'approved', 'country' => 'SA']);
$put('provider_fulfillments', ['reference' => 'PF-W-3', 'order_id' => $order->id, 'provider' => 'torod_point', 'generation' => 3, 'idempotency_key' => 'w-pf-3', 'status' => 'submitted', 'provider_reference' => 'T-3', 'submitted_at' => now(), 'tracking_number' => 'TRK-3', 'payment_mode' => 'prepaid', 'currency' => 'SAR', 'items_total' => 50, 'total_amount' => 50]);
$put('approval_requests', ['reference' => 'APR-W-2', 'workflow' => 'refund', 'subject_type' => 'order', 'subject_id' => $order->id, 'status' => 'pending', 'amount' => 500, 'currency' => 'SAR', 'required_approvals' => 1, 'approvals_count' => 0, 'requested_by_type' => 'admin', 'requested_by' => $admin + 1]);
$costLine = DB::table('operational_cost_invoice_items')->value('id');
$put('operational_cost_entries', ['dedupe_key' => 'w-actual', 'slot_key' => 'w-actual', 'subject_type' => 'order', 'subject_id' => $order->id, 'order_id' => $order->id, 'period_date' => now()->toDateString(), 'cost_component' => 'shipping', 'cost_class' => 'fulfillment', 'state' => 'actual', 'is_effective' => 1, 'amount' => 12, 'currency' => 'SAR', 'source' => 'invoice', 'invoice_item_id' => $costLine]);
$firstInvoice = DB::table('operational_cost_invoices')->value('id');
$approvedInvoice = $put('operational_cost_invoices', $party + ['kind' => 'invoice', 'invoice_number' => 'I-approved', 'invoice_date' => now()->toDateString(), 'subtotal' => 12, 'tax_total' => 0, 'total' => 12, 'status' => 'approved', 'source' => 'manual', 'created_by' => $admin, 'duplicate_of_id' => $firstInvoice]);
$approvedLine = $put('operational_cost_invoice_items', ['invoice_id' => $approvedInvoice, 'line_no' => 1, 'dedupe_key' => 'w-approved', 'description' => 'A parcel', 'cost_component' => 'shipping', 'quantity' => 1, 'unit_price' => 15, 'amount' => 15, 'currency' => 'SAR', 'order_id' => $order->id]);
$put('operational_cost_reconciliations', ['invoice_id' => $approvedInvoice, 'invoice_item_id' => $approvedLine, 'status' => 'open', 'estimated_amount' => 12, 'actual_amount' => 15, 'variance_amount' => 3, 'variance_percent' => 25, 'tolerance_percent' => 5, 'currency' => 'SAR']);
DB::table('external_order_mappings')->where('sales_channel', 'trendyol')->update(['fulfillment_mode' => 'merchant_managed']);
DB::table('external_order_mappings')->where('sales_channel', 'noon')->update(['fulfillment_mode' => 'merchant_managed', 'shipment_link_state' => 'linked', 'tracking_number' => 'TRK-1']);
DB::table('stock_clearance_setups')->where('setup_by', 'vendor')->update(['show_in_homepage_once' => 1, 'duration_start_date' => now()->subDay(), 'duration_end_date' => now()->addMonth()]);

/* The states of a shop: waiting, ready to open, stopped for a while. */
foreach (['qa' => 'paused', 'om' => 'ready'] as $market => $state) {
    $said = json_decode((string) DB::table('business_settings')->where('type', "storefront_lifecycle_{$market}")->value('value'), associative: true) ?: [];
    DB::table('business_settings')->where('type', "storefront_lifecycle_{$market}")->update(['value' => json_encode(['state' => $state, 'reason' => 'A world with every state'] + $said)]);
}
DB::table('business_settings')->where('type', 'storefront_lifecycle_bh')->delete();
$languages = json_decode((string) DB::table('business_settings')->where('type', 'language')->value('value'), associative: true) ?: [];
DB::table('business_settings')->where('type', 'language')->update(['value' => json_encode([...$languages, ['id' => 3, 'name' => 'Bangla', 'direction' => 'ltr', 'code' => 'bd', 'status' => 0, 'default' => false]])]);
DB::table('withdraw_requests')->whereNotNull('delivery_man_id')->whereNull('seller_id')->update(['admin_id' => 0]);
DB::table('products')->whereIn('id', [16001, 16002])->update(['request_status' => 0]);
DB::table('products')->where('added_by', 'seller')->where('product_type', 'physical')->orderBy('id')->limit(3)->update(['is_shipping_cost_updated' => 0, 'temp_shipping_cost' => 9]);
DB::table('external_order_lines')->orderBy('id')->limit(2)->update(['quantity_returned' => 1]);
foreach (['admin' => [null, $ownProduct->id], 'vendor' => [$seller, DB::table('products')->where(['added_by' => 'seller', 'user_id' => $seller, 'status' => 1, 'request_status' => 1, 'product_type' => 'physical'])->value('id')]] as $by => [$whose, $which]) {
    $sale = DB::table('stock_clearance_setups')->where('setup_by', $by)->value('id');
    $put('stock_clearance_products', ['added_by' => $by, 'product_id' => $which, 'setup_id' => $sale, 'user_id' => $whose, 'shop_id' => 0, 'is_active' => 1, 'discount_type' => 'flat', 'discount_amount' => 1]);
}
Illuminate\Support\Facades\File::ensureDirectoryExists($application->storagePath('app/public/sitemap'));
file_put_contents($application->storagePath('app/public/sitemap/world-sitemap.xml'), '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>');

DB::table('business_settings')->updateOrInsert(['type' => 'vendor_can_edit_order'], ['value' => '1']);

/* A code and a link for a new password, still valid tomorrow: `/customer/auth/reset-password?identity=<base64 of the telephone>&token=482913`. */
foreach ([['customer', DB::table('users')->where('id', $customer)->value('phone'), '482913'], ['seller', DB::table('sellers')->where('id', $seller)->value('email'), 'worldresetofaseller']] as [$whose, $identity, $token]) {
    DB::table('password_resets')->insert(['identity' => $identity, 'token' => $token, 'user_type' => $whose, 'created_at' => now()->addDay(), 'updated_at' => now(), 'expires_at' => now()->addWeek()]);
}

$settings = [
    'blog_feature_active_status' => 1, 'map_api_status' => 1, 'refund_day_limit' => 14, 'vendor_review_reply_status' => 1,
    'delivery_syria' => ['status' => 1],
    'download_app_apple_store' => ['status' => 1, 'link' => 'http://127.0.0.1/apple'], 'download_app_google_store' => ['status' => 1, 'link' => 'http://127.0.0.1/google'],
    'features_section_bottom' => [['title' => 'Pick up', 'subtitle' => 'From the shop', 'icon' => ['image_name' => 'world-picture.webp', 'storage' => 'public']]],
    'company_reliability' => [['item' => 'delivery_info', 'title' => 'Fast delivery', 'image' => ['image_name' => 'world-picture.webp', 'storage' => 'public'], 'status' => 1]],
    'social_login' => [['login_medium' => 'google', 'client_id' => 'world', 'client_secret' => 'world', 'status' => 1]],
    'apple_login' => [['login_medium' => 'apple', 'client_id' => 'world', 'client_secret' => '', 'status' => 0, 'team_id' => '', 'key_id' => '', 'service_file' => '', 'redirect_url' => '']],
];
foreach ($settings as $type => $value) {
    DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => is_array($value) ? json_encode($value) : $value] + $stamps);
}

Artisan::call('cache:clear');
foreach ($refused as $table => $why) {
    echo "refused {$table}: {$why}\n";
}
echo 'customer ', $customer, ' ticket ', $ticket, ' order ', $order->id, ' product ', $product->id, PHP_EOL;
