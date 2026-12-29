<?php

namespace Tests\Feature\Security;

use App\Events\ChattingEvent;
use App\Exports\CustomerReviewListExport;
use App\Exports\OrderExport;
use App\Exports\OrderTransactionReportExport;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Illuminate\View\View as RenderedView;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;

/**
 * Every page, sheet, document and form of the vendor's panel that names a customer, through its own route (A2-10).
 *
 * With `gcc.seller.customers_served_only` on, a shop is shown a customer who has an own order in it and a customer it added itself. Everybody
 * else is an id nobody has: no list offers them, no report prints their name when their id is posted, no coupon is made for them and no
 * message reaches them. A chat knows one more way in: whoever wrote to the shop may be answered.
 *
 * The till has its own file ({@see \Tests\Feature\Pos\AShopsTillSellsToItsOwnCustomersTest}) and so has the seller app
 * ({@see SellerCustomerLookupsStayWithTheShopTest}), which also holds the census of every such read.
 */
final class VendorPanelShowsOnlyTheShopsOwnCustomersTest extends VendorPanelTestCase
{
    use AddsTheCustomerColumns;
    use TeachesSqliteTheDateFunctionsOfMysql;
    use TeachesSqliteTheStringFunctionsOfMysql;

    /** Has an own order in this shop. */
    private const OURS = 101;

    /** Was added by this shop and has no order anywhere. */
    private const ADDED = 102;

    /** Has an own order in the shop beside it, and none here. */
    private const THEIRS = 103;

    /** Has no order anywhere. */
    private const NOBODYS = 104;

    private const NO_SUCH_CUSTOMER = 987654;

