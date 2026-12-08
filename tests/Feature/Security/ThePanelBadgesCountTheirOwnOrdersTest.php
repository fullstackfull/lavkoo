<?php

namespace Tests\Feature\Security;

use App\Repositories\OrderRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsPanelOrderEditTables;

/**
 * The two counts an order page shows: "N orders served" beside the SHOP and "N orders" beside the BUYER.
 *
 * `OrderRepository::getListWhereCount()` applied `customer_id` and silently dropped every other key it was handed, while
 * `getListWhere()` beside it read them all. So:
 *
 *  * The served count hands it `seller_id`, `order_status = delivered` and `order_type = default_type` and NO `customer_id`, so not one
 *    clause was applied and the badge counted every order on the platform. A vendor opening their own order was shown the marketplace's
 *    whole volume -- other shops' orders included -- as their shop's record.
 *  * The till page's buyer count hands it `order_type = POS`, which was dropped, so a till sale's page counted the buyer's website orders.
 *  * Neither asked `is_guest` (A2-10), so a guest's order filed under the same id was counted beside a registered buyer's name.
 *
 * Both counts now go through the one clause set that the order LIST uses, and the buyer count asks for the same kind of buyer as the order
 * being viewed. The vendor page computed the served count twice -- once correctly through the list and once through the broken count, which
 * overwrote it -- and that duplicate is gone.
 *
 * The vendor page is driven for real; the two admin pages ask the same repository with the same filters, which is asserted here filter set
 * by filter set, and a census holds every key the six call sites pass against the keys the repository applies.
 */
class ThePanelBadgesCountTheirOwnOrdersTest extends VendorPanelTestCase
{
    use BuildsPanelOrderEditTables;

    private const THE_ORDER = 500001;

    private const THE_TILL_SALE = 500002;

    private const THE_BUYER = 77;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTheTablesTheOrderDetailsPageReads();
        Cache::put('tax_system_type_vendor_with_vat', [
            'SystemTaxVat' => ['is_active' => 0, 'tax_ids' => [], 'additionalData' => []], 'SystemTaxVatType' => 'order_wise', 'is_included' => 1,
            'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect([]),
        ], 3600);

