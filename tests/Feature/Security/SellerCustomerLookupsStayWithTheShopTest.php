<?php

namespace Tests\Feature\Security;

use App\Events\ChattingEvent;
use App\Models\Seller;
use App\Models\User;
use App\Repositories\CustomerRepository;
use App\Services\Marketplace\CustomersASellerMayServe;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AddsTheCustomerColumns;
use Tests\Support\BuildsSellerApiWorld;
use Tests\Support\MethodStatements;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;
use Tests\TestCase;

/**
 * A seller's customer lookups answer with the customers that shop may serve, and nobody else's (A2-10).
 *
 * Every seller surface that looks a customer up read the whole `users` table. Three letters typed into any of them was answered with the
 * name, the telephone number and the e-mail address of every customer the platform has: customers of shops this seller has nothing to do
 * with, and after the six markets open, five other countries' customers as well.
 *
 * A shop may serve two kinds of customer. One it has SERVED, which is an order: the shop is named on one of that customer's own orders
 * (`orders.seller_id` with `seller_is = 'seller'`). An IN-HOUSE order carries the same `seller_id` by a convention of this schema and
 * `seller_is = 'admin'`, so the pair is checked and not just the id -- otherwise shop 1 would inherit every customer the platform's own
 * store has ever sold to. And one it has ADDED at its own till (`users.added_by_seller_id`), who could otherwise never be sold to.
 *
 * These cases are the seller app's; the panel's are {@see VendorPanelShowsOnlyTheShopsOwnCustomersTest}, and what the two tills sell is
 * {@see \Tests\Feature\Pos\AShopsTillSellsToItsOwnCustomersTest}. The census at the end is of every read of `users` on all of them.
 *
 * **Off by default, and these cases drive both settings.** With the switch off every one of these lookups answers exactly what it answers
 * today, which is what makes this safe to ship: it takes something away -- a seller no longer picks a customer of the shops beside them.
 */
class SellerCustomerLookupsStayWithTheShopTest extends TestCase
{
    use AddsTheCustomerColumns;
    use BuildsSellerApiWorld;
    use TeachesSqliteTheStringFunctionsOfMysql;

    private const OURS = 1;

    private const THEIRS = 2;

    private const NOBODYS = 3;

