<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * A shop, and a guest of its mobile app who owns everything a guest can own: a cart and the courier chosen for it, a saved address, a paid
 * order with a digital line and the code that was sent for it, an edited order with an amount due, and a push token.
 *
 * The guest comes from the route an app asks, so its id and its secret are the ones the shop issues. For a test case that extends
 * ApiAddressTestCase; the tables are the shared worlds' and the shipped migrations'.
 */
trait BuildsAGuestOfTheApp
{
    use BuildsGuestUsersTable;
    use BuildsLedgerTables;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsWhatOrderAnswersRead;

    /** Below the thousand the shop draws its codes from, so that a new code is never this one by chance. */
    protected const ONE_TIME_CODE = '0821';

    /** What every order of the guest has in common. The address is a copy on the order, as the shop keeps it. */
    private const ORDER_OF_A_GUEST = [
        'is_guest' => 1, 'customer_type' => 'customer', 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery', 'seller_id' => 1,
        'seller_is' => 'admin', 'discount_amount' => 0, 'verification_code' => '100200',
        'shipping_address_data' => '{"contact_person_name":"Sara Alharbi","phone":"0551234567","email":"guest@example.test"}',
    ];

    private const DIGITAL_PRODUCT = [
        'id' => 9, 'name' => 'Guide', 'product_type' => 'digital', 'digital_product_type' => 'ready_product', 'digital_file_ready' => 'guide.pdf',
    ];

    protected function buildTheShopOfAGuest(): void
    {
        $this->buildStorefrontCartWorld();
        $this->seedTwoCountries();
        $this->addWhatTheOrderAnswersRead();
        $this->createGuestUsersTable();
        $this->createWalletAndLoyaltyLedgers();
        $this->addWhatAnEditedOrderAndADigitalLineRead();
        $this->sellACourierAGuideAndASecondProduct();
        $this->configureTheShopOfAGuest();
        $this->letTheThemesTemplatesBeFound();
    }

    /**
     * A new guest of the app, from the route the app asks.
     *
     * @return array{id: int, secret: string|null}
     */
    protected function aNewGuest(bool $keepsASecret = true): array
    {
        $answer = $this->getJson('/api/v1/get-guest-id' . ($keepsASecret ? '?keeps_a_secret=1' : ''))->assertOk()->json();

        return ['id' => (int) $answer['guest_id'], 'secret' => $answer['guest_secret'] ?? null];
    }

    /**
     * Everything a guest can own, for this one.
     *
     * @return array{line: int, group: string, address: int, order: int, guide: int, edited: int}
     */
    protected function giveTheGuestWhatAGuestCanOwn(int $guestId): array
    {
        $now = ['created_at' => now()->subHour(), 'updated_at' => now()->subHour()];
        $group = 'guest-of-' . $guestId;
        $line = DB::table('carts')->insertGetId($now + [
            'customer_id' => $guestId, 'is_guest' => 1, 'cart_group_id' => $group, 'product_id' => 1, 'product_type' => 'physical', 'variant' => '',
            'choices' => '[]', 'variations' => '[]', 'quantity' => 2, 'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1,
        ]);
        DB::table('cart_shippings')->insert($now + ['cart_group_id' => $group, 'shipping_method_id' => 1, 'shipping_cost' => 25]);
        $address = $this->makeLegacyAddress($guestId, isGuest: true, overrides: ['email' => 'guest@example.test']);

        $order = DB::table('orders')->insertGetId($now + self::ORDER_OF_A_GUEST + [
            'customer_id' => $guestId, 'order_amount' => 120, 'payment_status' => 'paid',
        ]);
        $guide = DB::table('order_details')->insertGetId($now + [
            'order_id' => $order, 'product_id' => self::DIGITAL_PRODUCT['id'], 'seller_id' => 1, 'qty' => 1, 'price' => 120, 'variation' => '[]',
            'payment_status' => 'paid', 'product_details' => json_encode(self::DIGITAL_PRODUCT),
        ]);
        DB::table('digital_product_otp_verifications')->insert($now + [
            'order_details_id' => (string) $guide, 'identity' => 'guest@example.test', 'token' => self::ONE_TIME_CODE,
        ]);

        $edited = DB::table('orders')->insertGetId($now + self::ORDER_OF_A_GUEST + [
            'customer_id' => $guestId, 'order_amount' => 250, 'edited_status' => 1, 'edit_due_amount' => 50,
        ]);
        DB::table('order_edit_histories')->insert($now + [
            'u_id' => (string) Str::uuid(), 'order_id' => $edited, 'order_amount' => 250, 'order_due_amount' => 50,
            'order_due_payment_status' => 'unpaid',
        ]);

        DB::table('guest_users')->where('id', $guestId)->update(['fcm_token' => 'the-phone-of-the-guest']);

        return ['line' => $line, 'group' => $group, 'address' => $address->id, 'order' => $order, 'guide' => $guide, 'edited' => $edited];
    }

