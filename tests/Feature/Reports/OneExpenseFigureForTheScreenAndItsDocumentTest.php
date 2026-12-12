<?php

namespace Tests\Feature\Reports;

use App\Models\Coupon;
use App\Models\Order;
use App\Services\Admin\Reports\ExpenseReportService;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * What a storefront's discounts cost the party that bore them is one figure, whichever surface prints it.
 *
 * The same family as {@see ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest}, one report on. The expense report's
 * arithmetic was written five times: the operator's screen and its summary document, which already shared
 * `ExpenseTransactionReportController::getExpenseTransactionSummary()`; the vendor's screen and the vendor's summary
 * document, which shared nothing; and a fifth, whole copy of the operator's report in
 * `Admin/TransactionReportController` that no route and no staff-permission entry named, deleted with this test.
 *
 * The defects the five copies published, each pinned by a case below:
 *
 *   - the routed operator summary made its total by adding four parts, and counted a free-delivery coupon in two of
 *     them: once as the free delivery it paid for, and again in the coupon discount, which asked only who bore the
 *     coupon. A 60 free-delivery coupon was published as 120 of expense;
 *   - the vendor's document asked whether a coupon was a free-delivery coupon without asking who bore it, so a coupon
 *     the PLATFORM bore was published to the vendor as free delivery the vendor had paid for -- and the operator's own
 *     report charged the same money to the platform, so one coupon was charged to two parties;
 *   - the vendor's document counted the free shipping over an order amount without asking `is_shipping_free`, where its
 *     screen asked, and put it in a row of its own where the screen counts it as free delivery.
 *
 * The two divergences of that third line cannot differ on orders this code writes: `OrderManager::getVendorWiseCartList()` sets
 * `is_shipping_free` in the same breath as the `extra_discount` and the `free_delivery_bearer` a report matches on, and
 * `OrderEditManager` writes the discount only when the shipping was free. They are a divergence in the code, reachable
 * from a row another writer could leave behind, and they are closed by asking the question in one place.
 *
 * The orders are built in memory with the `coupon` relation set by hand: `isset($order->coupon)` LOADS an unset
 * relation, so a null relation is the honest shape of an order with no coupon. Nothing here needs a schema -- what is
 * under test is arithmetic over rows a report has already loaded.
 */
class OneExpenseFigureForTheScreenAndItsDocumentTest extends TestCase
{
    /** The controllers that may hand an expense figure to a screen or a document. */
    private const THE_SURFACES_OF_THE_EXPENSE_REPORT = [
        'app/Http/Controllers/Admin/ExpenseTransactionReportController.php',
        'app/Http/Controllers/Vendor/TransactionReportController.php',
        'app/Http/Controllers/Admin/TransactionReportController.php',
    ];

    /** Each document, and the controller that is handed its figures. */
    private const THE_DOCUMENT_AND_ITS_CONTROLLER = [
        'resources/views/admin-views/transaction/expense_transaction_summary_report_pdf.blade.php'
            => 'app/Http/Controllers/Admin/ExpenseTransactionReportController.php',
        'resources/views/vendor-views/transaction/expense_transaction_summary_report_pdf.blade.php'
            => 'app/Http/Controllers/Vendor/TransactionReportController.php',
    ];

    public function test_a_free_delivery_coupon_the_platform_bore_is_its_expense_once(): void
    {
        $expense = $this->expenseOf(
            [['coupon_discount_bearer' => 'inhouse', 'discount_amount' => 60]],
            'inhouse',
            [['coupon_type' => 'free_delivery']],
        );

        self::assertSame(60.0, $expense['free_delivery_coupon'], 'the free delivery the platform paid for');
        self::assertSame(0.0, $expense['coupon_discount'], 'and it is not also a coupon discount');
        self::assertSame(60.0, $expense['total_expense'], 'so the total is 60, where the four added parts made it 120');
    }

