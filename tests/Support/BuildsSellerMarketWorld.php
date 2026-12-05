<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;

/**
 * Two sellers, their orders in several markets and a way to sign in as the owner or a staff member of either, behind the real seller API v3: the
 * route, the token middleware and the permission middleware. The store tables are an INFERRED copy, built from the models and the code that reads
 * them (the installation dump that owns them is not in the repository), so this proves the logic and not the live schema. The one real migration
 * is the one under test: the orders' storefront snapshot (GCC-05 slice 2), which a test may leave out to be a database that has not run it yet.
 *
 * Seller 1 is the caller and seller 2 the other seller. The orders carry what the snapshot writes: a storefront, a currency and a rate, or nothing
 * when the order is older than the snapshot or its lines span two countries. Every amount and every number the answers carry is an integer or a
 * cast float, so an answer is the same on SQLite and on MySQL and a recorded one can be compared as text, but for the rate of the snapshot: a decimal
 * the order model does not cast, which the test that compares writes the short way.
 *
 * Every table is dropped before it is built, so on a real engine the database must be unmistakably a throwaway one. translate() writes a placeholder
 * for a key it does not know into the tracked language files, so they are put back after every test.
 */
trait BuildsSellerMarketWorld
{
    use RestoresLanguageFiles;

    protected const SELLER = 1;

    protected const OTHER_SELLER = 2;

    protected const SELLER_TOKEN = 'seller-a-token-that-is-longer-than-thirty-characters';

    protected const OTHER_SELLER_TOKEN = 'seller-b-token-that-is-longer-than-thirty-characters';

    /** The order of the in-house shop whose seller_id is the same number as seller 1: it is nobody's order but the shop's. */
    protected const IN_HOUSE_ORDER = 301;

    private const SELLER_MARKET_TABLES = [
        'business_settings', 'sellers', 'shops', 'seller_roles', 'seller_staff', 'seller_api_keys', 'users', 'storages', 'orders', 'order_details',
        'shipping_methods', 'delivery_men', 'offline_payments', 'order_delivery_verifications', 'order_edit_histories', 'products', 'colors',
        'currencies',
    ];

    protected function buildSellerMarketWorld(bool $ordersRecordTheirStorefront = true): void
    {
        $this->rememberLanguageFiles();
        $this->refuseToDropTablesOutsideATestDatabase();

        foreach (self::SELLER_MARKET_TABLES as $table) {
            Schema::dropIfExists($table);
        }

        $this->createTheSellerTables();
        $this->createTheOrderTables();

        if ($ordersRecordTheirStorefront) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        }