    protected function setTheShopsSetting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        clearWebConfigCacheKeys();
    }

    protected function removeTheFilesOfTheShop(): void
    {
        (new Filesystem())->deleteDirectory(storage_path('framework/testing/disks/public'));
    }

    /** The shipped migrations of what an edited order and a digital line are read from, in place of the subset the shared world declares. */
    private function addWhatAnEditedOrderAndADigitalLineRead(): void
    {
        Schema::drop('order_edit_histories');
        Schema::dropColumns('orders', ['init_order_amount']);
        $shipped = [
            '2026_01_11_211839_create_order_edit_histories_table', '2026_01_13_165849_add_edited_status_to_orders_table',
            '2026_01_20_152719_add_edit_amounts_to_orders_table',
        ];
        foreach ($shipped as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        if (!class_exists(\CreateDigitalProductOtpVerificationsTable::class, false)) {
            require database_path('migrations/2023_09_25_152733_create_digital_product_otp_verifications_table.php');
        }
        (new \CreateDigitalProductOtpVerificationsTable())->up();

        // In the installed SQL dump rather than in a migration, so every world that needs it builds it: the SMS gateways are read from it.
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }

    private function sellACourierAGuideAndASecondProduct(): void
    {
        $sold = self::IN_HOUSE_PRODUCT_COLUMNS + ['storefront_country' => 'SA'];
        $physical = ['product_type' => 'physical', 'digital_product_type' => null, 'digital_file_ready' => null];
        DB::table('products')->insert($sold + $physical + [
            'id' => 7, 'name' => 'Vitamin C', 'slug' => 'vitamin-c', 'unit_price' => 40, 'current_stock' => 10,
        ]);
        DB::table('products')->insert($sold + self::DIGITAL_PRODUCT + ['slug' => 'guide', 'unit_price' => 120, 'current_stock' => 0]);
        foreach ([1 => 25, 2 => 40] as $id => $cost) {
            DB::table('shipping_methods')->insert([
                'id' => $id, 'creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Courier ' . $id, 'cost' => $cost,
                'duration' => '2 days', 'status' => 1,
            ]);
        }
        DB::table('offline_payment_methods')->insert([
            'id' => 1, 'method_name' => 'Bank transfer', 'status' => 1,
            'method_informations' => json_encode([
                ['customer_input' => 'transaction_number', 'customer_placeholder' => 'Number', 'is_required' => 1],
            ]),
        ]);

        Storage::fake('public');
        Storage::disk('public')->put('product/digital-product/' . self::DIGITAL_PRODUCT['digital_file_ready'], 'the guide');
    }

    private function configureTheShopOfAGuest(): void
    {
        $settings = [
            'company_name' => 'Lavkoo', 'company_phone' => '920000000', 'company_email' => 'shop@example.test',
            'company_web_logo' => '{"image_name":"logo.png","storage":"public"}', 'shipping_method' => 'inhouse_shipping',
            'cash_on_delivery' => '{"status":1}', 'offline_payment' => '{"status":1}', 'wallet_status' => '1',
            'invoice_settings' => '{"terms_and_condition":"","business_identity":"","business_identity_value":""}',
        ];
        array_walk($settings, fn (string $value, string $type) => $this->setTheShopsSetting($type, $value));
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'pending_amount' => 0]);
    }

    /** The invoice is a template of the shop's theme, whose file names the theme provider defines on an installed shop. */
    private function letTheThemesTemplatesBeFound(): void
    {
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::addLocation(resource_path('themes/default'));
    }
}