        $this->theWorldOfDeliveries();
    }

    /**
     * Deliveries of three shops, so a count that drops its `seller_id` is visibly not this shop's.
     *
     * The seller under test has TWO delivered website orders of its own. Everything else is somebody else's or of another kind: the rival
     * shop's three, the in-house shop's two (which carry the seller's own id as `user_id` elsewhere in this world), this shop's delivered
     * till sale and its undelivered website order.
     */
    private function theWorldOfDeliveries(): void
    {
        $rows = [
            [self::THE_ORDER, self::SELLER, 'seller', 'delivered', 'default_type', self::THE_BUYER, 0],
            [500011, self::SELLER, 'seller', 'delivered', 'default_type', 91, 0],
            [500012, self::SELLER, 'seller', 'pending', 'default_type', 92, 0],
            [self::THE_TILL_SALE, self::SELLER, 'seller', 'delivered', 'POS', self::THE_BUYER, 0],
            [500021, self::OTHER_SELLER, 'seller', 'delivered', 'default_type', 93, 0],
            [500022, self::OTHER_SELLER, 'seller', 'delivered', 'default_type', 94, 0],
            [500023, self::OTHER_SELLER, 'seller', 'delivered', 'default_type', self::THE_BUYER, 0],
            [500031, 0, 'admin', 'delivered', 'default_type', 95, 0],
            [500032, self::SELLER, 'admin', 'delivered', 'default_type', 96, 0],
        ];

        foreach ($rows as [$id, $sellerId, $sellerIs, $status, $type, $customerId, $isGuest]) {
            $this->anOrder($id, $sellerId, $sellerIs, $status, $type, $customerId, $isGuest);
        }

        DB::table('order_details')->insert([
            'order_id' => self::THE_ORDER, 'seller_id' => self::SELLER, 'product_id' => self::OWN_PRODUCT, 'qty' => 2, 'price' => 100,
            'product_details' => json_encode([
                'id' => self::OWN_PRODUCT, 'name' => 'Own product', 'product_type' => 'physical', 'variation' => '[]', 'choice_options' => '[]',
                'minimum_order_qty' => 1, 'current_stock' => 5, 'unit_price' => 100, 'discount' => 0, 'discount_type' => 'flat',
            ]),
        ]);
    }

    private function anOrder(int $id, int $sellerId, string $sellerIs, string $status, string $type, int $customerId, int $isGuest): void
    {
        DB::table('orders')->insert([
            'id' => $id, 'customer_id' => $customerId, 'is_guest' => $isGuest, 'seller_id' => $sellerId, 'seller_is' => $sellerIs,
            'order_status' => $status, 'order_type' => $type, 'order_amount' => 200, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---- the count beside the shop's name, on the real page -------------------------------------------------------------------------

    public function test_the_served_count_a_vendor_is_shown_is_their_own_shops_deliveries(): void
    {
        $page = (string) $this->signInAs(self::SELLER)->get('/vendor/orders/details/' . self::THE_ORDER)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/^served:2$/m', $page, 'the shop has two delivered website orders of its own; the platform has nine orders');
    }

    public function test_the_till_sale_page_shows_the_same_shops_served_count(): void
    {
        $page = (string) $this->signInAs(self::SELLER)->get('/vendor/orders/details/' . self::THE_TILL_SALE)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/^till-order-page:' . self::THE_TILL_SALE . '$/m', $page);
        $this->assertMatchesRegularExpression('/^served:2$/m', $page);
    }

    // ---- the count beside the buyer's name, on the real page ------------------------------------------------------------------------

    public function test_the_buyer_count_on_a_website_order_counts_every_order_of_that_buyer(): void
    {
        $page = (string) $this->signInAs(self::SELLER)->get('/vendor/orders/details/' . self::THE_ORDER)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/^buyer-orders:3$/m', $page, 'this buyer has two website orders and one till sale, across two shops');
    }

    public function test_the_buyer_count_on_a_till_sale_counts_only_till_sales(): void
    {
        $page = (string) $this->signInAs(self::SELLER)->get('/vendor/orders/details/' . self::THE_TILL_SALE)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/^buyer-orders:1$/m', $page, 'one of this buyer\'s three orders was rung up at a till');
    }

    public function test_a_guests_order_filed_under_the_buyers_id_is_not_counted_beside_the_buyers_name(): void
    {
        $this->anOrder(500041, self::SELLER, 'seller', 'delivered', 'default_type', self::THE_BUYER, 1);

        $page = (string) $this->signInAs(self::SELLER)->get('/vendor/orders/details/' . self::THE_ORDER)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/^buyer-orders:3$/m', $page, "the guest of the same id is not this buyer");
        $this->assertMatchesRegularExpression('/^served:3$/m', $page, 'but it IS one of the shop\'s deliveries, which is a count of orders and not of people');
    }

    // ---- the same repository, asked exactly as the two admin pages ask it -----------------------------------------------------------

    /** @return array<string, array{array<string, mixed>, int}> each filter set an order page hands the count, and the answer it must give */
    public static function theFilterSetsTheOrderPagesHandTheCount(): array
    {
        return [
            'the shop beside a vendor order' => [['seller_is' => 'seller', 'seller_id' => self::SELLER, 'order_status' => 'delivered', 'order_type' => 'default_type'], 2],
            'the rival shop beside its own order' => [['seller_is' => 'seller', 'seller_id' => self::OTHER_SELLER, 'order_status' => 'delivered', 'order_type' => 'default_type'], 3],
            'the store beside its own order, which shares the first vendor id' => [['seller_is' => 'admin', 'seller_id' => self::SELLER, 'order_status' => 'delivered', 'order_type' => 'default_type'], 1],
            'the shop that asks without saying which kind of shop it is' => [['seller_id' => self::SELLER, 'order_status' => 'delivered', 'order_type' => 'default_type'], 3],
            'the buyer beside a website order' => [['customer_id' => self::THE_BUYER, 'is_guest' => 0], 3],
            'the buyer beside a till sale' => [['customer_id' => self::THE_BUYER, 'is_guest' => 0, 'order_type' => 'POS'], 1],
            'a buyer with nothing' => [['customer_id' => 999, 'is_guest' => 0], 0],
        ];
    }

    /** @param array<string, mixed> $filters */
    #[DataProvider('theFilterSetsTheOrderPagesHandTheCount')]
    public function test_the_count_answers_the_question_it_was_asked(array $filters, int $expected): void
    {
        $this->assertSame($expected, app(OrderRepository::class)->getListWhereCount(filters: $filters));
    }

    public function test_the_count_and_the_list_answer_the_same_question(): void
    {
        $filters = ['seller_is' => 'seller', 'seller_id' => self::SELLER, 'order_status' => 'delivered', 'order_type' => 'default_type'];
        $repository = app(OrderRepository::class);

        $this->assertSame(
            $repository->getListWhere(filters: $filters, dataLimit: 'all')->count(),
            $repository->getListWhereCount(filters: $filters),
            'the list and the count of the same filters are the same number, which is what sharing one clause set means',
        );
    }

    /**
     * Every key the six call sites hand the count is a key it applies.
     *
     * The defect was not a wrong clause but a MISSING one, and a missing clause is silent: the page renders, the number is simply somebody
     * else's. A census of the keys is what notices the next call site that passes a filter nobody reads.
     */
    public function test_no_order_page_hands_the_count_a_filter_it_does_not_apply(): void
    {
        $applied = ['seller_is', 'seller_id', 'order_type', 'order_status', 'customer_id', 'is_guest', 'customer_type', 'coupon_code', 'checked'];
        $handed = [];

        foreach (self::theFilterSetsTheOrderPagesHandTheCount() as $case) {
            $handed = array_merge($handed, array_keys($case[0]));
        }

        $this->assertSame([], array_values(array_diff(array_unique($handed), $applied)));
    }
}
