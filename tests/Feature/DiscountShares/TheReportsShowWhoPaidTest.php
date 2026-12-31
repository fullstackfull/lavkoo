<?php

namespace Tests\Feature\DiscountShares;

use App\Http\Controllers\Vendor\TransactionReportController;
use App\Models\DiscountAgreement;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\VendorLedgerEntry;
use App\Services\Admin\Reports\EarningReportsService;
use App\Services\Admin\Reports\ExpenseReportService;
use App\Services\Admin\Reports\TransactionReportService;
use App\Services\Checkout\BundleOffers;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\WhoBoreTheDiscounts;
use App\Services\Marketplace\SellerLedgerStatementService;
use App\Services\Marketplace\SellerOrderBreakdownService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\CountsQueries;
use Tests\Support\SharesADiscountWithAShop;

/**
 * One basket of the platform's own product at 100, a shop's at 60 and another shop's at 40, with ten per cent off as a set and a coupon of ten on the first
 * shop's goods, delivered, and read back from every report that says what a discount cost and whom. The first shop agreed to 40 per cent of the set and to 30 of
 * the coupon; the second said nothing.
 */
class TheReportsShowWhoPaidTest extends ApiAddressTestCase
{
    use CountsQueries;
    use SharesADiscountWithAShop;

    /** @var Collection<int, object> */
    private Collection $orders;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfSharedDiscounts();
        $this->openAnotherShop();
        $products = [
            $this->aProductOf(null, self::SAUDI_PRODUCT, 501, 100),
            $this->aProductOf(self::TILL_SELLER, self::SAUDI_PRODUCT, 601, 60),
            $this->aProductOf(self::ANOTHER_SELLER, self::SAUDI_PRODUCT, 701, 40),
        ];
        $set = $this->sellASet(productIds: $products, percent: 10, attributes: ['settings' => [
            'product_ids' => implode(',', $products), 'discount' => 10, 'who_pays' => 'shared', 'shop_share' => 40,
        ]]);
        $coupon = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 30);
        $this->theShopSays(DiscountAgreement::ACCEPTED, BundleOffers::termsOfASection(['settings' => $set->settings]));
        $this->theShopSays(DiscountAgreement::ACCEPTED, DiscountTerms::ofCoupon($coupon));

        $this->orders = $this->sellTogether('SA', $products, coupon: $coupon->code);
        $this->orders->each(fn (object $order) => $this->deliverTheOrder($order));
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_expense_of_each_party_is_its_part_and_the_two_are_the_whole_discount(): void
    {
        $orders = Order::query()->get();
        $platform = app(ExpenseReportService::class)->expenseBorneBy(orders: $orders, couponBearer: 'inhouse');
        $shop = app(ExpenseReportService::class)->expenseBorneBy(orders: $orders, couponBearer: 'seller');

        $this->assertEqualsWithDelta([7.0, 10 + 3.6 + 4], [$platform['coupon_discount'], $platform['set_discount']], 1e-9);
        $this->assertEqualsWithDelta([3.0, 2.4], [$shop['coupon_discount'], $shop['set_discount']], 1e-9);
        $given = DB::table('orders')->sum('discount_amount') + DB::table('order_details')->sum('bundle_discount');
        $this->assertEqualsWithDelta($given, $platform['total_expense'] + $shop['total_expense'], 1e-9);
    }

    public function test_the_records_of_the_orders_of_a_report_are_read_once(): void
    {
        $orders = Order::query()->get();
        $whoBore = app(WhoBoreTheDiscounts::class);

        $this->assertGreaterThan(2, $orders->count());
        $this->assertLessThanOrEqual(2, $this->queriesOf(static fn () => $whoBore->read(orders: $orders)), 'whether there are records, and the records');
        $this->assertSame(0, $this->queriesOf(static function () use ($whoBore, $orders): void {
            $whoBore->read(orders: $orders);
            $orders->each(static fn (Order $order): array => $whoBore->recordedOf($order));
        }));
    }

    /** The charts add up in SQL what the figures beside them add up from the orders. */
    public function test_the_chart_of_a_period_is_the_figure_of_the_period(): void
    {
        foreach ([DiscountTerms::PLATFORM => 24.6, DiscountTerms::SHOP => 5.4] as $party => $borne) {
            $bySql = Order::query()->selectRaw('SUM(' . WhoBoreTheDiscounts::borneBySql($party) . ') as borne')->value('borne');
            $this->assertEqualsWithDelta($borne, $bySql, 1e-9, $party);
        }

        DB::table('order_discount_shares')->delete();
        DB::table('orders')->update(['coupon_discount_bearer' => 'seller']);
        $bySql = Order::query()->selectRaw('SUM(' . WhoBoreTheDiscounts::borneBySql(DiscountTerms::SHOP) . ') as borne')->value('borne');
        $this->assertEqualsWithDelta(10, $bySql, 1e-9, 'an order without a record is answered as it always was');
    }

    public function test_the_list_of_a_shops_expenses_holds_the_orders_it_bore_a_part_of(): void
    {
        $this->actingAs(\App\Models\Seller::findOrFail(self::TILL_SELLER), 'seller');
        DB::table('orders')->update(['order_type' => 'default_type', 'free_delivery_bearer' => null]);
        $day = Carbon::parse(DB::table('orders')->max('created_at'))->toDateString();
        $listed = app(TransactionReportController::class)->getExpenseTransactionList(request()->merge(['date_type' => 'custom_date', 'from' => $day, 'to' => $day]))->getData()['expense_transactions_table']->pluck('id')->all();

        $this->assertSame([$this->orders[self::TILL_SELLER]->id], $listed);
    }

    public function test_the_transaction_report_says_what_each_shop_was_paid(): void
    {
        $rows = collect(app(TransactionReportService::class)->getOrderTransactionListFormatedData(OrderTransaction::with('order')->get()))->keyBy('order_id');

        foreach ([self::TILL_SELLER => [10.6, 5.4], self::ANOTHER_SELLER => [4.0, 0.0]] as $seller => [$platform, $shop]) {
            $row = $rows[$this->orders[$seller]->id];
            $this->assertEqualsWithDelta([$platform, $shop], [$row['admin_discount'], $row['vendor_discount']], 1e-9);
            $this->assertEqualsWithDelta($this->earned($seller), $row['vendor_net_income'], 0.0051, 'the net income is what its wallet was given');
            $this->assertEqualsWithDelta($this->onTheLedger($seller), $row['vendor_net_income'], 0.0051);
        }
    }

    public function test_the_earning_report_leaves_the_shop_what_it_was_paid(): void
    {
        $report = app(EarningReportsService::class);
        foreach ([self::TILL_SELLER, self::ANOTHER_SELLER] as $seller) {
            $order = Order::query()->findOrFail($this->orders[$seller]->id);
            $left = $report->getEarnFormOrderAmount($order, 'seller') - $report->getDiscountGivenFormOrderAmount($order, 'seller') - $order->admin_commission;
            $this->assertEqualsWithDelta($this->earned($seller), $left, 0.0051);
        }
        $given = Order::query()->get()->sum(fn (Order $order): float => $report->getDiscountGivenFormOrderAmount($order, 'admin'));
        $this->assertEqualsWithDelta(24.6, $given, 1e-9);
    }

    public function test_the_shop_reads_on_its_order_who_paid_and_what_it_gets(): void
    {
        $order = $this->orders[self::TILL_SELLER];
        $earning = app(SellerOrderBreakdownService::class)->breakdownFor($order->id, self::TILL_SELLER);

        $this->assertSame([
            ['source' => 'coupon', 'discount' => 10.0, 'paid_by_the_platform' => 7.0, 'paid_by_the_shop' => 3.0],
            ['source' => 'set', 'discount' => 6.0, 'paid_by_the_platform' => 3.6, 'paid_by_the_shop' => 2.4],
        ], $earning['discounts']);
        $this->assertEqualsWithDelta($this->onTheLedger(), $earning['seller_receives'], 0.0051);
        $this->assertContains(VendorLedgerEntry::TYPE_DISCOUNT_SHARE, app(SellerLedgerStatementService::class)->entryTypes());
        $this->assertContains(VendorLedgerEntry::TYPE_DISCOUNT_SHARE, array_column($earning['ledger'], 'entry_type'));

        $page = view('vendor-views.order.partials._seller-earning', ['order' => Order::query()->findOrFail($order->id), 'sellerEarning' => $earning])->render();
        foreach (['39.76', '20.25'] as $sumOfAll) {
            $this->assertStringNotContainsString($sumOfAll, $page, 'each discount stands on its own row');
        }
        foreach (['26.25', '11.25', '13.50', '9.00'] as $part) {
            $this->assertStringContainsString($part, $page);
        }
    }
}
