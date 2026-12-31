<?php

namespace Tests\Feature\Security;

use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\MethodStatements;
use Tests\TestCase;

/**
 * An order a GUEST placed names no registered customer to the shop that reads it (A2-10).
 *
 * `orders.customer_id` holds a number of `guest_users` in a guest's order and a number of `users` in every other, and both tables count
 * from 1. The relation that joins the column to `users` therefore finds a registered customer for a guest's order as well: somebody who
 * never bought from this shop, with their name, telephone number and e-mail address. The guest is named by the address of the order.
 *
 * The answers of the two seller APIs and the search follow `gcc.seller.customers_served_only` and are as they were while it is off. The
 * pages of the Seller Center are read by a person, and say of a guest what they say of a sale without a customer whatever the switch says.
 * The vendor panel's own pages and documents are {@see VendorPanelShowsOnlyTheShopsOwnCustomersTest}.
 */
final class AGuestsOrderNamesNoRegisteredCustomerToASellerTest extends TestCase
{
    use BuildsSellerMarketWorld;

    /** The shop's own customer, who placed every order of this world but the guest's. */
    private const BUYER = 1;

    /** Registered, and has bought nothing here. The guest below was given the same number by the other table. */
    private const STRANGER = 2;

    private const GUESTS_ORDER = 106;

    private const BUYERS_ORDER = 102;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        // The frame of the Seller Center's pages counts the shop's own products, and the page of an order reads the ones on sale.
        Schema::table('products', static function (Blueprint $table): void {
            $table->string('added_by')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('request_status')->default(false);
            $table->boolean('status')->default(true);
            $table->string('product_type', 20)->default('physical');
            $table->integer('current_stock')->nullable();
        });
        DB::table('users')->insert([
            'id' => self::STRANGER, 'f_name' => 'Dana', 'l_name' => 'Khalil', 'email' => 'dana@example.test', 'phone' => '+966550000103',
        ]);
        $this->insertSellerMarketOrder(id: self::GUESTS_ORDER, sellerId: self::SELLER, country: 'SA', currency: 'SAR');
        DB::table('orders')->where('id', self::GUESTS_ORDER)->update(['customer_id' => self::STRANGER, 'is_guest' => 1]);
        config()->set('gcc.seller.customers_served_only', true);
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /** @return array<string, array{string}> each answer of the seller apps that carries an order with its customer, by the method that reads it */
    public static function theAnswersThatCarryAnOrder(): array
    {
        return [
            'the list of the seller app' => ['customersOfTheList'],
            'one order in the seller app' => ['customersOfTheDetails'],
            'the list of the older seller app' => ['customersOfTheOlderList'],
        ];
    }

    #[DataProvider('theAnswersThatCarryAnOrder')]
    public function test_a_guests_order_carries_no_customer_and_a_customers_order_carries_theirs(string $answer): void
    {
        $customers = $this->{$answer}();

        $this->assertNull($customers[self::GUESTS_ORDER]);
        $this->assertSame([self::BUYER, 'Customer'], [$customers[self::BUYERS_ORDER]['id'], $customers[self::BUYERS_ORDER]['f_name']]);
    }

    #[DataProvider('theAnswersThatCarryAnOrder')]
    public function test_with_the_switch_off_each_answer_is_as_it_was(string $answer): void
    {
        config()->set('gcc.seller.customers_served_only', false);

        $this->assertSame(self::STRANGER, $this->{$answer}()[self::GUESTS_ORDER]['id']);
    }

    /** @return array<string, array{string}> what a customer may be looked for by */
    public static function theDetailsOfTheStranger(): array
    {
        return ['a name' => ['Dana'], 'a whole name' => ['Dana Khalil'], 'a number' => ['0000103']];
    }

    #[DataProvider('theDetailsOfTheStranger')]
    public function test_a_search_by_a_customers_detail_never_finds_a_guests_order(string $detail): void
    {
        $this->assertSame([], $this->ordersFoundBy($detail));
        $this->assertSame([], $this->ordersOfTheSellerCenterFoundBy($detail));

        config()->set('gcc.seller.customers_served_only', false);
        $this->assertSame([self::GUESTS_ORDER], $this->ordersFoundBy($detail), 'the search is as it was while the switch is off');
    }

    public function test_a_search_still_finds_a_customers_own_orders_and_a_guests_order_by_its_reference(): void
    {
        $this->assertSame([105, 104, 103, 102, 101], $this->ordersFoundBy('Customer One'));
        $this->assertSame([self::GUESTS_ORDER], $this->ordersFoundBy('ref-' . self::GUESTS_ORDER));
        $this->assertSame([self::GUESTS_ORDER], $this->ordersOfTheSellerCenterFoundBy('ref-' . self::GUESTS_ORDER));
    }