    public function test_the_free_delivery_a_screen_shows_is_the_two_rows_its_document_prints(): void
    {
        $expense = $this->expenseOf(
            [
                ['coupon_discount_bearer' => 'inhouse', 'discount_amount' => 60],
                ['free_delivery_bearer' => 'admin', 'extra_discount' => 25, 'is_shipping_free' => 1],
            ],
            'inhouse',
            [['coupon_type' => 'free_delivery'], null],
        );

        self::assertSame(60.0, $expense['free_delivery_coupon']);
        self::assertSame(25.0, $expense['free_over_amount_discount']);
        self::assertSame(85.0, $expense['free_delivery'], 'the card on the screen is the two rows of the document');
    }

    public function test_the_four_figures_a_document_prints_add_up_to_the_total_beside_them(): void
    {
        $expense = $this->expenseOf(
            [
                ['coupon_discount_bearer' => 'inhouse', 'discount_amount' => 40],
                ['coupon_discount_bearer' => 'inhouse', 'discount_amount' => 60],
                ['free_delivery_bearer' => 'admin', 'extra_discount' => 25, 'is_shipping_free' => 1],
                ['refer_and_earn_discount' => 15],
            ],
            'inhouse',
            [null, ['coupon_type' => 'free_delivery'], null, null],
        );

        self::assertSame(40.0, $expense['coupon_discount']);
        self::assertSame(60.0, $expense['free_delivery_coupon']);
        self::assertSame(25.0, $expense['free_over_amount_discount']);
        self::assertSame(15.0, $expense['referral_discount']);
        self::assertSame(
            $expense['coupon_discount'] + $expense['free_delivery_coupon']
                + $expense['free_over_amount_discount'] + $expense['referral_discount'],
            $expense['total_expense'],
            'the rows of the document are the total printed beside them',
        );
    }

    public function test_a_coupon_the_platform_bore_is_not_the_vendors_free_delivery(): void
    {
        $order = [
            'seller_is' => 'seller',
            'coupon_discount_bearer' => 'inhouse',
            'discount_amount' => 80,
            'free_delivery_bearer' => 'seller',
            'extra_discount' => 30,
            'is_shipping_free' => 1,
        ];
        $itsCoupon = [['coupon_type' => 'free_delivery']];

        $vendors = $this->expenseOf([$order], 'seller', $itsCoupon);
        $platforms = $this->expenseOf([$order], 'inhouse', $itsCoupon);

        self::assertSame(0.0, $vendors['free_delivery_coupon'], 'the vendor did not pay for this free delivery');
        self::assertSame(30.0, $vendors['free_over_amount_discount'], 'only their own free shipping is theirs');
        self::assertSame(30.0, $vendors['total_expense'], 'where their document published 80 of it as well');
        self::assertSame(80.0, $platforms['free_delivery_coupon'], 'the 80 is the platform\'s, and is charged once');
    }

    public function test_the_in_house_shops_own_seller_borne_coupon_is_the_platforms_expense(): void
    {
        $expense = $this->expenseOf(
            [['seller_is' => 'admin', 'coupon_discount_bearer' => 'seller', 'discount_amount' => 45]],
            'inhouse',
        );

        self::assertSame(45.0, $expense['coupon_discount'], 'the question TransactionReportService asks of the same column');
        self::assertSame(45.0, $expense['total_expense']);
    }

    public function test_free_shipping_is_an_expense_only_where_the_order_says_the_shipping_was_free(): void
    {
        $shippingWasNotFree = $this->expenseOf(
            [['seller_is' => 'seller', 'coupon_discount_bearer' => 'seller', 'free_delivery_bearer' => 'seller', 'extra_discount' => 30]],
            'seller',
        );
        $shippingWasFree = $this->expenseOf(
            [['seller_is' => 'seller', 'coupon_discount_bearer' => 'seller', 'free_delivery_bearer' => 'seller', 'extra_discount' => 30, 'is_shipping_free' => 1]],
            'seller',
        );

        self::assertSame(0.0, $shippingWasNotFree['free_over_amount_discount']);
        self::assertSame(0.0, $shippingWasNotFree['total_expense'], 'the total asks the same question as the row');
        self::assertSame(30.0, $shippingWasFree['free_over_amount_discount']);
        self::assertSame(30.0, $shippingWasFree['total_expense']);
    }

