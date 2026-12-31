<?php

namespace Tests\Feature\Refund;

use App\Models\OrderDetail;
use App\Models\RefundRequest;
use App\Services\Marketplace\ReturnLogisticsService;
use App\Services\Refund\PiecesOfALine;
use App\Services\Refund\ReasonsForAReturn;
use App\Services\Refund\TheCommissionOfARefund;
use App\Services\Storefront\CouponCountry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\Wallet\WalletTables;

/**
 * A line of three sold through the real checkout and sent back a few pieces at a time: what each part gives back is worked out by hand beside its case, the parts add up to
 * the line and never past it, and the books of the shop and the platform end where they began.
 */
class SomeOfThePiecesOfALineAreSentBackTest extends ApiAddressTestCase
{
    use BuildsStorefrontCouponWorld;
    use BuildsTheSettlementTables;
    use FollowsASaleThroughTheSellersAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheLedgerOfTheCustomersWallet();
        if (!Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', static fn (Blueprint $table) => $table->string('category_id')->nullable());
        }
        (require database_path('migrations/2027_03_02_101600_add_commission_given_back_to_refund_transactions_table.php'))->up();
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
        config([TheCommissionOfARefund::SETTING => true]);
        WalletTables::setSetting(PiecesOfALine::RULE, '1');
    }

    /** @return iterable<string, array{string, int, float, float, ?int, bool, list<float>}> */
    public static function threePieces(): iterable
    {
        // 3 x 12.345 = 37.035, less 3 x 0.125 = 36.660, less the coupon of 10 = 26.660. A third is 8.88666: 8.887, two thirds 17.773, all 26.660.
        yield 'dinars with a coupon' => ['KW', self::KUWAITI_PRODUCT, 12.345, 0.125, null, true, [8.887, 8.886, 8.887]];
        // 3 x 12.340 = 37.020 and 5 per cent of it is 1.851, together 38.871. A third is 12.957 to the last fils.
        yield 'dinars with their tax' => ['KW', self::KUWAITI_PRODUCT, 12.34, 0.0, self::MUNICIPALITY_FEE, false, [12.957, 12.957, 12.957]];
        // This shop keeps dollars and shows riyals at 3.75. 3 x 33.40 = 100.20, less 3 x 0.05 = 100.05, less the coupon of 10 = 90.05, which is 337.6875 riyals.
        // A third is 112.5625: 112.56 riyals, which is 30.016. Two thirds are 225.125: 225.13 riyals, which is 60.034667. The last piece ends on 90.05.
        yield 'riyals with a coupon' => ['SA', self::SAUDI_PRODUCT, 33.4, 0.05, null, true, [30.016, 30.018667, 30.015333]];
        // 3 x 100 = 300 and 15 per cent of it is 45, together 345.
        yield 'riyals with their tax' => ['SA', self::SAUDI_PRODUCT, 100.0, 0.0, self::VAT, false, [115.0, 115.0, 115.0]];
    }

    /** @param list<float> $expected */
    #[DataProvider('threePieces')]
    public function test_the_parts_add_up_to_the_line_and_the_books_end_where_they_began(
        string $country, int $productId, float $price, float $discount, ?int $tax, bool $withACoupon, array $expected,
    ): void {
        $order = $this->sellThroughTheCheckout(
            country: $country, productId: $productId, price: $price, discount: $discount, tax: $tax, quantity: 3, coupon: $withACoupon ? $this->aCouponOfTen($country) : null,
        );
        $this->deliverTheOrder($order);
        $commission = round((float) DB::table('orders')->where('id', $order->id)->value('admin_commission'), 4);
        $this->assertGreaterThan(0, $commission);
        $line = (int) DB::table('order_details')->where('order_id', $order->id)->value('id');

        foreach ($expected as $amount) {
            $this->ask($order, $line, 1)->assertOk();
            $refund = DB::table('refund_requests')->latest('id')->first();
            $this->assertSame([$amount, 1], [round((float) $refund->amount, 6), (int) $refund->quantity]);
            $this->approveTheRefund($refund);
            $this->flushHeaders();
        }

        $this->ask($order, $line, 1)->assertStatus(302);
        $this->ask($order, $line, null)->assertStatus(302);
        $this->assertDatabaseCount('refund_requests', 3);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->onTheLedger()], 'the shop holds nothing of a sale that came back whole');
        $this->assertSame($commission, round((float) DB::table('refund_transactions')->sum('commission_given_back'), 4), 'all of the commission went back');
    }

    public function test_two_pieces_and_then_one_give_back_what_three_do(): void
    {
        [$order, $line] = $this->threeOfThem('KW', self::KUWAITI_PRODUCT, 12.345);

        // 37.035: two thirds are 24.690 and the last 12.345.
        $this->ask($order, $line, 2)->assertOk();
        $this->ask($order, $line, 2)->assertStatus(302);
        $this->ask($order, $line, 1)->assertOk();

        $this->assertSame([24.69, 12.345], DB::table('refund_requests')->orderBy('id')->pluck('amount')->map(static fn (mixed $amount): float => round((float) $amount, 6))->all());
    }

    public function test_no_more_than_were_bought_and_no_fewer_than_one(): void
    {
        [$order, $line] = $this->threeOfThem('SA', self::SAUDI_PRODUCT, 10);

        $this->ask($order, $line, 4)->assertStatus(302);
        $this->assertArrayHasKey('errors', $this->ask($order, $line, 0)->json());
        $this->assertDatabaseCount('refund_requests', 0);
        $this->assertDatabaseHas('order_details', ['id' => $line, 'refund_request' => 0]);
    }

    public function test_an_app_that_names_no_number_sends_back_all_that_is_left(): void
    {
        [$order, $line] = $this->threeOfThem('SA', self::SAUDI_PRODUCT, 10);
        $this->ask($order, $line, 1)->assertOk();
        $this->ask($order, $line, null)->assertOk();

        $this->assertSame([[1, 10.0], [2, 20.0]], DB::table('refund_requests')->orderBy('id')->get()->map(static fn (object $row): array => [(int) $row->quantity, (float) $row->amount])->all());
    }

    public function test_while_the_switch_is_off_a_line_goes_back_whole_whatever_is_asked(): void
    {
        WalletTables::setSetting(PiecesOfALine::RULE, '0');
        [$order, $line] = $this->threeOfThem('SA', self::SAUDI_PRODUCT, 10);
        $this->ask($order, $line, 1)->assertOk();
        $this->ask($order, $line, 1)->assertStatus(302);

        $refund = DB::table('refund_requests')->sole();
        $this->assertSame([null, 30.0], [$refund->quantity, (float) $refund->amount]);
    }

    public function test_the_form_says_what_is_left_and_what_each_number_is_worth(): void
    {
        WalletTables::setSetting(ReasonsForAReturn::LIST_IS_USED, '1');
        [$order, $line] = $this->threeOfThem('KW', self::KUWAITI_PRODUCT, 12.345);
        $this->ask($order, $line, 1, ['reason_code' => 'it_arrived_damaged', 'refund_reason' => ''])->assertOk();

        $form = $this->asTheApp(customer: $order->customer, country: 'KW')->getJson('/api/v1/customer/order/refund?order_details_id=' . $line)->assertOk()->json();
        $this->assertSame([true, 2, [12.345, 24.69], false], [$form['by_the_piece'], $form['pieces_left'], array_map(static fn (float $worth): float => round($worth, 6), $form['worth']), $form['already_requested']]);
        $this->assertSame(ReasonsForAReturn::TO_BEGIN_WITH, array_column($form['reasons'], 'code'));
        $this->assertDatabaseHas('refund_requests', ['order_details_id' => $line, 'reason_code' => 'it_arrived_damaged', 'refund_reason' => translate('it_arrived_damaged')]);
        $this->assertArrayHasKey('errors', $this->ask($order, $line, 1, ['reason_code' => 'nobody_offers_this'])->json());
    }

    public function test_the_points_of_a_line_go_back_piece_by_piece_and_never_more_than_there_are(): void
    {
        [$order, $line] = $this->threeOfThem('SA', self::SAUDI_PRODUCT, 10);
        $this->ask($order, $line, 1);
        $this->ask($order, $line, 1);
        $this->ask($order, $line, 1);

        // Twenty points on three pieces: 6, then 13 - 6 = 7, then the 7 that are left.
        $points = DB::table('refund_requests')->orderBy('id')->get()->map(static fn (object $refund): float => app(PiecesOfALine::class)->pointsOf(refund: (array) $refund, pointsOfTheLine: 20.0))->all();
        $this->assertSame([6.0, 7.0, 7.0], $points);
        $this->assertSame(20.0, app(PiecesOfALine::class)->pointsOf(refund: ['id' => 9, 'order_details_id' => $line, 'quantity' => null], pointsOfTheLine: 20.0), 'a request of before is of the whole line');
    }

    public function test_the_return_that_is_opened_is_of_the_pieces_that_come_back(): void
    {
        [$order, $line] = $this->threeOfThem('SA', self::SAUDI_PRODUCT, 10);
        $this->ask($order, $line, 2)->assertOk();
        $refund = RefundRequest::query()->sole();

        $return = app(ReturnLogisticsService::class)->openForApprovedRefund(refund: $refund, orderDetails: OrderDetail::query()->find($line), sellerId: self::TILL_SELLER);

        $this->assertSame(2, $return?->qty);
        $told = $this->asTheApp(customer: $order->customer, country: 'SA')->getJson('/api/v1/customer/order/refund-details?id=' . $line)->assertOk()->json('requests.0');
        $this->assertSame([2, 20, 'authorized'], [$told['quantity'], $told['amount'], $told['return_shipment']['status']]);
    }

    /** @return array{0: object, 1: int} a delivered order of three pieces and its line */
    private function threeOfThem(string $country, int $productId, float $price): array
    {
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: $price, quantity: 3);
        $this->deliverTheOrder($order);

        return [$order, (int) DB::table('order_details')->where('order_id', $order->id)->value('id')];
    }

    /** @param array<string, mixed> $more */
    private function ask(object $order, int $line, ?int $pieces, array $more = []): TestResponse
    {
        $this->flushHeaders();
        $answer = $this->asCustomer($order->customer)->postJson('/api/v1/customer/order/refund-store', array_filter(
            $more + ['order_details_id' => $line, 'amount' => 1, 'refund_reason' => 'Damaged on arrival', 'quantity' => $pieces],
            static fn (mixed $value): bool => $value !== null,
        ));
        $this->flushHeaders();

        return $answer;
    }

    private function aCouponOfTen(string $country): string
    {
        $this->createTheSettlementTables();
        $this->runCouponCountryMigration();
        CouponCountry::flush();
        $this->giveCoupon(code: 'TEN-' . $country, country: $country, attributes: [
            'coupon_bearer' => 'seller', 'seller_id' => self::TILL_SELLER, 'discount' => 10, 'start_date' => '2020-01-01', 'expire_date' => '2099-12-31',
        ]);

        return 'TEN-' . $country;
    }

    private function earned(): float
    {
        return round((float) DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->value('total_earning') - 1000, 4) + 0.0;
    }

    private function onTheLedger(): float
    {
        return round((float) DB::table('vendor_ledger_entries')->sum(DB::raw('credit - debit')), 4) + 0.0;
    }
}
