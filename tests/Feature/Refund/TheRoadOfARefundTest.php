<?php

namespace Tests\Feature\Refund;

use App\Models\RefundRequest;
use App\Services\Refund\RoadOfRefunds;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/** A return goes from the customer back to the shop: the page says where it stands and since when, and the list says how many stand with it. */
class TheRoadOfARefundTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    private const ORDER = 700;

    private RoadOfRefunds $road;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        DB::table('orders')->insert(['id' => self::ORDER, 'customer_id' => 1, 'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $this->road = app(RoadOfRefunds::class);
    }

    public function test_a_request_nobody_answered_stands_at_the_first_stop(): void
    {
        $road = $this->road->of(refund: $this->request(status: 'pending'));

        $this->assertSame(0, $road['at']);
        $this->assertSame(['here', 'ahead', 'ahead'], array_column($road['stops'], 'state'));
        $this->assertSame('2026-12-01 09:00:00', (string) $road['stops'][0]['when']);
        $this->assertNull($road['stops'][1]['when']);
        $this->assertFalse($road['isRefused']);
    }

    public function test_every_stop_says_when_the_request_last_came_to_it(): void
    {
        $road = $this->road->of(refund: $this->request(status: 'refunded', moments: [
            ['approved', '2026-12-02 10:00:00'], ['refunded', '2026-12-04 12:00:00'], ['approved', '2026-12-04 11:00:00'],
        ]));

        $this->assertSame(2, $road['at']);
        $this->assertSame(['2026-12-01 09:00:00', '2026-12-04 11:00:00', '2026-12-04 12:00:00'], array_map(strval(...), array_column($road['stops'], 'when')));
    }

    public function test_a_refused_request_leaves_the_road_where_it_stood(): void
    {
        $atOnce = $this->road->of(refund: $this->request(status: 'rejected', moments: [['rejected', '2026-12-02 10:00:00']]));
        $later = $this->road->of(refund: $this->request(status: 'rejected', moments: [['approved', '2026-12-02 10:00:00'], ['rejected', '2026-12-03 10:00:00']]));

        $this->assertSame([0, 1], [$atOnce['at'], $later['at']]);
        $this->assertSame(['done', 'ahead', 'ahead'], array_column($atOnce['stops'], 'state'));
        $this->assertSame('2026-12-03 10:00:00', (string) $later['refusedWhen']);
    }

    public function test_the_list_counts_every_stop_and_leaves_out_a_request_whose_order_is_gone(): void
    {
        foreach (['pending', 'pending', 'rejected'] as $status) {
            $this->request(status: $status);
        }
        $this->request(status: 'pending', order: 999);

        $this->assertSame(['pending' => 2, 'approved' => 0, 'rejected' => 1, 'refunded' => 0], $this->road->counts()->only(['pending', 'approved', 'refunded', 'rejected'])->all());
    }

    public function test_a_shop_counts_its_own_returns_and_knows_which_has_waited_longest(): void
    {
        DB::table('orders')->insert(array_map(static fn (int $order, int $seller): array => ['id' => $order, 'customer_id' => 1, 'seller_id' => $seller, 'seller_is' => 'seller', 'created_at' => now(), 'updated_at' => now()], [701, 702], [1, 2]));
        $this->request(status: 'pending');
        $this->request(status: 'pending', order: 702);
        $this->request(status: 'approved', order: 701);
        $this->assertNull($this->road->longestWaitOf(shop: 1));

        $answeredNever = $this->request(status: 'pending', order: 701);
        DB::table('refund_requests')->where('id', $answeredNever->id)->update(['created_at' => '2026-11-20 08:00:00']);
        $this->request(status: 'pending', order: 701);

        $this->assertSame(['pending' => 2, 'approved' => 1, 'rejected' => 0, 'refunded' => 0], $this->road->counts(ofTheShop: 1)->only(['pending', 'approved', 'refunded', 'rejected'])->all());
        $this->assertSame('2026-11-20 08:00:00', (string) $this->road->longestWaitOf(shop: 1));
    }

    public function test_each_part_of_the_sum_begins_where_the_one_before_it_ended(): void
    {
        $falls = RoadOfRefunds::falls(summary: [
            'product_price' => 50, 'product_discount' => 20, 'tax' => 10, 'sub_total' => 90, 'coupon_discount' => 9, 'referral_discount' => 0, 'cashier_discount' => 1,
            'total_refundable_amount' => 80,
        ], quantity: 2);

        $this->assertSame(['from' => 0.0, 'to' => 1.0, 'isLess' => false], $falls['total_price']);
        $this->assertSame(['from' => 0.8, 'to' => 1.0, 'isLess' => true], $falls['product_discount']);
        $this->assertSame(['from' => 0.8, 'to' => 0.9, 'isLess' => false], $falls['tax']);
        $this->assertSame(['from' => 0.0, 'to' => 0.9, 'isLess' => false], $falls['sub_total']);
        $this->assertSame(['from' => 0.81, 'to' => 0.9, 'isLess' => true], $falls['coupon_discount']);
        $this->assertSame(['from' => 0.0, 'to' => 0.8, 'isLess' => false], $falls['total_refundable_amount']);
    }

    public function test_a_line_that_cost_nothing_draws_nothing(): void
    {
        $falls = RoadOfRefunds::falls(summary: array_fill_keys(
            ['product_price', 'product_discount', 'tax', 'sub_total', 'coupon_discount', 'referral_discount', 'cashier_discount', 'total_refundable_amount'], 0,
        ), quantity: 1);

        $this->assertSame([0.0], array_values(array_unique(array_column($falls, 'to'))));
    }

    /** @param list<array{string, string}> $moments */
    private function request(string $status, array $moments = [], int $order = self::ORDER): RefundRequest
    {
        $refund = DB::table('refund_requests')->insertGetId([
            'order_details_id' => 1, 'customer_id' => 1, 'status' => $status, 'product_id' => 1, 'order_id' => $order, 'amount' => 10, 'refund_reason' => 'Damaged',
            'created_at' => '2026-12-01 09:00:00', 'updated_at' => '2026-12-01 09:00:00',
        ]);
        foreach ($moments as [$came, $when]) {
            DB::table('refund_statuses')->insert(['refund_request_id' => $refund, 'change_by' => 'admin', 'status' => $came, 'created_at' => Carbon::parse($when), 'updated_at' => Carbon::parse($when)]);
        }

        return RefundRequest::query()->withoutGlobalScopes()->findOrFail($refund);
    }
}