    /** The seven fields the seller app's own model reads, which is what both pickers may send. */
    private const FIELDS_THE_APP_READS = ['id', 'f_name', 'l_name', 'phone', 'image', 'email', 'wallet_balance'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();
        $this->createSellerApiTable('users', function (Blueprint $table): void {
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('image')->nullable();
            $table->decimal('wallet_balance', 40, 20)->default(0);
            $table->decimal('loyalty_point', 40, 20)->default(0);
            $table->string('street_address')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        // The picker eager-loads a customer's image row, so the table has to be there for the query to run at all.
        $this->createSellerApiTable('storages', function (Blueprint $table): void {
            $table->string('data_id')->nullable();
            $table->string('data_type')->nullable();
            $table->string('key')->nullable();
            $table->string('value')->nullable();
        });
        $this->createSellerApiTable('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->nullable();
            // The discriminator the gate reads, in production's own shape: `customer_id` holds a GUEST's id too, out of `guest_users`'
            // own counter, so this column is the only thing that says which of the two an order belongs to.
            $table->tinyInteger('is_guest')->default(0);
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->timestamps();
        });

        foreach ([self::OURS, self::THEIRS, self::NOBODYS] as $id) {
            DB::table('users')->insert([
                'id' => $id,
                'f_name' => 'Customer',
                'l_name' => 'Number ' . $id,
                'phone' => '05512345' . $id . $id,
                'email' => 'customer' . $id . '@example.test',
                'street_address' => '12 Olaya Example Road',
                'loyalty_point' => 340,
            ]);
        }

        $this->anOrderOf(customerId: self::OURS, sellerId: self::SELLER, sellerIs: 'seller');
        $this->anOrderOf(customerId: self::THEIRS, sellerId: self::OTHER_SELLER, sellerIs: 'seller');
        $this->teachSqliteTheStringFunctionsOfMysql();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    private function anOrderOf(int $customerId, int $sellerId, string $sellerIs, bool $byAGuest = false): void
    {
        DB::table('orders')->insert([
            'customer_id' => $customerId,
            'is_guest' => $byAGuest ? 1 : 0,
            'seller_id' => $sellerId,
            'seller_is' => $sellerIs,
        ]);
    }

    private function narrowToServedCustomers(): void
    {
        config()->set('gcc.seller.customers_served_only', true);
    }

    /**
     * The customer ids the till lookup answers with, as the seller app reads them.
     *
     * `type=all` because the endpoint drops the first row of any other type, which is its own old behaviour and not this rule's.
     *
     * @return list<int>
     */
    private function tillAnswers(?int $as = self::SELLER): array
    {
        $response = $this->sellerApi('GET', 'pos/customers?type=all', as: $as);
        $response->assertOk();

        return array_map(static fn (array $customer): int => (int) $customer['id'], $response->json('customers'));
    }

    /** @return list<array<string, mixed>> the coupon picker's answer, synthetic first row and all */
    private function couponPickerAnswers(?int $as = self::SELLER, string $name = ''): array
    {
        $response = $this->sellerApi('GET', 'coupon/customers?' . http_build_query(['name' => $name]), as: $as);
        $response->assertOk();

        return $response->json('customers');
    }

    public function test_with_the_switch_off_the_till_answers_with_every_customer_as_today(): void
    {
        $this->assertSame([self::OURS, self::THEIRS, self::NOBODYS], $this->tillAnswers());
    }

    public function test_the_till_answers_with_the_customers_this_shop_has_served(): void
    {
        $this->narrowToServedCustomers();

        $this->assertSame([self::OURS], $this->tillAnswers());
    }

    public function test_another_shops_till_answers_with_its_own_customers(): void
    {
        $this->narrowToServedCustomers();

        $this->assertSame([self::THEIRS], $this->tillAnswers(as: self::OTHER_SELLER));
    }

    /** An in-house order carries the shop's id with `seller_is = 'admin'`, and selling nothing is a shop that may look nobody up. */
    public function test_an_in_house_order_is_not_a_shops_customer(): void
    {
        DB::table('orders')->delete();
        $this->anOrderOf(customerId: self::NOBODYS, sellerId: self::SELLER, sellerIs: 'admin');
        $this->narrowToServedCustomers();

        $this->assertSame([], $this->tillAnswers());
    }

    /**
     * A GUEST order of this shop, filed under an id that is also a registered customer's, is not that customer's order (A2-10).
     *
     * A guest checkout writes `orders.customer_id` from `guest_users`' own auto-increment counter, which starts at 1 exactly as `users`'
     * does, so the integer 3 names both the third registered customer and the third guest. Matched by `customer_id` alone, the shop's
     * guest sale made NOBODYS -- a customer it has never sold to -- a customer it may look up by name, telephone number and e-mail
     * address. That is not a narrower leak than no gate at all: it is the gate handing over a stranger's row and calling it a customer.
     */
    public function test_a_guest_sale_of_this_shop_does_not_make_a_stranger_its_customer(): void
    {
        DB::table('orders')->delete();
        $this->anOrderOf(customerId: self::NOBODYS, sellerId: self::SELLER, sellerIs: 'seller', byAGuest: true);
        $this->narrowToServedCustomers();

        $this->assertSame([], $this->tillAnswers(), 'the shop sold to a guest, and a guest is nobody it may look up');
    }

    /** The same order through the other picker, which is a second query of the same rule. */
    public function test_the_coupon_picker_does_not_offer_a_stranger_a_guest_sale_names(): void
    {
        DB::table('orders')->delete();
        $this->anOrderOf(customerId: self::NOBODYS, sellerId: self::SELLER, sellerIs: 'seller', byAGuest: true);
        $this->narrowToServedCustomers();

        $ids = array_map(static fn (array $customer): int => (int) $customer['id'], $this->couponPickerAnswers());

        $this->assertSame([0], $ids, 'its own All Customer row, and no customer behind it');
    }

    /** And the customer the shop really did serve is still served, with a guest's order of their own id sitting beside it. */
    public function test_the_shops_own_customer_is_still_answered_beside_a_guest_order_of_the_same_id(): void
    {
        $this->anOrderOf(customerId: self::OURS, sellerId: self::SELLER, sellerIs: 'seller', byAGuest: true);
        $this->anOrderOf(customerId: self::NOBODYS, sellerId: self::SELLER, sellerIs: 'seller', byAGuest: true);
        $this->narrowToServedCustomers();

        $this->assertSame([self::OURS], $this->tillAnswers());
    }

    public function test_with_the_switch_off_the_coupon_picker_answers_with_every_customer_as_today(): void
    {
        $ids = array_map(static fn (array $customer): int => (int) $customer['id'], $this->couponPickerAnswers());

        $this->assertSame([0, self::OURS, self::THEIRS, self::NOBODYS], $ids, 'its own All Customer row first, then the table');
    }

    public function test_the_coupon_picker_answers_with_the_customers_this_shop_has_served(): void
    {
        $this->narrowToServedCustomers();

        $ids = array_map(static fn (array $customer): int => (int) $customer['id'], $this->couponPickerAnswers());

        $this->assertSame([0, self::OURS], $ids);
    }

    /** A name that is found narrows the shop's customers and never widens them: all three of this world are called "Customer". */
    public function test_a_name_searched_in_the_coupon_picker_finds_nobody_elses_customer(): void
    {
        $this->narrowToServedCustomers();

        $ids = array_map(static fn (array $customer): int => (int) $customer['id'], $this->couponPickerAnswers(name: 'Customer'));

        $this->assertSame([0, self::OURS], $ids);
    }

    /**
     * The coupon picker sends the seven fields the app reads and no longer every column of a customer's row.
     *
     * It answered `User::get()->toArray()`, which is what the till's lookup did before E-04 named seven fields; the app decodes BOTH
     * pickers with the same model, so the same seven are what this one may send too.
     */
    public function test_the_coupon_picker_sends_the_fields_the_app_reads_and_no_others(): void
    {
        $customers = $this->couponPickerAnswers();
        $theRealOne = $customers[1];

        $this->assertSame(self::FIELDS_THE_APP_READS, array_keys($theRealOne));
        $this->assertSame('Customer', $theRealOne['f_name']);
        $this->assertArrayNotHasKey('loyalty_point', $theRealOne);
        $this->assertArrayNotHasKey('street_address', $theRealOne);
        $this->assertSame(['id' => 0, 'f_name' => 'All', 'l_name' => 'Customer'], $customers[0], 'and its own first row is untouched');
    }

    /** The admin screens pass no shop, so their picker reads the whole table whatever the switch says. */
    public function test_a_lookup_that_names_no_shop_is_not_narrowed(): void
    {
        $this->narrowToServedCustomers();

        $customers = User::query();
        app(CustomersASellerMayServe::class)->narrow(customers: $customers, sellerId: null);

        $this->assertSame([self::OURS, self::THEIRS, self::NOBODYS], $this->ids($customers->pluck('id')->all()));
    }

    /**
     * The repository seam the three vendor WEB pickers go through, driven as they drive it.
     *
     * The picker's label is built with MySQL's `IF()` and `CONCAT()`, which SQLite does not have, so the suite's own
     * {@see TeachesSqliteTheStringFunctionsOfMysql} supplies them with MySQL's semantics rather than this case being skipped.
     */
    public function test_the_web_picker_is_narrowed_by_the_shop_it_is_asked_for(): void
    {
        $this->narrowToServedCustomers();
        $repository = app(CustomerRepository::class);
        $request = Request::create('/vendor/orders/customers', 'GET');

        $ours = $repository->getCustomerNameList(request: $request, dataLimit: 'all', servedBySeller: self::SELLER);
        $everyone = $repository->getCustomerNameList(request: $request, dataLimit: 'all');

        $this->assertSame([self::OURS], $this->ids($ours->pluck('id')->all()));
        $this->assertSame([self::OURS, self::THEIRS, self::NOBODYS], $this->ids($everyone->pluck('id')->all()));
    }

    // ---- a customer the shop added ----

    public function test_a_customer_this_shop_added_is_its_customer_before_the_first_order_and_nobody_elses(): void
    {
        $this->narrowToServedCustomers();
        $this->addTheCustomerColumns();
        DB::table('users')->where('id', self::NOBODYS)->update(['added_by_seller_id' => self::SELLER]);

        $this->assertSame([self::OURS, self::NOBODYS], $this->tillAnswers());
        $this->assertSame([0, self::OURS, self::NOBODYS], array_column($this->couponPickerAnswers(), 'id'));
        $this->assertSame([self::THEIRS], $this->tillAnswers(as: self::OTHER_SELLER));
    }

    // ---- a conversation ----

    /** @return array<string, array{string}> the seller app, and the builds of it that were made before this one */
    public static function bothSellerApis(): array
    {
        return ['the seller app' => ['sellerApi'], 'the older seller app' => ['sellerApiV2']];
    }

    #[DataProvider('bothSellerApis')]
    public function test_a_shop_writes_to_its_own_customers_and_answers_whoever_wrote_to_it(string $api): void
    {
        $this->narrowToServedCustomers();
        $this->openTheChats();
        $write = fn (int $customer): TestResponse => $this->{$api}('POST', 'messages/send/customer', ['id' => $customer, 'message' => 'Hello']);

        foreach ([self::THEIRS, self::NOBODYS, 999] as $stranger) {
            $write($stranger)->assertNotFound()->assertJsonPath('errors', [['code' => 'customer', 'message' => translate('no_customer_found')]]);
        }
        $this->assertSame(0, DB::table('chattings')->count(), 'and nothing was written');
        Event::assertNotDispatched(ChattingEvent::class);

        $write(self::OURS)->assertOk();
        $this->aLineBetween(customer: self::NOBODYS, shop: self::SELLER, byTheCustomer: true);
        $write(self::NOBODYS)->assertOk();
    }

    #[DataProvider('bothSellerApis')]
    public function test_a_line_of_the_shops_own_and_a_line_to_another_shop_invite_nobody(string $api): void
    {
        $this->narrowToServedCustomers();
        $this->openTheChats();
        $this->aLineBetween(customer: self::THEIRS, shop: self::SELLER, byTheCustomer: false);
        $this->aLineBetween(customer: self::NOBODYS, shop: self::OTHER_SELLER, byTheCustomer: true);

        foreach ([self::THEIRS, self::NOBODYS] as $stranger) {
            $this->{$api}('POST', 'messages/send/customer', ['id' => $stranger, 'message' => 'Hello'])->assertNotFound();
        }
    }

    #[DataProvider('bothSellerApis')]
    public function test_with_the_switch_off_a_shop_writes_to_whoever_is_posted(string $api): void
    {
        $this->openTheChats();

        $this->{$api}('POST', 'messages/send/customer', ['id' => self::NOBODYS, 'message' => 'Hello'])->assertOk();

        $this->assertSame(1, DB::table('chattings')->count());
    }

    /** The search looks a name up among every customer there is, and answers with conversations: this shop's own. */
    #[DataProvider('bothSellerApis')]
    public function test_a_search_of_the_conversations_answers_the_shops_own(string $api): void
    {
        $this->openTheChats();
        $this->aLineBetween(customer: self::OURS, shop: self::SELLER, byTheCustomer: true);
        $this->aLineBetween(customer: self::THEIRS, shop: self::OTHER_SELLER, byTheCustomer: true);

        $found = $this->{$api}('GET', 'messages/search/customer?search=Customer')->assertOk()->json();

        $this->assertSame([[self::OURS, self::SELLER]], array_map(static fn (array $line): array => [$line['user_id'], $line['seller_id']], $found));
    }

    /** The three answers that name whoever a shop has a conversation with: the list, the search and the one conversation that is opened. */
    #[DataProvider('bothSellerApis')]
    public function test_every_answer_with_a_conversation_names_only_whom_the_shop_may_write_to(string $api): void
    {
        $this->openTheChats();
        $this->aLineBetween(customer: self::OURS, shop: self::SELLER, byTheCustomer: false);
        $this->aLineBetween(customer: self::THEIRS, shop: self::SELLER, byTheCustomer: false);
        $this->aLineBetween(customer: self::NOBODYS, shop: self::SELLER, byTheCustomer: true);
        $this->aLineBetween(customer: self::THEIRS, shop: self::OTHER_SELLER, byTheCustomer: true);

        $this->assertSame([3, [self::OURS, self::THEIRS, self::NOBODYS]], $this->conversationsListed($api));
        $this->assertSame([self::OURS, self::THEIRS, self::NOBODYS], $this->conversationsFound($api, [self::OURS, self::THEIRS, self::NOBODYS]));
        $this->assertSame('Number ' . self::THEIRS, $this->conversationWith($api, self::THEIRS)['message'][0]['customer']['l_name']);

        $this->narrowToServedCustomers();

        $this->assertSame([2, [self::OURS, self::NOBODYS]], $this->conversationsListed($api), 'its own customer, and whoever wrote to it');
        $this->assertSame([self::OURS, self::NOBODYS], $this->conversationsFound($api, [self::OURS, self::THEIRS, self::NOBODYS]));
        foreach ([self::OURS, self::NOBODYS] as $customer) {
            $this->assertSame('Number ' . $customer, $this->conversationWith($api, $customer)['message'][0]['customer']['l_name']);
        }
        $this->assertSame($this->conversationWith($api, 999), $this->conversationWith($api, self::THEIRS), 'a stranger is an id nobody has');
    }

    /** The rule is about customers. A shop's conversations with its couriers are listed by the same method and carry no customer. */
    #[DataProvider('bothSellerApis')]
    public function test_the_conversations_with_the_couriers_are_all_listed(string $api): void
    {
        $this->openTheChats();
        $this->createSellerApiTable('delivery_men', function (Blueprint $table): void {
            $table->string('f_name')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();
        });
        $courier = DB::table('delivery_men')->insertGetId(['f_name' => 'Courier', 'seller_id' => self::SELLER]);
        DB::table('chattings')->insert([
            'delivery_man_id' => $courier, 'seller_id' => self::SELLER, 'message' => 'On my way', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->narrowToServedCustomers();

        $answer = $this->{$api}('GET', 'messages/list/delivery-man?limit=10&offset=1')->assertOk()->json();

        $this->assertSame([1, [$courier]], [$answer['total_size'], array_column($answer['chat'], 'delivery_man_id')]);
    }

    /** @return array{int, list<int>} how many conversations the list says there are, and whose they are */
    private function conversationsListed(string $api): array
    {
        $answer = $this->{$api}('GET', 'messages/list/customer?limit=10&offset=1')->assertOk()->json();

        return [$answer['total_size'], $this->sorted(array_column($answer['chat'], 'user_id'))];
    }

    /**
     * Whose conversations are found when each of these customers is searched for by a name nobody else has. One at a time, because one search
     * answers with one conversation.
     *
     * @param list<int> $customers
     * @return list<int>
     */
    private function conversationsFound(string $api, array $customers): array
    {
        return $this->ids(array_merge(...array_map(fn (int $customer): array => array_column(
            $this->{$api}('GET', 'messages/search/customer?search=' . $customer)->assertOk()->json(),
            'user_id',
        ), $customers)));
    }

    /** @return array<string, mixed> */
    private function conversationWith(string $api, int $customer): array
    {
        return $this->{$api}('GET', "messages/get-message/customer/{$customer}?limit=10&offset=1")->assertOk()->json();
    }

    /** @param list<mixed> $ids @return list<int> */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $this->ids($ids);
    }

    private function openTheChats(): void
    {
        Event::fake([ChattingEvent::class]);
        $this->createSellerApiTable('shops', function (Blueprint $table): void {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('chattings', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->text('message')->nullable();
            $table->json('attachment')->nullable();
            foreach (['sent_by_customer' => 0, 'sent_by_seller' => 0, 'seen_by_customer' => 1, 'seen_by_seller' => 1] as $flag => $default) {
                $table->boolean($flag)->nullable()->default($default);
            }
            $table->boolean('seen_by_delivery_man')->nullable();
            $table->string('notification_receiver')->nullable();
            $table->timestamps();
        });
        DB::table('shops')->insert([['seller_id' => self::SELLER, 'name' => 'Shop'], ['seller_id' => self::OTHER_SELLER, 'name' => 'Other shop']]);
    }

    private function aLineBetween(int $customer, int $shop, bool $byTheCustomer): void
    {
        DB::table('chattings')->insert([
            'user_id' => $customer, 'seller_id' => $shop, 'message' => 'Is it in stock?', 'sent_by_customer' => $byTheCustomer,
            'sent_by_seller' => !$byTheCustomer, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---- every read of a customer on a seller's surface ----

    /** Where a seller is answered: the panel, the two seller APIs, the services both tills stand on and what both sides do with an order. */
    private const SELLER_SURFACES = [
        'app/Http/Controllers/Vendor',
        'app/Http/Controllers/RestAPI/v2/seller',
        'app/Http/Controllers/RestAPI/v3/seller',
        'app/Services/Orders',
        'app/Services/Pos',
    ];

    /** A read of `users`, through the repository, through the model or from the table. Adding a customer is not one. */
    private const READS_CUSTOMERS = '~customerRepo->(?!add\()|(?<![\w\\\\])User::(?!class|create\()|(?:table|from|join)\(\'users\'~i';

    /** The read says which shop asks, and the repository narrows it. */
    private const NAMES_ITS_SHOP = '~servedBySeller:(?!null[,)])~';

    /** The method asks the rule itself: of the query it is building, or of the id before it reads the customer. */
    private const ASKS_THE_RULE = '~->narrow\(customers:|->mayWriteTo\(customerId:~';

    private const OF_THE_SHOPS_OWN_ORDER = "whoever this shop's own order names, and who referred them";

    private const A_MARK_OF_THE_OFFICE = 'a figure on the page of the order in the office, which is on no page of a seller';

    /**
     * Every read that names no shop: how many the method has, and why no seller is shown somebody else's customer by it. The number is
     * there so that the reason of one read is not taken for the reason of another that is written beside it later.
     */
    private const NAMES_NO_SHOP = [
        'app/Http/Controllers/RestAPI/v2/seller/ChatController.php::search' => [1, "searches every name, answers this shop's own conversations"],
        'app/Http/Controllers/RestAPI/v2/seller/ChatController.php::send_message' => [1, self::ASKS_THE_RULE],
        'app/Http/Controllers/RestAPI/v2/seller/RefundController.php::refund_status_update' => [1, "whoever this shop's own refund is paid to"],
        'app/Http/Controllers/RestAPI/v3/seller/ChatController.php::search' => [1, "searches every name, answers this shop's own conversations"],
        'app/Http/Controllers/RestAPI/v3/seller/ChatController.php::send_message' => [1, self::ASKS_THE_RULE],
        'app/Http/Controllers/RestAPI/v3/seller/CouponController.php::customers' => [1, self::ASKS_THE_RULE],
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::order_detail_status' => [2, self::OF_THE_SHOPS_OWN_ORDER],
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php::updateOrderDetails' => [2, self::OF_THE_SHOPS_OWN_ORDER],
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php::customers' => [1, self::ASKS_THE_RULE],
        'app/Http/Controllers/RestAPI/v3/seller/RefundController.php::refund_status_update' => [1, "whoever this shop's own refund is paid to"],
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php::shop_product_reviews' => [1, "searches every name, answers this shop's own reviews"],
        'app/Http/Controllers/Vendor/ChattingController.php::addVendorMessage' => [1, self::ASKS_THE_RULE],
        'app/Http/Controllers/Vendor/ChattingController.php::getMessageByUser' => [1, self::ASKS_THE_RULE],
        'app/Http/Controllers/Vendor/Coupon/CouponController.php::customersOfTheForm' => [1, 'whom the coupon names already, under a masked name'],
        'app/Http/Controllers/Vendor/CustomerController.php::add' => [1, 'the customer this request has just added'],
        'app/Http/Controllers/Vendor/Order/OrderController.php::updateStatus' => [2, self::OF_THE_SHOPS_OWN_ORDER],
        'app/Http/Controllers/Vendor/RefundController.php::updateStatus' => [1, "whoever this shop's own refund is paid to"],
        'app/Http/Controllers/Vendor/ReviewController.php::whatIsAskedOfTheReviews' => [1, "searches every name, answers this shop's own reviews"],
        'app/Services/Orders/MarksOfAnOrder.php::accountsOnThePhone' => [1, self::A_MARK_OF_THE_OFFICE],
        'app/Services/Orders/MarksOfAnOrder.php::parcelsNotTaken' => [1, self::A_MARK_OF_THE_OFFICE],
        'app/Services/Orders/MarksOfAnOrder.php::phonesOf' => [1, self::A_MARK_OF_THE_OFFICE],
        'app/Services/Orders/SettlingAnEditedOrder.php::giveBack' => [1, self::OF_THE_SHOPS_OWN_ORDER],
        'app/Services/Pos/TillCustomers.php::withId' => [1, "whoever said the whole of their number at this shop's counter, under a masked name"],
    ];

    /** How many reads name their shop to the repository. A picker that is added with its shop named moves this figure and nothing else. */
    private const READS_THAT_NAME_THEIR_SHOP = 13;

    /** A census, so that a read of customers which is added to a seller's surface later is not left reading the whole table. */
    public function test_every_read_of_a_customer_on_a_sellers_surface_names_its_shop_or_says_why_it_need_not(): void
    {
        $namingTheirShop = 0;
        $namingNone = [];

        foreach (MethodStatements::under(self::SELLER_SURFACES, '~customerRepo|User::|users~') as $method => $statements) {
            $reads = preg_grep(self::READS_CUSTOMERS, $statements);
            $namingNoShop = count(preg_grep(self::NAMES_ITS_SHOP, $reads, PREG_GREP_INVERT));
            $namingTheirShop += count($reads) - $namingNoShop;
            $asksTheRule = count(preg_grep(self::ASKS_THE_RULE, $statements));
            $namingNone += $namingNoShop === 0 ? [] : [$method => $namingNoShop];

            if ((self::NAMES_NO_SHOP[$method][1] ?? null) === self::ASKS_THE_RULE) {
                $this->assertSame($namingNoShop, $asksTheRule, "{$method} reads a customer without asking whether the shop may serve them");
            }
        }

        $this->assertSame(array_map(static fn (array $declared): int => $declared[0], self::NAMES_NO_SHOP), $namingNone);
        $this->assertSame(self::READS_THAT_NAME_THEIR_SHOP, $namingTheirShop);
    }

    /**
     * No picker of the ADMIN panel names a shop: narrowing the platform's own customer list is a different question with no answer yet -- a
     * customer belongs to no market -- and is axis G's.
     */
    public function test_no_picker_of_the_admin_panel_names_a_shop(): void
    {
        $pickers = preg_grep('~getCustomerNameList\(~', array_merge(...array_values(
            MethodStatements::under(['app/Http/Controllers/Admin'], '~getCustomerNameList~'),
        )));

        $this->assertNotSame([], $pickers);
        $this->assertSame([], preg_grep('~servedBySeller:~', $pickers));
    }

    /**
     * The shop a VENDOR PANEL request is, which is what the three web pickers hand the repository.
     *
     * The panel signs a staff member in as their employer, so this is the shop whether the owner or one of their staff is at the screen;
     * and a request with nobody signed in names no shop, which narrows nothing rather than narrowing to everything.
     */
    public function test_the_panel_names_the_shop_the_seller_is_signed_in_as(): void
    {
        $mayServe = app(CustomersASellerMayServe::class);

        $this->assertNull($mayServe->panelSeller(), 'nobody signed in is no shop');

        $this->actingAs(Seller::query()->findOrFail(self::OTHER_SELLER), 'seller');

        $this->assertSame(self::OTHER_SELLER, $mayServe->panelSeller());
    }

    /** The switch ships off, in the config and in the example file every installation copies. */
    public function test_the_narrowing_ships_off(): void
    {
        $this->assertFalse(app(CustomersASellerMayServe::class)->enabled());
        $this->assertMatchesRegularExpression(
            '/^GCC_SELLER_CUSTOMERS_SERVED_ONLY=false$/m',
            (string) file_get_contents(base_path('.env.example')),
        );
    }

    /**
     * @param list<mixed> $values
     * @return list<int>
     */
    private function ids(array $values): array
    {
        return array_map(static fn (mixed $value): int => (int) $value, $values);
    }
}