        $this->seedTheSellersAndTheirOrders();
        $this->useTheStoresOwnCurrency();
        $this->useOrderWiseTax();
    }

    protected function tearDownSellerMarketWorld(): void
    {
        $this->restoreLanguageFiles();
    }

    /** Every market the platform knows, active, so that a test of the filter is not about which storefront is switched on. */
    protected function switchStorefrontsOn(): void
    {
        config(['gcc.storefronts.enabled' => true]);

        foreach (['AE', 'KW', 'QA', 'BH', 'OM'] as $country) {
            config(["gcc.storefronts.countries.{$country}.active" => true]);
        }
    }

    /**
     * The columns the eight order writers of the seller app write, and the two refund columns of an order line.
     *
     * Opt-in rather than part of the world, because the order answers of this world are compared against recorded golden files:
     * a column added to the table appears in the serialised order and moves an answer no test here is about. A strict engine
     * refuses an UPDATE of a column that is not there, so without these every writer answered 500 — and a surface that 500s
     * before it reaches its query proves nothing about whether a market bound holds on it. SQLite reads an unresolvable quoted
     * identifier as a string literal rather than failing, so a missing column also made an assertion about what was stored pass
     * against the column's own name.
     */
    protected function giveOrdersTheColumnsItsWritersWrite(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('delivery_type')->nullable();
            $table->string('delivery_service_name')->nullable();
            $table->string('third_party_delivery_tracking_id')->nullable();
            $table->decimal('deliveryman_charge', 40, 20)->default(0);
            $table->timestamp('deliveryman_assigned_at')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->text('shipping_address_data')->nullable();
            $table->text('billing_address_data')->nullable();
            $table->unsignedBigInteger('shipping_address')->nullable();
            $table->unsignedBigInteger('billing_address')->nullable();
            $table->decimal('discount_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
        });

        Schema::table('order_details', function (Blueprint $table) {
            $table->integer('refund_request')->default(0);               // 2022_02_14_115757: an integer, not a tinyInteger
            $table->string('digital_file_after_sell')->nullable();
        });

        // Whose courier this is. The two reads of one delivery man's orders scope on it, so without it they can reach nothing
        // and a bound over them cannot be told from no bound at all.
        Schema::table('delivery_men', function (Blueprint $table) {
            $table->unsignedBigInteger('seller_id')->nullable();
        });
    }

    /**
     * The rest of the `orders` row, which this endpoint sends whether or not the fixture has the column.
     *
     * `RestAPI/v3/seller/OrderController::list()` answers `$orders->items()` -- bare models, with no API resource and no
     * `select()` in `OrderRepository::getListWhereIn()`, whose ~180 lines end in `->get()` -- and `Order` declares no `$hidden`,
     * no `$appends` and no `$with`. So every column the table HAS reaches the app, and the shape recorded here can only be as
     * wide as this fixture: a column production has and this world does not is absent from the recorded shape AND from the app's
     * `expected_keys.json`, and the two then agree perfectly about a key neither has ever seen.
     *
     * Measured on `Order`: 58 keys declared (`@property` 55, `$fillable` 57, `$casts` 56, `$appends` and `$hidden` both empty),
     * 49 carried by a recorded shape, so 22 declared keys had none. These are those 22, and with them the declared-but-unrecorded
     * set for `Order` is empty.
     *
     * The type on each line is the one the LATEST migration gives production, not the one `$casts` gives: three are money columns
     * that `2026_05_07_000001` widened to DECIMAL(40,20), and `HarnessMoneyColumnsMatchProductionTest` reads the migration.
     *
     * Opt-in and separate from the world's own `Schema::create`, for the reason `giveOrdersTheColumnsItsWritersWrite` is: a column
     * added to this table appears in every serialised order, and the other tests of this world compare their answers against
     * golden files these columns would move.
     */
    protected function giveOrdersTheColumnsTheAnswerCarries(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('coupon_code')->nullable();                      // 2021_09_20_020716
            $table->string('coupon_discount_bearer')->default('inhouse');   // 2022_12_26_231606, with this default
            // The one column with NO migration on `orders` anywhere in this repository, and the installation dump is not in it
            // either. The type is read from the code that writes the column instead: `OrderManager` writes `null`,
            // `'coupon_discount'` (line 1309) and `'discount_on_product'` (line 1684), compares it to `'coupon_discount'` (line
            // 265), and `@property`, `$fillable` and the cast all say string.
            $table->string('discount_type')->nullable();
            $table->string('extra_discount_type')->nullable();              // 2022_01_23_031359
            $table->string('free_delivery_bearer')->nullable();             // 2023_09_03_212200
            $table->string('shipping_responsibility')->nullable();          // 2023_09_23_153314
            $table->string('shipping_type')->nullable();                    // 2022_03_16_070327
            $table->string('tax_type', 100)->nullable();                    // 2025_08_27_213749
            $table->string('tax_model', 100)->nullable();                   // 2025_08_27_213749
            $table->string('cause')->nullable();                            // 2022_10_29_182930
            $table->string('payment_by')->nullable();                       // 2023_02_09_104656
            $table->text('payment_note')->nullable();                       // 2023_02_09_104656
            $table->text('order_note')->nullable();                         // 2022_01_04_100543
            $table->string('bring_change_amount_currency')->nullable();     // 2024_12_31_170955
            // A STRING of 20 with a numeric default, though the cast says boolean: `2022_10_29_182930` declares
            // `string('is_pause', 20)->default(0)`. The fixture states what production has, not what the cast wishes it were.
            $table->string('is_pause', 20)->default(0);
            $table->boolean('checked')->default(0);                         // 2022_02_11_225355
            $table->boolean('is_shipping_free')->default(0);                // 2023_08_26_161214
            // A tinyInteger, though the cast says boolean: 2023_08_26_204653.
            $table->tinyInteger('verification_status')->default(0);
            // `2021_10_11_200850` writes `default(000000)`, which PHP reads as the OCTAL integer 0 -- so production's default is
            // '0' and not six zeros. Stated rather than corrected: a fixture says what production has.
            $table->string('verification_code')->default(0);
            // The three money columns. `2026_05_07_000001` modifies all three to DECIMAL(40,20); the states its `down()` names
            // are (18,12) for `bring_change_amount`, (18,12) for `extra_discount` and (10,2) for `refer_and_earn_discount`.
            $table->decimal('bring_change_amount', 40, 20)->nullable()->default(0);
            $table->decimal('extra_discount', 40, 20)->default(0);
            $table->decimal('refer_and_earn_discount', 40, 20)->default(0);
        });

        // The orders this world already inserted were written before these columns existed, so they hold the column default --
        // and a nullable column's default is `null`, which records a leaf type the app can learn nothing from. The five values
        // production writes to EVERY order are put on them here, so the recorded shape carries their real type.
        DB::table('orders')->update($this->theColumnsEveryRealOrderCarries());
    }

    /**
     * The 21 columns of `users` the seller's own order answers carry, which this world did not declare.
     *
     * The same hole as the shop, the product and the order, one relation further out. `v3/seller/OrderController::list()`
     * eager-loads `'customer'` (line 133) with no closure and no `select()`, and `Order::customer()` is a plain
     * `belongsTo(User::class)`, so the nested `customer` object is the whole `users` row less `User::$hidden`. This world
     * declared FIVE of its columns -- `f_name`, `l_name`, `email`, `phone` and the timestamps -- and `User` declares
     * twenty-eight that are not hidden, so 21 keys the seller app is sent were in neither direction of the K-V1.3 contract.
     *
     * Opt-in, and separate from the table in `buildSellerMarketWorld()`, for the reason `giveOrdersTheColumnsTheAnswerCarries`
     * gives: a column added to `users` appears in every serialised order of this world, and the other tests here compare
     * their answers against golden files it would move.
     *
     * WHAT `User::$hidden` ALREADY STOPS, and it is worth reading before adding to this list: `password`,
     * `remember_token`, `temporary_token`, `cm_firebase_token`, `cm_firebase_token_web`, `payment_card_last_four`,
     * `payment_card_brand` and `payment_card_fawry_token` are hidden, with a comment on that property naming this very
     * answer as the reason. So the keys below are what remains after somebody has already drawn that line once. Two of
     * them are worth the owner's eye and are in the decision register rather than changed here: `wallet_balance` and
     * `loyalty_point` put a customer's balance in front of every seller who has one of their orders.
     */
    protected function giveUsersTheColumnsTheAnswerCarries(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Laravel's own `create_users_table` columns, which no later migration touches and the installation dump carries.
            // `name` is written on EVERY registration -- `PassportAuthController` line 54 sets it to "f_name l_name" -- and is
            // typed `string` by `@property`, `$fillable` and the cast alike.
            $table->string('name')->nullable();
            $table->timestamp('email_verified_at')->nullable();

            // The seven address columns and the avatar, which no migration on `users` declares anywhere in this repository.
            // The installation dump is not in it either, so these are typed from `@property` and `$casts`, which agree on
            // `string` for all eight. That is the same evidence the products increment used for its dump-only columns.
            $table->string('image')->nullable();
            $table->string('street_address')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('zip')->nullable();
            $table->string('house_no')->nullable();
            $table->string('apartment_no')->nullable();

            $table->boolean('is_active')->default(1);               // 2021_06_29_212549, with this default
            $table->boolean('is_phone_verified')->default(0);       // 2021_09_13_165535
            $table->boolean('is_email_verified')->default(0);       // 2021_10_07_185416
            $table->string('login_medium')->nullable();             // 2021_09_08_211832
            $table->string('social_id')->nullable();                // 2021_09_08_211832
            $table->string('referral_code')->nullable();            // 2023_06_05_115153
            $table->integer('referred_by')->nullable();             // 2023_06_05_115153: an integer, not an unsignedBigInteger
            // The three columns `2023_05_21_111300` adds together, for the temporary block after repeated failed sign-ins.
            // `login_hit_count` is a tinyInteger, so production stops counting at 127.
            $table->tinyInteger('login_hit_count')->default(0);
            $table->boolean('is_temp_blocked')->default(0);
            $table->timestamp('temp_block_time')->nullable();
            // The customer's money. `2022_05_12_104511` adds both as `float`; `2025_07_13_021823` makes `wallet_balance`
            // DECIMAL(18,12) and `2025_04_16_154104` makes `loyalty_point` DECIMAL(18,4); `2026_05_07_000001` makes both
            // DECIMAL(40,20), nullable, `wallet_balance` defaulting to NULL and `loyalty_point` to '0.0000'.
            $table->decimal('wallet_balance', 40, 20)->nullable();
            $table->decimal('loyalty_point', 40, 20)->nullable()->default(0);
        });

        // The customers this world inserted were written before these columns existed, so each holds the column default, and a
        // nullable column's default is `null` -- a leaf type the app can learn nothing from. The two that EVERY registration
        // writes are put on them here. The rest are left as an ordinary customer has them: an account that has not filled in
        // an address, has not signed in through a social provider, has not verified its email and has never been blocked.
        DB::table('users')->update(['name' => 'Customer One', 'referral_code' => 'REFCODE1']);
    }

    /** @param array<string, mixed> $data */
    /** @param array<string, string> $headers what the caller's build sends beside its token, such as the market it names. */
    protected function sellerApi(string $method, string $uri, array $data = [], string $token = self::SELLER_TOKEN, array $headers = []): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'] + $headers)
            ->json($method, '/api/v3/seller/' . $uri, $data);
    }

    /**
     * The same call against the LEGACY seller API (v2), which the current seller app no longer uses and the backend still serves.
     *
     * Its own version of the token check lives inside each controller rather than in middleware, so a caller reaches it with the same
     * bearer token and nothing else. Kept beside `sellerApi()` so that one test can ask both and compare the answers.
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    protected function legacySellerApi(string $method, string $uri, array $data = [], string $token = self::SELLER_TOKEN, array $headers = []): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'] + $headers)
            ->json($method, '/api/v2/seller/' . $uri, $data);
    }

    /** @param list<string> $permissions */
    protected function insertRole(int $sellerId, string $name, array $permissions, string $status = 'active'): int
    {
        return DB::table('seller_roles')->insertGetId([
            'seller_id' => $sellerId, 'name' => $name, 'permissions' => json_encode($permissions), 'status' => $status,
            'created_at' => '2026-11-01 09:00:00', 'updated_at' => '2026-11-01 09:00:00',
        ]);
    }

    protected function insertStaff(int $sellerId, ?int $roleId, string $token, string $status = 'active'): int
    {
        return DB::table('seller_staff')->insertGetId([
            'seller_id' => $sellerId, 'seller_role_id' => $roleId, 'name' => 'Staff member', 'email' => 'staff-' . substr(sha1($token), 0, 8) . '@example.test',
            'password' => 'not-a-real-hash', 'auth_token' => $token, 'status' => $status,
            'created_at' => '2026-11-01 09:00:00', 'updated_at' => '2026-11-01 09:00:00',
        ]);
    }

    /**
     * One order of a seller with one line. The storefront, currency and rate are what the snapshot wrote, and are left out of the row when the
     * orders migration has not run: the column is not there to hold them.
     */
    protected function insertSellerMarketOrder(int $id, int $sellerId, ?string $country, ?string $currency, string $sellerIs = 'seller'): void
    {
        $recorded = Schema::hasColumn('orders', 'storefront_country')
            ? ['storefront_country' => $country, 'currency_code' => $currency, 'currency_rate' => $country === null || $currency === null ? null : 1]
            : [];

        DB::table('orders')->insert([
            'id' => $id, 'customer_id' => 1, 'is_guest' => 0, 'customer_type' => 'customer', 'order_status' => 'pending', 'payment_status' => 'unpaid',
            'payment_method' => 'cash_on_delivery', 'transaction_ref' => 'ref-' . $id, 'order_group_id' => 'group-' . $id, 'order_type' => 'default_type',
            'order_amount' => 100 + $id, 'init_order_amount' => 100 + $id, 'paid_amount' => 0, 'total_tax_amount' => 15, 'shipping_cost' => 10,
            'seller_id' => $sellerId, 'seller_is' => $sellerIs, 'edited_status' => 0, 'edit_due_amount' => 0, 'edit_return_amount' => 0,
            'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
        ] + $recorded + $this->theColumnsEveryRealOrderCarries());

        $this->insertSellerMarketOrderLine(orderId: $id, sellerId: $sellerId);
    }

    /** The line of an order, with nothing else: a test may leave it without its order, as a deleted order leaves its lines. */
    /**
     * The five of `giveOrdersTheColumnsTheAnswerCarries`'s columns that `OrderManager::handleOrderData` writes on EVERY order,
     * so that the recorded shape carries their real leaf type rather than `null`. Values are fixture values; types are not.
     * Read by `giveOrdersTheColumnsTheAnswerCarries` for the rows this world inserted before the columns existed, and by
     * `insertSellerMarketOrder` for any inserted after, so that one list serves both and neither can drift from the other.
     *
     * The other seventeen are left to their column default or to null, and each is null on an ordinary order for a reason:
     * `coupon_code` and `discount_type` need a coupon (driven by the coupon world, not here); `payment_by` and `payment_note`
     * are written only by an offline payment; `bring_change_amount_currency` only when a cash-on-delivery customer says what
     * they will bring; `order_note` is the customer's and optional; `cause` is written only when an order is paused;
     * `extra_discount_type` and `free_delivery_bearer` only by a free-delivery promotion. `is_pause`, `checked`,
     * `is_shipping_free`, `verification_status`, `coupon_discount_bearer`, `bring_change_amount`, `extra_discount` and
     * `refer_and_earn_discount` take their column default, which is what an ordinary order has.
     *
     * `verification_code` is here because production writes `random_int(100000, 999999)` to it on every order
     * (`OrderManager::handleOrderData`), and this endpoint therefore SENDS THE ORDER'S DELIVERY VERIFICATION CODE TO THE SELLER
     * APP. That is existing behaviour, not a change made here; it is recorded so it is visible, and it is written down as a
     * question for the owner rather than altered. The shape files hold key paths and leaf types only, never a value, so no code
     * reaches a recorded file.
     *
     * @return array<string, string>
     */
    private function theColumnsEveryRealOrderCarries(): array
    {
        return Schema::hasColumn('orders', 'verification_code') ? [
            'verification_code' => '123456',
            'tax_type' => 'percent',
            'tax_model' => 'exclude',
            'shipping_responsibility' => 'inhouse_shipping',
            'shipping_type' => 'order_wise',
        ] : [];
    }

    protected function insertSellerMarketOrderLine(int $orderId, int $sellerId): void
    {
        DB::table('order_details')->insert([
            'order_id' => $orderId, 'product_id' => 500 + $orderId, 'seller_id' => $sellerId, 'qty' => 1, 'price' => 100, 'discount' => 0, 'tax' => 15,
            'tax_model' => 'exclude', 'delivery_status' => 'pending', 'payment_status' => 'unpaid', 'is_stock_decreased' => 0, 'variation' => '[]',
            'product_details' => json_encode(['id' => 500 + $orderId, 'name' => 'Product ' . $orderId, 'unit_price' => 100, 'current_stock' => 5, 'variation' => '[]']),
            'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
        ]);
    }

    /**
     * The store's own money, which every install has and which the ledger and the reports read an unlabelled figure as.
     *
     * Without it `baseCurrency()` is null, and a figure that names no currency cannot be told apart from one that names the
     * store's — so a report of orders from before the storefront snapshot would withhold a total that was always right. The
     * default market is Saudi Arabia, so the store's money is the riyal.
     */
    protected function useTheStoresOwnCurrency(string $code = 'SAR'): void
    {
        DB::table('currencies')->insert([
            'id' => 1, 'name' => 'Saudi Riyal', 'symbol' => 'SR', 'code' => $code, 'exchange_rate' => 1, 'status' => 1,
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);

        DB::table('business_settings')->insert([
            'type' => 'system_default_currency', 'value' => '1',
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);

        Cache::forget('system_default_currency');
    }

    /** The order detail asks which tax system the store runs on; the answer is given here instead of building the tax module's tables. */
    private function useOrderWiseTax(): void
    {
        Cache::put('tax_system_type_vendor_with_vat', [
            'SystemTaxVat' => null, 'SystemTaxVatType' => 'order_wise', 'is_included' => 0, 'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect([]),
        ], 3600);
    }

    private function seedTheSellersAndTheirOrders(): void
    {
        foreach ([self::SELLER => self::SELLER_TOKEN, self::OTHER_SELLER => self::OTHER_SELLER_TOKEN] as $id => $token) {
            DB::table('sellers')->insert([
                'id' => $id, 'f_name' => 'Seller ' . $id, 'l_name' => 'Test', 'status' => 'approved', 'auth_token' => $token,
                'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
            ]);
        }

        DB::table('users')->insert(['id' => 1, 'f_name' => 'Customer', 'l_name' => 'One', 'email' => 'customer-one@example.test']);

        // Each shop its own row: the export sheets print the store's name in their header, so a seller without one cannot export.
        foreach ([self::SELLER, self::OTHER_SELLER] as $id) {
            DB::table('shops')->insert([
                'id' => $id, 'seller_id' => $id, 'author_type' => 'vendor', 'name' => 'Shop ' . $id,
                'slug' => 'shop-' . $id,
                'address' => $id . ' Market Street',
                'contact' => '+9665000000' . $id,
                'tax_identification_number' => 'TIN-' . $id,
                'tin_expire_date' => '2027-01-31',
                'vacation_duration_type' => 'custom',
                // Deliberately left unset, and each for its own reason rather than out of laziness:
                //   image, banner, bottom_banner, offer_banner, tin_certificate -- each feeds a `*_full_url` append through
                //     `StorageTrait::storageLink()`, so giving one a filename rewrites an already-recorded sub-shape. Pinning what
                //     those answer for a shop that HAS an image is worth doing and is its own change, named rather than smuggled in.
                //   setup_guide, setup_guide_app -- cast to `array`. A value here would record invented keys as though the server
                //     promised them; a shop with no setup guide is both the honest and the common case.
                //   vacation_start_date, vacation_end_date, vacation_note -- the shop is open (`vacation_status` 0), and dates on an
                //     open shop are a state production does not mean, which could move a seller answer no test here is about.
                'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
            ]);
        }

        // Seller 1: one order of each kind of record the snapshot can leave, and a second default-storefront order with no currency.
        $this->insertSellerMarketOrder(id: 101, sellerId: self::SELLER, country: 'SA', currency: 'SAR');
        $this->insertSellerMarketOrder(id: 102, sellerId: self::SELLER, country: 'AE', currency: 'AED');
        $this->insertSellerMarketOrder(id: 103, sellerId: self::SELLER, country: 'KW', currency: 'KWD');
        $this->insertSellerMarketOrder(id: 104, sellerId: self::SELLER, country: null, currency: null);
        $this->insertSellerMarketOrder(id: 105, sellerId: self::SELLER, country: 'SA', currency: null);
        // Seller 2, who also has an order with no record, and the shop's own order that shares seller 1's id.
        $this->insertSellerMarketOrder(id: 201, sellerId: self::OTHER_SELLER, country: 'AE', currency: 'AED');
        $this->insertSellerMarketOrder(id: 202, sellerId: self::OTHER_SELLER, country: 'SA', currency: 'SAR');
        $this->insertSellerMarketOrder(id: 203, sellerId: self::OTHER_SELLER, country: null, currency: null);
        $this->insertSellerMarketOrder(id: self::IN_HOUSE_ORDER, sellerId: self::SELLER, country: 'SA', currency: 'SAR', sellerIs: 'admin');
    }

    private function createTheSellerTables(): void
    {
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('status')->default('approved');
            $table->text('auth_token')->nullable();
            // The tax number an invoice prints and the shelf level the stock screens read. A strict engine refuses a SELECT of a
            // column that is not there, so leaving them out made the invoice and the stock report 500 on MySQL and MariaDB while
            // they answered on SQLite — the engine, not the code, was the difference.
            $table->string('gst')->nullable();
            $table->integer('stock_limit')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        // EVERY COLUMN THE SELLER APP IS SENT, because `SellerController::shop_info()` answers `response()->json($shop)` -- the whole
        // model, with no API resource, no `select()` and no `$hidden` or `$visible` on `App\Models\Shop`. So each column here is a key
        // in a contract another repository reads, and a column missing here is a key the contract cannot notice changing: exactly what
        // criterion K-V1.3 exists to prevent. Four more recorded answers nest this same object (product-list, pos-product-list,
        // refund-list, refund-single-item).
        //
        // The list is the repository's own evidence, not a guess: `Shop::$fillable` and the `@property` docblock above it, checked
        // against every migration that touches the table. `address`, `contact` and `image` come from the installation dump rather than
        // a migration -- the migrations only reach them through `after('image')` -- and the dump is NOT in this repository, so a column
        // that is in neither the dump's migrations nor the model is still not here. That residue is the one thing this cannot close.
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('author_type')->default('vendor');
            $table->string('name')->nullable();
            // `default('en')` is not a transcription slip: 2024_01_14_192546 really declares the shop slug that way. Mirrored
            // rather than corrected, because this fixture's job is to be production, not to be sensible.
            $table->string('slug')->default('en');
            $table->string('address')->nullable();
            $table->string('contact')->nullable();
            $table->string('image')->nullable();
            $table->string('image_storage_type', 10)->default('public')->nullable();
            // `banner` is the one column production declares NOT NULL with no default of its own (2021_08_07_210808 adds a bare
            // `string('banner')`), which on a non-strict server becomes NOT NULL DEFAULT ''. The default is written out here so that
            // the fixture keeps production's nullability instead of quietly relaxing it, and so an insert may still omit it.
            $table->string('banner')->default('');
            $table->string('banner_storage_type', 10)->default('public')->nullable();
            $table->string('bottom_banner')->nullable();
            $table->string('bottom_banner_storage_type', 10)->default('public')->nullable();
            $table->string('offer_banner')->nullable();
            $table->string('offer_banner_storage_type', 10)->default('public')->nullable();
            $table->json('setup_guide')->nullable();
            $table->json('setup_guide_app')->nullable();
            $table->string('tax_identification_number')->nullable();
            $table->date('tin_expire_date')->nullable();
            $table->string('tin_certificate')->nullable();
            $table->string('tin_certificate_storage_type')->default('public')->nullable();
            $table->string('vacation_duration_type')->nullable();
            $table->dateTime('vacation_start_date')->nullable();
            $table->dateTime('vacation_end_date')->nullable();
            $table->string('vacation_note', 255)->nullable();
            $table->tinyInteger('vacation_status')->default(0);
            $table->tinyInteger('temporary_close')->default(0);
            $table->timestamps();
        });

        Schema::create('seller_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('name');
            $table->text('permissions')->nullable();
            $table->string('status')->default('active');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_staff', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('seller_role_id')->nullable();
            $table->string('name');
            $table->string('email');
            $table->string('password')->nullable();
            $table->string('auth_token')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seller_api_keys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('created_by_staff_id')->nullable();
            $table->string('name');
            $table->string('prefix', 12);
            $table->string('token_hash');
            $table->text('scopes')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    /** The orders and what the order list and the order detail of the seller app read around them. */
    private function createTheOrderTables(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('storages', function (Blueprint $table) {
            $table->id();
            $table->string('data_type');
            $table->string('data_id', 100)->index();
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->boolean('is_guest')->default(false);
            $table->string('customer_type')->nullable();
            $table->string('order_status')->default('pending');
            $table->string('payment_status')->default('unpaid');
            $table->string('payment_method')->nullable();
            $table->string('transaction_ref')->nullable();
            $table->string('order_group_id')->nullable();
            $table->string('order_type')->default('default_type');
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('init_order_amount', 40, 20)->default(0);
            $table->decimal('paid_amount', 40, 20)->default(0);
            $table->decimal('total_tax_amount', 40, 20)->default(0);
            $table->decimal('shipping_cost', 40, 20)->default(0);
            $table->unsignedBigInteger('shipping_method_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->default('admin');
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->tinyInteger('edited_status')->default(0);
            $table->decimal('edit_due_amount', 40, 20)->default(0);
            $table->decimal('edit_return_amount', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->longText('product_details')->nullable();
            $table->integer('qty')->default(1);
            $table->decimal('price', 40, 20)->default(0);
            $table->decimal('discount', 40, 20)->default(0);
            $table->decimal('tax', 40, 20)->default(0);
            $table->string('tax_model')->nullable();
            $table->string('variant')->nullable();
            $table->longText('variation')->nullable();
            $table->string('delivery_status')->default('pending');
            $table->string('payment_status')->default('unpaid');
            $table->boolean('is_stock_decreased')->default(false);
            $table->timestamps();
        });

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->timestamps();
        });

        Schema::create('delivery_men', function (Blueprint $table) {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->timestamps();
        });

        Schema::create('offline_payments', function (Blueprint $table) {
            $table->id();
            $table->integer('order_id');
            $table->json('payment_info')->nullable();
            $table->timestamps();
        });

        Schema::create('order_delivery_verifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->text('image')->nullable();
            $table->timestamps();
        });

        Schema::create('order_edit_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->decimal('order_due_amount', 40, 20)->default(0);
            $table->string('order_due_payment_status')->nullable();
            $table->decimal('order_return_amount', 40, 20)->default(0);
            $table->string('order_return_payment_status')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code')->nullable();
            $table->string('exchange_rate')->default(1);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('colors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->timestamps();
        });
    }

    /**
     * The same rule the other schema builders apply before they drop tables: a real engine keeps its tables between tests, so a database whose
     * name does not say "test", or an environment that is not "testing", is refused before anything is dropped.
     */
    private function refuseToDropTablesOutsideATestDatabase(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() === 'sqlite') {
            return;
        }

        $database = (string) $connection->getDatabaseName();
        if (!app()->environment('testing') || !preg_match('/(^|_)test(s|ing)?($|_)/i', $database)) {
            throw new RuntimeException("Refusing to drop the seller tables of '{$database}': the test database name must contain 'test' and APP_ENV must be 'testing'.");
        }
    }
}