    #[DataProvider('bothPositionsOfTheSwitch')]
    public function test_the_pages_of_the_seller_center_name_no_customer_for_a_guests_order(bool $isOn): void
    {
        config()->set('gcc.seller.customers_served_only', $isOn);
        $this->actingAs(Seller::query()->findOrFail(self::SELLER), 'seller');

        $list = (string) $this->get('/vendor/orders')->assertOk()->getContent();
        $guests = (string) $this->get('/vendor/orders/' . self::GUESTS_ORDER)->assertOk()->getContent();
        $buyers = (string) $this->get('/vendor/orders/' . self::BUYERS_ORDER)->assertOk()->getContent();

        $this->assertStringContainsString('Customer One', $list);
        $this->assertStringContainsString('Customer One', $buyers);
        foreach ([$list, $guests] as $page) {
            $this->assertStringContainsString(translate('walk_in_customer'), $page);
            $this->assertStringNotContainsString('Dana', $page);
        }
    }

    /** @return array<string, array{bool}> */
    public static function bothPositionsOfTheSwitch(): array
    {
        return ['with the switch on' => [true], 'with the switch off' => [false]];
    }

    // ---- every place that brings a customer along with something else ----

    /** Where a seller is answered: the panel, the Seller Center, the two seller APIs and what they stand on. */
    private const SELLER_SURFACES = [
        'app/Http/Controllers/Vendor',
        'app/Http/Controllers/Seller',
        'app/Http/Controllers/RestAPI/v2/seller',
        'app/Http/Controllers/RestAPI/v3/seller',
        'app/Services/Pos',
        'app/Services/SellerCenter',
    ];

    /** The relation named among those that are loaded. An event for a customer and a page's own list of names are the other two uses of the word. */
    private const LOADS_A_CUSTOMER = '~(?:(?<![\w\])])\[|[(,])\'(?:order\.)?customer\'(?=[,\])])~';

    private const NAMES_NO_RELATION = '~::dispatch\(|compact\(~';

    private const TAKES_A_GUESTS_AWAY = '~->leaveGuestsWithoutACustomer\(~';

    private const NARROWS_THE_CONVERSATIONS = '~servedBySeller:~';

    private const THE_PAGE_ASKS_FIRST = 'printed by a page that asks whether the order is a guest\'s first';

    private const ANSWERS_A_MESSAGE = 'loaded to change the order, and answered with a message';

    private const A_REVIEW = 'whoever wrote a review, and a guest writes none';

    private const A_QUESTION = 'whoever asked about a product, and only somebody signed in asks';

    private const A_REFUND = 'whoever asked for a refund, and a guest asks for none';