    private const NAMES = [self::OURS => 'Sara Alharbi', self::ADDED => 'Huda Alqahtani', self::THEIRS => 'Dana Khalil', self::NOBODYS => 'Noura Alotaibi'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->teachSqliteTheStringFunctionsOfMysql();
        $this->createTheTablesOfTheseScreens();
        $this->addTheCustomerColumns();

        foreach (self::NAMES as $id => $name) {
            [$firstName, $lastName] = explode(' ', $name);
            DB::table('users')->insert([
                'id' => $id, 'f_name' => $firstName, 'l_name' => $lastName, 'email' => strtolower($firstName) . '@example.test',
                'phone' => '+966550000' . $id, 'added_by_seller_id' => $id === self::ADDED ? self::SELLER : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->anOrder(id: 1, customerId: self::OURS, sellerId: self::SELLER);
        $this->anOrder(id: 2, customerId: self::THEIRS, sellerId: self::OTHER_SELLER);

        config()->set('gcc.seller.customers_served_only', true);
        $this->signInAs(self::SELLER);
    }

    private function anOrder(int $id, int $customerId, int $sellerId, bool $byAGuest = false): void
    {
        DB::table('orders')->insert([
            'id' => $id, 'customer_id' => $customerId, 'is_guest' => $byAGuest, 'seller_id' => $sellerId, 'seller_is' => 'seller', 'order_amount' => 100,
            'order_status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => 'cash', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createTheTablesOfTheseScreens(): void
    {
        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('image')->nullable();
            $table->string('country_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('coupons', static function (Blueprint $table): void {
            $table->id();
            $table->string('added_by')->default('admin');
            $table->string('coupon_type')->nullable();
            $table->string('coupon_bearer')->default('inhouse');
            $table->bigInteger('seller_id')->nullable();
            $table->bigInteger('customer_id')->nullable();
            $table->string('title')->nullable();
            $table->string('code')->nullable();
            $table->date('start_date')->nullable();
            $table->date('expire_date')->nullable();
            $table->decimal('min_purchase', 40, 20)->default(0);
            $table->decimal('max_discount', 40, 20)->default(0);
            $table->decimal('discount', 40, 20)->default(0);
            $table->string('discount_type')->default('percentage');
            $table->boolean('status')->default(true);
            $table->integer('limit')->nullable();
            $table->timestamps();
        });
        Schema::create('chattings', static function (Blueprint $table): void {
            $table->id();
            foreach (['user_id', 'seller_id', 'admin_id', 'delivery_man_id', 'shop_id'] as $party) {
                $table->unsignedBigInteger($party)->nullable();
            }
            $table->text('message')->nullable();
            $table->json('attachment')->nullable();
            $senders = ['sent_by_customer', 'sent_by_seller', 'sent_by_admin', 'sent_by_delivery_man'];
            foreach ([...$senders, 'seen_by_customer', 'seen_by_seller', 'seen_by_admin'] as $flag) {
                $table->boolean($flag)->nullable();
            }
            $table->string('notification_receiver')->nullable();
            $table->timestamps();
        });

        // What the point of sale page reads, as VendorCouponChatAndPosShopOwnershipTest builds it.
        Schema::table('sellers', static function (Blueprint $table): void {
            $table->string('country_code')->nullable();
        });
        Schema::create('colors', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->timestamps();
        });
        Schema::create('product_stocks', static function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        Cache::put('tax_system_type_vendor_no_vat', [
            'SystemTaxVat' => ['is_active' => 0, 'tax_ids' => [], 'additionalData' => []], 'SystemTaxVatType' => 'order_wise', 'is_included' => 1,
            'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect([]),
        ], 3600);

        // What the report and the order list read beside the orders themselves.
        Schema::table('orders', static function (Blueprint $table): void {
            $table->boolean('checked')->default(false);
            $table->string('currency_code', 8)->nullable();
            $table->decimal('currency_rate', 40, 20)->nullable();
            $table->string('transaction_ref', 30)->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->string('shipping_address')->nullable();
            $table->unsignedBigInteger('billing_address')->nullable();
            $table->bigInteger('shipping_method_id')->default(0);
            $table->decimal('init_order_amount', 40, 20)->default(0);
            $table->decimal('edit_due_amount', 40, 20)->default(0);
            $table->decimal('edit_return_amount', 40, 20)->default(0);
            $table->decimal('discount_amount', 40, 20)->default(0);
            $table->decimal('deliveryman_charge', 40, 20)->default(0);
            $table->decimal('extra_discount', 40, 20)->default(0);
            $table->string('shipping_responsibility')->nullable();
            $table->string('delivery_type')->nullable();
            $table->tinyInteger('edited_status')->default(0);
        });
        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('order_id');
            $table->bigInteger('customer_id')->nullable();
            $table->bigInteger('seller_id');
            $table->string('seller_is')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('order_edit_histories', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->decimal('order_due_amount', 40, 20)->default(0);
            $table->string('order_due_payment_status')->nullable();
            $table->decimal('order_return_amount', 40, 20)->default(0);
            $table->string('order_return_payment_status')->nullable();
            $table->timestamps();
        });
        Schema::create('shipping_methods', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type')->default('admin');
            $table->string('title')->nullable();
            $table->decimal('cost', 40, 20)->default(0);
            $table->string('duration')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->insert([
            ['type' => 'system_default_currency', 'value' => '1'], ['type' => 'currency_model', 'value' => 'single_currency'],
            ['type' => 'decimal_point_settings', 'value' => '2'], ['type' => 'currency_symbol_position', 'value' => 'left'],
        ]);
    }

    // ---- the lists ----

    /** @return array<string, array{string, string}> each page that offers a list of customers, and what it calls the list */
    public static function thePagesThatListCustomers(): array
    {
        return [
            'the till' => ['/vendor/pos', 'customers'],
            'a new coupon' => ['/vendor/coupon/index', 'customers'],
            'the transaction report' => ['/vendor/transaction/order-list', 'customers'],
            'the order list' => ['/vendor/orders/list/all', 'customers'],
            'the reviews' => ['/vendor/reviews/index', 'customers'],
        ];
    }

    #[DataProvider('thePagesThatListCustomers')]
    public function test_a_page_lists_the_customers_of_the_shop_and_no_other(string $page, string $list): void
    {
        $response = $this->get($page)->assertOk();

        $this->assertSame([self::OURS, self::ADDED], $this->customersIn($response->viewData($list)));
        $this->assertNamesNobodyElse((string) $response->getContent());
    }

    #[DataProvider('thePagesThatListCustomers')]
    public function test_a_page_lists_every_customer_with_the_switch_off(string $page, string $list): void
    {
        config()->set('gcc.seller.customers_served_only', false);

        $this->assertSame(array_keys(self::NAMES), $this->customersIn($this->get($page)->assertOk()->viewData($list)));
    }

    /** @return array<string, array{string}> the lists that the panel's own scripts ask for while a name is typed */
    public static function theListsAScriptAsksFor(): array
    {
        return ['the filter of the order list' => ['/vendor/orders/customers'], 'the search of the till and of the reviews' => ['/vendor/customer/list']];
    }

    #[DataProvider('theListsAScriptAsksFor')]
    public function test_a_name_that_is_typed_finds_the_customers_of_the_shop_and_no_other(string $list): void
    {
        $this->assertSame([self::OURS, self::ADDED], $this->customersIn($this->getJson($list)->assertOk()->json()));
        $this->assertSame([self::OURS], $this->customersIn($this->getJson($list . '?searchValue=Sara')->assertOk()->json()));
        $this->assertSame([], $this->customersIn($this->getJson($list . '?searchValue=Dana')->assertOk()->json()));

        config()->set('gcc.seller.customers_served_only', false);
        $this->assertSame(array_keys(self::NAMES), $this->customersIn($this->getJson($list)->assertOk()->json()));
        $this->assertSame([self::THEIRS], $this->customersIn($this->getJson($list . '?searchValue=Dana')->assertOk()->json()));
    }

    /** The till's own search by a whole telephone number stands on the page while the switch is on, and not before. */
    public function test_the_till_offers_the_search_by_a_whole_number_only_while_it_shows_the_shops_own_customers(): void
    {
        $this->assertTrue($this->get('/vendor/pos')->assertOk()->viewData('findsCustomersByNumber'));

        config()->set('gcc.seller.customers_served_only', false);
        $this->assertFalse($this->get('/vendor/pos')->assertOk()->viewData('findsCustomersByNumber'));
    }

    // ---- the coupon forms ----

    /** @return array<string, array{int, bool}> each customer a coupon can be made for, and whether this shop may make it */
    public static function whoACouponMayBeMadeFor(): array
    {
        return [
            'everybody' => [0, true],
            'a customer of the shop' => [self::OURS, true],
            'a customer the shop added' => [self::ADDED, true],
            'a customer of another shop' => [self::THEIRS, false],
            'a customer of nobody' => [self::NOBODYS, false],
            'an id nobody has' => [self::NO_SUCH_CUSTOMER, false],
        ];
    }

    #[DataProvider('whoACouponMayBeMadeFor')]
    public function test_a_new_coupon_names_a_customer_of_the_shop_or_nobody(int $customerId, bool $isMade): void
    {
        $this->from('/vendor/coupon/index')->post('/vendor/coupon/add', $this->aCouponFor($customerId))->assertRedirect('/vendor/coupon/index');

        $this->assertSame([$isMade ? 'success' : 'error'], $this->toastTypes());
        $this->assertSame($isMade ? [$customerId] : [], $this->customersTheCouponsName());
    }

    public function test_with_the_switch_off_a_coupon_is_made_for_whoever_is_posted(): void
    {
        config()->set('gcc.seller.customers_served_only', false);

        $this->from('/vendor/coupon/index')->post('/vendor/coupon/add', $this->aCouponFor(self::THEIRS));

        $this->assertSame([self::THEIRS], $this->customersTheCouponsName());
    }

    /** The shop made it before the switch was on: the form still says who it is for, by a masked name, and saving it again is no new choice. */
    public function test_a_coupon_that_names_a_stranger_already_keeps_them_under_a_masked_name(): void
    {
        $coupon = $this->aStoredCouponFor(self::THEIRS);

        $page = $this->get('/vendor/coupon/update/' . $coupon)->assertOk();
        $offered = collect($page->viewData('customers'));

        $this->assertSame([self::OURS, self::ADDED, self::THEIRS], $this->customersIn($offered));
        $this->assertSame(['id' => self::THEIRS, 'f_name' => 'D***', 'l_name' => 'K***'], $offered->firstWhere('id', self::THEIRS)->getAttributes());
        $this->assertNamesNobodyElse((string) $page->getContent());

        $this->post('/vendor/coupon/update/' . $coupon, $this->aCouponFor(self::THEIRS))->assertRedirect(route('vendor.coupon.index'));
        $this->assertSame([self::THEIRS], $this->customersTheCouponsName());
        $this->assertSame(['success'], $this->toastTypes());
    }

    public function test_a_coupon_is_not_moved_to_a_stranger_by_an_edit(): void
    {
        $coupon = $this->aStoredCouponFor(self::OURS);

        $this->from('/vendor/coupon/update/' . $coupon)->post('/vendor/coupon/update/' . $coupon, $this->aCouponFor(self::NOBODYS))
            ->assertRedirect('/vendor/coupon/update/' . $coupon);

        $this->assertSame(['error'], $this->toastTypes());
        $this->assertSame([self::OURS], $this->customersTheCouponsName());
    }

    /** @return array<string, mixed> what the coupon form posts */
    private function aCouponFor(int $customerId): array
    {
        return [
            'coupon_type' => 'discount_on_purchase', 'title' => 'Ten off', 'code' => 'TEN-OFF', 'customer_id' => $customerId, 'limit' => 1,
            'discount_type' => 'amount', 'discount' => 10, 'min_purchase' => 100, 'max_discount' => 10,
            'start_date' => '2026-01-01', 'expire_date' => '2030-01-01',
        ];
    }

    private function aStoredCouponFor(int $customerId): int
    {
        return DB::table('coupons')->insertGetId([
            'added_by' => 'seller', 'coupon_bearer' => 'seller', 'seller_id' => self::SELLER, 'customer_id' => $customerId,
            'coupon_type' => 'discount_on_purchase', 'title' => 'An older one', 'code' => 'OLDER',
            'start_date' => '2026-01-01', 'expire_date' => '2030-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<int> */
    private function customersTheCouponsName(): array
    {
        return DB::table('coupons')->orderBy('id')->pluck('customer_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    // ---- the documents that are filtered by a customer's id ----

    /** @return array<string, array{string}> each document, by the method below that prints it for one posted customer */
    public static function theDocumentsOfOneCustomer(): array
    {
        return [
            'the sheet of the transaction report' => ['theReportsSheetOf'],
            'the summary of the transaction report' => ['theReportsSummaryOf'],
            'the sheet of the orders' => ['theOrdersSheetOf'],
            'the sheet of the reviews' => ['theReviewsSheetOf'],
        ];
    }

    #[DataProvider('theDocumentsOfOneCustomer')]
    public function test_a_document_names_a_customer_of_the_shop_and_treats_a_stranger_as_an_id_nobody_has(string $document): void
    {
        $this->assertStringContainsString('Sara Alharbi', $this->{$document}(self::OURS));
        $this->assertStringContainsString('Huda Alqahtani', $this->{$document}(self::ADDED));

        $forAnIdNobodyHas = $this->{$document}(self::NO_SUCH_CUSTOMER);
        foreach ([self::THEIRS, self::NOBODYS] as $stranger) {
            $this->assertSame($forAnIdNobodyHas, $this->{$document}($stranger));
            $this->assertNamesNobodyElse($this->{$document}($stranger));
        }
    }

    #[DataProvider('theDocumentsOfOneCustomer')]
    public function test_with_the_switch_off_a_document_names_whoever_is_posted(string $document): void
    {
        config()->set('gcc.seller.customers_served_only', false);

        $this->assertStringContainsString('Dana Khalil', $this->{$document}(self::THEIRS));
    }

    private function theReportsSheetOf(int $customerId): string
    {
        return $this->theSheetOf('/vendor/transaction/order-transaction-export-excel?customer_id=' . $customerId, OrderTransactionReportExport::class);
    }

    private function theOrdersSheetOf(int $customerId): string
    {
        return $this->theSheetOf('/vendor/orders/export-excel/all?customer_id=' . $customerId, OrderExport::class);
    }

    private function theReviewsSheetOf(int $customerId): string
    {
        return $this->theSheetOf('/vendor/reviews/export?customer_id=' . $customerId, CustomerReviewListExport::class);
    }

    private function theReportsSummaryOf(int $customerId): string
    {
        $printed = '';
        View::composer('vendor-views.transaction.order_transaction_summary_report_pdf', static function (RenderedView $view) use (&$printed): void {
            $printed = (string) $view->getData()['customer_info'];
        });

        ob_start();
        $this->get('/vendor/transaction/order-transaction-summary-pdf?customer_id=' . $customerId);
        ob_end_clean();

        return ucwords($printed);
    }

    /** What a route hands to its spreadsheet, printed by the sheet's own template. */
    private function theSheetOf(string $route, string $export): string
    {
        $printed = '';
        Excel::fake();
        $this->get($route)->assertOk();

        Excel::matchByRegex();
        Excel::assertDownloaded('/.+/', static function (object $sheet) use ($export, &$printed): bool {
            $printed = $sheet->view()->render();

            return $sheet instanceof $export;
        });

        return $printed;
    }

    // ---- the order of a guest ----

    /** A guest's order names a guest by number, and that number is also a registered customer's: it is not theirs, and finds nobody. */
    public function test_a_search_of_the_orders_finds_a_customers_own_and_never_a_guests_by_a_name(): void
    {
        $this->anOrder(id: 31, customerId: self::THEIRS, sellerId: self::SELLER, byAGuest: true);

        foreach (['Dana', '+966550000' . self::THEIRS] as $detail) {
            $this->assertSame([], $this->ordersFoundBy($detail), $detail);
            $this->assertStringNotContainsString('31', $this->theOrdersSheetOfASearch($detail), $detail);
        }
        $this->assertSame([1], $this->ordersFoundBy('Sara'));
        $this->assertSame([31], $this->ordersFoundBy('31'), 'the order itself is found, by its own number');

        config()->set('gcc.seller.customers_served_only', false);
        $this->assertSame([31], $this->ordersFoundBy('Dana'), 'the search is as it was while the switch is off');
    }

    /** @return list<int> */
    private function ordersFoundBy(string $typed): array
    {
        $orders = $this->get('/vendor/orders/list/all?' . http_build_query(['searchValue' => $typed]))->assertOk()->viewData('orders');

        return collect($orders->items())->pluck('id')->sort()->values()->all();
    }

    /** The numbers of the orders a search sends to the sheet, which prints them between other figures. */
    private function theOrdersSheetOfASearch(string $typed): string
    {
        $numbers = '';
        Excel::fake();
        $this->get('/vendor/orders/export-excel/all?' . http_build_query(['searchValue' => $typed]))->assertOk();
        Excel::matchByRegex();
        Excel::assertDownloaded('/.+/', static function (OrderExport $sheet) use (&$numbers): bool {
            $numbers = collect($sheet->view()->getData()['data']['orders'])->pluck('id')->implode(',');

            return true;
        });

        return $numbers;
    }

    /** A page a person reads says "guest" of a guest whatever the switch says, as the report beside this document does. */
    #[DataProvider('bothPositionsOfTheSwitch')]
    public function test_the_document_of_a_guests_transaction_names_no_registered_customer(bool $isOn): void
    {
        config()->set('gcc.seller.customers_served_only', $isOn);
        $this->anOrder(id: 31, customerId: self::THEIRS, sellerId: self::SELLER, byAGuest: true);
        foreach ([1 => self::OURS, 31 => self::THEIRS] as $orderId => $customerId) {
            DB::table('order_transactions')->insert([
                'order_id' => $orderId, 'customer_id' => $customerId, 'seller_id' => self::SELLER, 'seller_is' => 'seller', 'status' => 'disburse',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->assertStringContainsString('Sara Alharbi', $this->theDocumentOfOneTransaction(orderId: 1));
        $ofTheGuest = $this->theDocumentOfOneTransaction(orderId: 31);
        $this->assertStringContainsString(translate('guest_customer'), $ofTheGuest);
        $this->assertNamesNobodyElse($ofTheGuest);
    }

    /** @return array<string, array{bool}> */
    public static function bothPositionsOfTheSwitch(): array
    {
        return ['with the switch on' => [true], 'with the switch off' => [false]];
    }

    /** The page the route hands to the maker of the PDF, printed by its own template. */
    private function theDocumentOfOneTransaction(int $orderId): string
    {
        $handed = [];
        View::composer('vendor-views.transaction.order_wise_pdf', static function (RenderedView $view) use (&$handed): void {
            $handed = $view->getData();
        });

        ob_start();
        $this->get('/vendor/transaction/pdf-order-wise-transaction?order_id=' . $orderId);
        ob_end_clean();

        return view('vendor-views.transaction.order_wise_pdf', $handed)->render();
    }

    /** The page of one order keeps the customer's name and picture for its map, out of sight; the page here is a stub, so its source is read. */
    public function test_the_page_of_a_guests_order_keeps_no_registered_customers_name_for_its_map(): void
    {
        $page = (string) file_get_contents(resource_path('views/vendor-views/order/partials/details/_texts.blade.php'));
        preg_match_all('~<span id="customer-(?:name|image)".*?</span>~s', $page, $spans);
        $this->assertCount(2, $spans[0]);
        $customer = User::query()->findOrFail(self::THEIRS);
        $customer->image = 'a-picture.png';

        foreach ([1 => false, 0 => true] as $isGuest => $isNamed) {
            $order = (new Order())->forceFill(['id' => 31, 'is_guest' => $isGuest])->setRelation('customer', $customer);
            $printed = Blade::render(implode('', $spans[0]), ['order' => $order]);

            $this->assertSame($isNamed, str_contains($printed, 'Dana Khalil'));
            $this->assertSame($isNamed, str_contains($printed, 'a-picture.png'));
        }
    }

    // ---- the reviews ----

    /** The reviews' search reads every customer whose name is typed, and answers this shop's own reviews alone. */
    public function test_a_search_of_the_reviews_answers_the_shops_own_reviews_and_nobody_elses(): void
    {
        foreach ([1 => self::OWN_PRODUCT, 2 => self::OTHER_SELLERS_PRODUCT] as $review => $productId) {
            DB::table('reviews')->insert([
                'id' => $review, 'product_id' => $productId, 'customer_id' => self::THEIRS, 'comment' => 'written about it',
                'rating' => 5, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (['Dana', 'written'] as $typed) {
            $reviews = $this->get('/vendor/reviews/index?searchValue=' . $typed)->assertOk()->viewData('reviews');

            $this->assertSame([1], collect($reviews->items())->pluck('id')->all(), $typed);
        }
    }

    // ---- the chat ----

    public function test_a_shop_does_not_open_a_conversation_with_a_stranger(): void
    {
        Event::fake([ChattingEvent::class]);
        $this->aLineBetween(self::NOBODYS, self::SELLER, ['sent_by_seller' => 1, 'seen_by_seller' => 0]);
        $chats = DB::table('chattings')->get()->all();

        foreach ([self::THEIRS, self::NOBODYS, self::NO_SUCH_CUSTOMER] as $stranger) {
            $opened = $this->getJson('/vendor/messages/message?user_id=' . $stranger)->assertNotFound();
            $written = $this->writesTo($stranger)->assertNotFound();

            $this->assertNamesNobodyElse($opened->getContent() . $written->getContent());
        }
        $this->assertEquals($chats, DB::table('chattings')->get()->all(), 'nothing was stored and nothing was marked as read');
        Event::assertNotDispatched(ChattingEvent::class);
    }

    public function test_a_shop_writes_to_its_own_customers_and_answers_whoever_wrote_to_it(): void
    {
        Event::fake([ChattingEvent::class]);
        $this->aLineBetween(self::NOBODYS, self::SELLER, ['sent_by_customer' => 1]);

        foreach ([self::OURS, self::ADDED, self::NOBODYS] as $customerId) {
            $this->writesTo($customerId)->assertOk()->assertJsonPath('userData.name', self::NAMES[$customerId]);
            $this->getJson('/vendor/messages/message?user_id=' . $customerId)->assertOk()->assertJsonPath('userData.name', self::NAMES[$customerId]);
        }

        $this->assertSame(3, DB::table('chattings')->where(['seller_id' => self::SELLER, 'sent_by_seller' => 1])->count());
        Event::assertDispatchedTimes(ChattingEvent::class, 3);
    }

    /** Whoever wrote to the shop next door has asked THAT shop something. */
    public function test_a_line_to_another_shop_opens_nothing_here(): void
    {
        $this->aLineBetween(self::NOBODYS, self::OTHER_SELLER, ['sent_by_customer' => 1]);

        $this->getJson('/vendor/messages/message?user_id=' . self::NOBODYS)->assertNotFound();
        $this->writesTo(self::NOBODYS)->assertNotFound();
    }

    public function test_with_the_switch_off_a_shop_writes_to_whoever_is_posted(): void
    {
        config()->set('gcc.seller.customers_served_only', false);
        Event::fake([ChattingEvent::class]);

        $this->writesTo(self::THEIRS)->assertOk()->assertJsonPath('userData.name', self::NAMES[self::THEIRS]);
        $this->getJson('/vendor/messages/message?user_id=' . self::THEIRS)->assertOk();
    }

    /** The page that lists the conversations opens the newest of them, so a stranger may stand in neither. */
    public function test_the_list_of_conversations_names_only_whom_the_shop_may_write_to(): void
    {
        $this->aLineBetween(self::OURS, self::SELLER, ['sent_by_seller' => 1]);
        $this->aLineBetween(self::THEIRS, self::OTHER_SELLER, ['sent_by_customer' => 1]);
        $this->aLineBetween(self::THEIRS, self::SELLER, ['sent_by_seller' => 1, 'seen_by_seller' => 0]);

        $page = $this->get('/vendor/messages/index/customer')->assertOk();

        $this->assertSame([self::OURS], $page->viewData('allChattingUsers')->pluck('user_id')->all());
        $this->assertSame(self::OURS, $page->viewData('lastChatUser')->id);
        $this->assertNamesNobodyElse((string) $page->getContent());
        $this->assertSame(0, (int) DB::table('chattings')->where(['user_id' => self::THEIRS, 'seller_id' => self::SELLER])->value('seen_by_seller'));

        DB::table('chattings')->where(['user_id' => self::THEIRS, 'seller_id' => self::SELLER])->update(['sent_by_customer' => 1]);
        $this->assertSame([self::THEIRS, self::OURS], $this->whoIsListedOnThePageOfConversations(), 'whoever wrote to the shop is answered');
    }

    public function test_a_shop_whose_conversations_are_all_with_strangers_is_shown_the_empty_page(): void
    {
        $this->aLineBetween(self::THEIRS, self::SELLER, ['sent_by_seller' => 1]);

        $page = $this->get('/vendor/messages/index/customer')->assertOk();

        $this->assertArrayNotHasKey('allChattingUsers', $page->original->getData());
        $this->assertNamesNobodyElse((string) $page->getContent());
    }

    public function test_with_the_switch_off_every_conversation_is_listed(): void
    {
        config()->set('gcc.seller.customers_served_only', false);
        $this->aLineBetween(self::OURS, self::SELLER, ['sent_by_seller' => 1]);
        $this->aLineBetween(self::THEIRS, self::SELLER, ['sent_by_seller' => 1]);

        $this->assertSame([self::THEIRS, self::OURS], $this->whoIsListedOnThePageOfConversations());
    }

    /** @return list<int> the newest first, which is how the page has them */
    private function whoIsListedOnThePageOfConversations(): array
    {
        return $this->get('/vendor/messages/index/customer')->assertOk()->viewData('allChattingUsers')->pluck('user_id')->values()->all();
    }

    private function writesTo(int $customerId): TestResponse
    {
        return $this->postJson('/vendor/messages/message', ['user_id' => $customerId, 'message' => 'Hello']);
    }

    private function aLineBetween(int $customerId, int $sellerId, array $overrides): void
    {
        DB::table('chattings')->insert($overrides + [
            'user_id' => $customerId, 'seller_id' => $sellerId, 'message' => 'A line', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---- what is read back ----

    /** @return list<int> the customers a list offers, without its own words for everybody and for the walk-in */
    private function customersIn(iterable $list): array
    {
        return collect($list)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->filter()->sort()->values()->all();
    }

    private function assertNamesNobodyElse(string $printed): void
    {
        foreach ([self::THEIRS, self::NOBODYS] as $stranger) {
            [$firstName, $lastName] = explode(' ', self::NAMES[$stranger]);
            foreach ([$firstName, $lastName, strtolower($firstName) . '@example.test', '550000' . $stranger] as $detail) {
                $this->assertStringNotContainsString($detail, $printed);
            }
        }
    }
}