    public function test_a_referral_discount_is_the_platforms_expense_and_never_a_vendors(): void
    {
        $order = [['seller_is' => 'seller', 'coupon_discount_bearer' => 'seller', 'refer_and_earn_discount' => 15]];

        self::assertSame(15.0, $this->expenseOf($order, 'inhouse')['referral_discount']);
        self::assertSame(0.0, $this->expenseOf($order, 'seller')['referral_discount'], 'no vendor pays for a referral');
        self::assertSame(0.0, $this->expenseOf($order, 'seller')['total_expense']);
    }

    public function test_no_party_bears_a_storefronts_discounts_under_a_name_the_report_does_not_know(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ExpenseReportService::class)->expenseBorneBy(orders: [], couponBearer: 'admin');
    }

    public function test_no_surface_of_the_expense_report_totals_its_own_money(): void
    {
        $figures = 'total_expense|free_delivery|freeDelivery[A-Za-z]*|coupon_discount|couponDiscount[A-Za-z]*'
            . '|free_over_amount_discount|freeOverAmountDiscount|referral_?[Dd]iscount[A-Za-z]*';

        foreach (self::THE_SURFACES_OF_THE_EXPENSE_REPORT as $surface) {
            $accumulated = [];
            foreach (explode("\n", (string) file_get_contents(base_path($surface))) as $number => $line) {
                if (preg_match('/\$(' . $figures . ')\s*\+=/', $line, $found)) {
                    $accumulated[] = ($number + 1) . ': ' . trim($line);
                }
            }

            self::assertSame([], $accumulated, $surface . ' works an expense figure out for itself: ' . implode(' | ', $accumulated));
        }
    }

    public function test_the_operators_expense_report_is_the_one_the_panel_routes_to(): void
    {
        $theControllerWithNoExpenseDuties = (string) file_get_contents(
            base_path('app/Http/Controllers/Admin/TransactionReportController.php'),
        );
        $theStaffRegister = (string) file_get_contents(base_path('app/Services/Staff/StaffOrderRoutes.php'));

        self::assertStringNotContainsStringIgnoringCase(
            'expense',
            $theControllerWithNoExpenseDuties,
            'the fifth copy of the operator expense report, which no route and no staff entry named, stays deleted',
        );
        self::assertMatchesRegularExpression(
            '/ExpenseTransactionReportController::class => \[\s*(\n\s*\'[A-Za-z]+\' => \[[^\]]*\],)+/',
            $theStaffRegister,
            'and the routed one keeps its own staff-permission entries',
        );
    }

    public function test_both_expense_documents_are_handed_every_figure_their_view_reads(): void
    {
        foreach (self::THE_DOCUMENT_AND_ITS_CONTROLLER as $document => $controller) {
            preg_match_all(
                '/\$data\[\'([a-zA-Z_]+)\'\]/',
                (string) file_get_contents(base_path($document)),
                $read,
            );
            $handedOver = (string) file_get_contents(base_path($controller));

            foreach (array_unique($read[1]) as $figure) {
                self::assertStringContainsString(
                    "'" . $figure . "' =>",
                    $handedOver,
                    $document . ' prints ' . $figure . ', which ' . $controller . ' never puts in its data',
                );
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $orders
     * @param array<int, array<string, mixed>|null> $coupons the coupon of each order, in the same order
     *
     * @return array<string, float>
     */
    private function expenseOf(array $orders, string $couponBearer, array $coupons = []): array
    {
        $theOrders = [];
        foreach ($orders as $position => $order) {
            $theOrder = (new Order())->forceFill(array_merge([
                'id' => $position + 1,
                'seller_is' => 'admin',
                'order_status' => 'delivered',
                'order_type' => 'default_type',
                'coupon_discount_bearer' => 'inhouse',
                'discount_amount' => 0,
                'free_delivery_bearer' => null,
                'extra_discount' => 0,
                'is_shipping_free' => 0,
                'refer_and_earn_discount' => 0,
            ], $order));

            $itsCoupon = $coupons[$position] ?? null;
            $theOrder->setRelation('coupon', $itsCoupon === null ? null : (new Coupon())->forceFill($itsCoupon));

            $theOrders[] = $theOrder;
        }

        return app(ExpenseReportService::class)->expenseBorneBy(orders: $theOrders, couponBearer: $couponBearer);
    }
}