    /**
     * Every method that brings customers along: how many times, and why no guest's order names a registered customer by it. A constant that is
     * a pattern is a reason the method's own statements have to show. A method whose name is a word of the language is filed under its class.
     */
    private const LOADS = [
        'app/Http/Controllers/RestAPI/v2/seller/OrderController.php::(file)' => [1, self::TAKES_A_GUESTS_AWAY],
        'app/Http/Controllers/RestAPI/v2/seller/RefundController.php::(file)' => [1, self::A_REFUND],
        'app/Http/Controllers/RestAPI/v2/seller/SellerController.php::shop_product_reviews' => [1, self::A_REVIEW],
        'app/Http/Controllers/RestAPI/v3/seller/DeliveryManController.php::reviews' => [1, self::A_REVIEW],
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::(file)' => [1, self::TAKES_A_GUESTS_AWAY],
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::details' => [1, self::TAKES_A_GUESTS_AWAY],
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::order_detail_status' => [1, self::ANSWERS_A_MESSAGE],
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::updateOrderDetails' => [3, self::ANSWERS_A_MESSAGE],
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php::place_order' => [1, 'a sale at the counter, which is never a guest\'s'],
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php::review_list' => [1, self::A_REVIEW],
        'app/Http/Controllers/RestAPI/v3/seller/ProductQuestionController.php::answer' => [1, self::A_QUESTION],
        'app/Http/Controllers/RestAPI/v3/seller/ProductQuestionController.php::index' => [1, self::A_QUESTION],
        'app/Http/Controllers/RestAPI/v3/seller/RefundController.php::(file)' => [1, self::A_REFUND],
        'app/Http/Controllers/RestAPI/v3/seller/RefundController.php::getSingleItem' => [1, self::A_REFUND],
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php::shop_product_reviews' => [2, self::A_REVIEW],
        'app/Http/Controllers/Seller/OrderController.php::show' => [1, self::THE_PAGE_ASKS_FIRST],
        'app/Http/Controllers/Vendor/ChattingController.php::getListView' => [2, self::NARROWS_THE_CONVERSATIONS],
        'app/Http/Controllers/Vendor/DeliveryMan/DeliveryManController.php::getRatingView' => [1, self::A_REVIEW],
        'app/Http/Controllers/Vendor/Order/OrderController.php::exportList' => [1, self::THE_PAGE_ASKS_FIRST],
        'app/Http/Controllers/Vendor/Order/OrderController.php::generateInvoice' => [1, self::THE_PAGE_ASKS_FIRST],
        'app/Http/Controllers/Vendor/Order/OrderController.php::getView' => [1, self::THE_PAGE_ASKS_FIRST],
        'app/Http/Controllers/Vendor/Order/OrderController.php::index' => [1, self::THE_PAGE_ASKS_FIRST],
        'app/Http/Controllers/Vendor/Order/OrderController.php::updateAmountDate' => [1, self::ANSWERS_A_MESSAGE],
        'app/Http/Controllers/Vendor/Order/OrderController.php::updateStatus' => [1, self::ANSWERS_A_MESSAGE],
        'app/Http/Controllers/Vendor/Product/ProductController.php::getView' => [1, self::A_REVIEW],
        'app/Http/Controllers/Vendor/ProductQuestionController.php::index' => [1, self::A_QUESTION],
        'app/Http/Controllers/Vendor/RefundController.php::getList' => [1, self::A_REFUND],
        'app/Http/Controllers/Vendor/ReviewController.php::exportList' => [1, self::A_REVIEW],
        'app/Http/Controllers/Vendor/ReviewController.php::index' => [1, self::A_REVIEW],
        'app/Http/Controllers/Vendor/TransactionReportController.php::order_transaction_table_data_filter' => [1, self::THE_PAGE_ASKS_FIRST],
        'app/Http/Controllers/Vendor/TransactionReportController.php::pdf_order_wise_transaction' => [1, self::THE_PAGE_ASKS_FIRST],
        'app/Services/SellerCenter/Lists/OrderList.php::ordersOf' => [1, self::THE_PAGE_ASKS_FIRST],
    ];

    /** A census, so that a customer who is brought along on a seller's surface later is declared here with the reason, or refused. */
    public function test_every_customer_brought_along_on_a_sellers_surface_is_declared_with_its_reason(): void
    {
        $loads = [];

        foreach (MethodStatements::under(self::SELLER_SURFACES, '~customer~') as $method => $statements) {
            $loading = preg_grep(self::LOADS_A_CUSTOMER, preg_grep(self::NAMES_NO_RELATION, $statements, PREG_GREP_INVERT));
            if ($loading === []) {
                continue;
            }
            $loads[$method] = count($loading);

            $reason = self::LOADS[$method][1] ?? '';
            if (in_array($reason, [self::TAKES_A_GUESTS_AWAY, self::NARROWS_THE_CONVERSATIONS], true)) {
                $this->assertCount(count($loading), preg_grep($reason, $statements), "{$method} brings customers along and does not ask the rule");
            }
        }

        $this->assertSame(array_map(static fn (array $declared): int => $declared[0], self::LOADS), $loads);
    }

    /** @return array<int, array<string, mixed>|null> the customer each order carries, by the order's id */
    private function customersOfTheList(): array
    {
        return array_column($this->sellerApi('POST', 'orders/list', ['limit' => 10, 'offset' => 1])->assertOk()->json('orders'), 'customer', 'id');
    }

    /** @return array<int, array<string, mixed>|null> */
    private function customersOfTheDetails(): array
    {
        $customers = [];
        foreach ([self::GUESTS_ORDER, self::BUYERS_ORDER] as $order) {
            $customers[$order] = $this->sellerApi('GET', 'orders/' . $order)->assertOk()->json('0.order.customer');
        }

        return $customers;
    }

    /** @return array<int, array<string, mixed>|null> */
    private function customersOfTheOlderList(): array
    {
        return array_column($this->legacySellerApi('GET', 'orders/list')->assertOk()->json(), 'customer', 'id');
    }

    /** @return list<int> */
    private function ordersFoundBy(string $typed): array
    {
        $found = $this->sellerApi('POST', 'orders/list', ['limit' => 10, 'offset' => 1, 'search_value' => $typed])->assertOk()->json('orders');

        return array_column($found, 'id');
    }

    /** @return list<int> */
    private function ordersOfTheSellerCenterFoundBy(string $typed): array
    {
        $this->actingAs(Seller::query()->findOrFail(self::SELLER), 'seller');
        $orders = $this->get('/vendor/orders?' . http_build_query(['q' => $typed]))->assertOk()->viewData('orders');

        return collect($orders->items())->pluck('id')->values()->all();
    }
}
