<?php

namespace Tests\Feature\Reports;

use App\Models\BusinessSetting;
use App\Models\Currency;
use App\Models\OrderTransaction;
use App\Models\Shop;
use App\Services\Admin\Reports\TransactionReportService;
use App\Services\Admin\Reports\TransectionReportPdfService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsATransactionReportRow;
use Tests\TestCase;

/**
 * The money a transaction-report DOCUMENT prints is the total of the column the SCREEN it summarises shows.
 *
 * One report, three owners of the same labelled figures, found by `docs/gcc/tools/which_figures_are_worked_out_twice.php`
 * (740 shared runs between `Vendor/TransactionReportController::getOrderTransactionListData` and the same class's
 * `order_transaction_summary_pdf`):
 *
 *   1. the SCREEN of both panels -- {@see TransactionReportService::getOrderTransactionListFormatedData()}, called from
 *      `Admin/TransactionReportController` twice and `Vendor/TransactionReportController` once;
 *   2. the ADMIN document -- {@see TransectionReportPdfService::calculateTotals()};
 *   3. the VENDOR document -- its own ~120 inline lines, now deleted.
 *
 * Measured divergences over the same transactions, before this was collapsed. Each is a figure a reader can put beside the
 * screen's own column and find different:
 *
 *   - `total_discounted_amount`: both documents were `price - discount - coupon`, the column is
 *     `price - discount - coupon - referral`. The documents print the referral discount as a line of their own, so the
 *     referral is a discount this report already accounts for.
 *   - `total_deliveryman_incentive`: the admin document added `deliveryman_charge` for EVERY transaction with no condition
 *     at all -- a parcel no deliveryman carried included -- the vendor document wanted four conditions, and the column wants
 *     two (`self_delivery` and a deliveryman).
 *   - the admin and seller coupon-discount predicates: the service asks `seller_is == 'admin' ||` and `seller_is == 'seller' &&`,
 *     and neither document did. The first bites an in-house order whose coupon is borne by the seller.
 *   - the vendor's own net income: `TransactionReportService::getVendorNetIncome()` has two terms commented OUT -- the
 *     in-house coupon bearer's discount added back, and the seller-borne free delivery subtracted -- and both documents still
 *     applied them. The books have since answered which: the delivery pays the shop the coupon the platform bears, and moves nothing
 *     for a delivery the shop carried for nothing. {@see \Tests\Feature\Money\TheNetIncomeOfTheReportIsWhatTheWalletsGotTest}.
 *
 * So the rule landed here is the one the labels already state: a summary row named after a column IS that column's total, and
 * the column is the service's. Where the three disagreed the screen won, because three screens already show it and the two
 * documents did not even agree with each other.
 *
 * ONE DELIBERATE EXCEPTION, pinned below so nobody "fixes" it: `total_order_amount` is
 * `order_amount + edit_due_amount - edit_return_amount`. The screen shows those three as three columns and the document has
 * one row, so the row is their net rather than the raw column.
 *
 * The transactions are built in memory, with every relation the two services read set by hand. Nothing here needs a schema:
 * what is under test is arithmetic over rows that are already loaded, and a fixture would only add a way for it to be wrong.
 */
class ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest extends TestCase
{
    use BuildsATransactionReportRow;

    /** Every money row of the document, against the column of the screen it totals. */
    private const ROW_OF_THE_DOCUMENT_TO_COLUMN_OF_THE_SCREEN = [
        'total_ordered_product_price' => 'total_product_amount',
        'total_product_discount' => 'product_discount',
        'total_coupon_discount' => 'coupon_discount',
        'total_referral_discount' => 'referral_discount',
        'total_discounted_amount' => 'discounted_amount',
        'total_tax' => 'tax',
        'total_delivery_charge' => 'shipping_charge',
        'total_admin_discount' => 'admin_discount',
        'total_seller_discount' => 'vendor_discount',
        'total_admin_commission' => 'admin_commission',
        'total_admin_net_income' => 'admin_net_income',
        'total_seller_net_income' => 'vendor_net_income',
        'total_deliveryman_incentive' => 'deliveryman_incentive',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // The row builder asks `getInHouseShopConfig()` for the in-house shop's name, which reads the `shops` table through the
        // cache and CREATES a default shop when it finds none. Seeding the cache is how an in-house row is read here without a
        // schema; the name is never asserted, only the money beside it.
        Cache::put(CACHE_IN_HOUSE_SHOP_TABLE, (new Shop())->forceFill(['name' => 'The in-house shop']), CACHE_FOR_3_HOURS);
    }

    /**
     * The first divergence, and the one a vendor reconciling the document against the screen meets first: a referral discount
     * the column takes off and the document did not.
     */
    public function test_the_discounted_amount_the_document_prints_is_the_total_of_the_column_the_screen_shows(): void
    {
        $transactions = $this->transactions([
            $this->aTransaction(
                order: ['discount_amount' => 50, 'discount_type' => 'coupon_discount', 'refer_and_earn_discount' => 25],
                line: ['order_details_sum_price' => 1000, 'order_details_sum_discount' => 100],
                coupon: ['coupon_type' => 'discount_on_purchase'],
            ),
        ]);

        $this->assertSame(
            [825.0],
            $this->columnOfTheScreen('discounted_amount', $transactions),
            'the screen stopped taking the referral discount off the line, so this no longer measures what it was written for',
        );

        $this->assertSame(
            825.0,
            $this->rowOfTheDocument('total_discounted_amount', $transactions),
            'the document prints a discounted amount that is not the total of the column of the same name',
        );
    }

    /**
     * The second: an incentive for a delivery no deliveryman made. `deliveryman_charge` is a column of every order, and the
     * admin document added it whatever carried the parcel.
     */
    public function test_the_deliveryman_incentive_the_document_prints_counts_only_the_deliveries_the_screen_counts(): void
    {
        $transactions = $this->transactions([
            $this->aTransaction(
                order: ['deliveryman_charge' => 40, 'delivery_type' => 'third_party_delivery', 'delivery_man_id' => null],
            ),
            $this->aTransaction(
                order: ['deliveryman_charge' => 15, 'delivery_type' => 'self_delivery', 'delivery_man_id' => 9],
            ),
        ]);

        $this->assertSame(
            [0.0, 15.0],
            $this->columnOfTheScreen('deliveryman_incentive', $transactions),
            'the screen credits an incentive for a parcel no deliveryman carried, so the column is no longer the narrower rule',
        );

        $this->assertSame(
            15.0,
            $this->rowOfTheDocument('total_deliveryman_incentive', $transactions),
            'the document credits an incentive the screen does not show on any line',
        );
    }

    /** The third: an in-house sale whose coupon the seller bears is still the in-house shop's own discount on the screen. */
    public function test_an_in_house_sales_coupon_is_the_in_house_discount_in_the_document_as_it_is_on_the_screen(): void
    {
        $transactions = $this->transactions([
            $this->aTransaction(
                transaction: ['seller_is' => 'admin'],
                order: [
                    'seller_is' => 'admin',
                    'coupon_discount_bearer' => 'seller',
                    'discount_type' => 'coupon_discount',
                    'discount_amount' => 60,
                ],
                coupon: ['coupon_type' => 'discount_on_purchase'],
            ),
        ]);

        $this->assertSame(
            [60.0],
            $this->columnOfTheScreen('admin_discount', $transactions),
            'the screen stopped reading an in-house sale\'s coupon as the in-house discount, so this case is no longer the divergence',
        );

        $this->assertSame(
            60.0,
            $this->rowOfTheDocument('total_admin_discount', $transactions),
            'the document leaves an in-house sale\'s coupon out of the admin discount the screen shows',
        );
    }

    /** The fourth, and the one a vendor cares about most: what the shop is left, which is what its delivery put in its wallet. */
    public function test_the_vendors_net_income_in_the_document_is_the_vendors_net_income_on_the_screen(): void
    {
        $transactions = $this->transactions([
            $this->aTransaction(
                transaction: ['seller_is' => 'seller', 'order_amount' => 400, 'admin_commission' => 40],
                order: [
                    'seller_is' => 'seller',
                    'coupon_discount_bearer' => 'inhouse',
                    'discount_type' => 'coupon_discount',
                    'discount_amount' => 70,
                    'shipping_responsibility' => 'sellerwise_shipping',
                    'free_delivery_bearer' => 'seller',
                    'shipping_cost' => 30,
                ],
                coupon: ['coupon_type' => 'discount_on_purchase'],
            ),
        ]);

        $this->assertSame(
            [430.0],
            $this->columnOfTheScreen('vendor_net_income', $transactions),
            'the screen no longer answers 400 - 40 + 70, the order less the commission and with the coupon the platform pays the shop for',
        );

        $this->assertSame(
            430.0,
            $this->rowOfTheDocument('total_seller_net_income', $transactions),
            'the document pays the vendor a different net income from the one the screen shows them',
        );
    }

    /**
     * Who sold at the till, what the cashier typed, as what, and what it came to. The till takes a percentage of the goods after their own
     * discounts and the coupon, which is 850 here, and stores it as it was typed: the 15 is not 15 of anybody's money.
     *
     * @return array<string, array{0: string, 1: float, 2: string, 3: float}>
     */
    public static function whatACashierTookOff(): array
    {
        return [
            "a shop's sale, 20 in money" => ['seller', 20, 'amount', 20.0],
            "a shop's sale, 15 per cent" => ['seller', 15, 'percent', 127.5],
            "the platform's sale, 20 in money" => ['admin', 20, 'amount', 20.0],
            "the platform's sale, 15 per cent" => ['admin', 15, 'percent', 127.5],
        ];
    }

    /**
     * A counter sale's discount was in no column of this report, so its goods stood at a price nobody had paid and nothing on the line said
     * why the order came to less. Whoever sold at the till gave it away, beside the coupon of 50 that is theirs as well.
     */
    #[DataProvider('whatACashierTookOff')]
    public function test_what_a_cashier_took_off_comes_off_the_goods_and_stands_against_whoever_sold(
        string $soldBy,
        float $typed,
        string $kind,
        float $tookOff,
    ): void {
        $transactions = $this->transactions([$this->aCounterSale($soldBy, $typed, $kind)]);

        $figures = [
            ['discounted_amount', 'total_discounted_amount', 850.0 - $tookOff],
            ['vendor_discount', 'total_seller_discount', $soldBy === 'seller' ? 50.0 + $tookOff : 0.0],
            ['admin_discount', 'total_admin_discount', $soldBy === 'admin' ? 50.0 + $tookOff : 0.0],
        ];

        foreach ($figures as [$column, $row, $expected]) {
            $this->assertSame([$expected], $this->columnOfTheScreen($column, $transactions), "the screen's {$column}");
            $this->assertSame($expected, $this->rowOfTheDocument($row, $transactions), "the document's {$row}");
        }
    }

    /**
     * The paper of one order is printed from the same rows by a template of its own in each panel, which adds the figures up for itself. The
     * shop's paper is asked for by a shop, so only its own sales are printed on it.
     */
    #[DataProvider('whatACashierTookOff')]
    public function test_the_paper_of_one_counter_sale_says_what_the_reports_line_of_it_says(
        string $soldBy,
        float $typed,
        string $kind,
        float $tookOff,
    ): void {
        $sale = $this->aCounterSale($soldBy, $typed, $kind);
        $papers = $soldBy === 'seller'
            ? ['admin-views.transaction.order_wise_pdf', 'vendor-views.transaction.order_wise_pdf']
            : ['admin-views.transaction.order_wise_pdf'];

        foreach ($papers as $paper) {
            $printed = $this->thePaperOf($sale, $paper);

            $this->assertSame(850.0 - $tookOff, $this->figureBeside(printedLabel: translate('discounted_Amount'), printed: $printed), $paper);
            $this->assertSame($soldBy === 'seller' ? 50.0 + $tookOff : 0.0, $this->figureBeside(printedLabel: translate('vendor_Discount'), printed: $printed), $paper);
            $this->assertSame($soldBy === 'admin' ? 50.0 + $tookOff : 0.0, $this->figureBeside(printedLabel: translate('admin_Discount'), printed: $printed), $paper);
        }
    }

    /** The paper printed what a shop and the platform had left from sums of its own, which counted the delivery and a rider's parcel otherwise than the line did. */
    public function test_the_paper_of_one_order_leaves_the_shop_and_the_platform_what_the_reports_line_leaves_them(): void
    {
        $sale = $this->aTransaction(
            transaction: ['order_amount' => 500, 'admin_commission' => 45, 'delivery_charge' => 30],
            order: [
                'shipping_responsibility' => 'inhouse_shipping', 'shipping_cost' => 30, 'discount_type' => 'coupon_discount', 'discount_amount' => 20,
                'coupon_discount_bearer' => 'inhouse', 'refer_and_earn_discount' => 10,
            ],
            coupon: ['coupon_type' => 'discount_on_purchase'],
            deliverymanOfSeller: 0,
        );

        $this->assertSame([455.0], $this->columnOfTheScreen('vendor_net_income', $this->transactions([$sale])));
        $this->assertSame([45.0], $this->columnOfTheScreen('admin_net_income', $this->transactions([$sale])));
        $adminPaper = $this->thePaperOf($sale, 'admin-views.transaction.order_wise_pdf');
        $this->assertSame(455.0, $this->figureBeside(printedLabel: translate('vendor_Net_Income'), printed: $adminPaper));
        $this->assertSame(45.0, $this->figureBeside(printedLabel: translate('admin_Net_Income'), printed: $adminPaper));
        $shopPaper = $this->thePaperOf($sale, 'vendor-views.transaction.order_wise_pdf');
        $this->assertSame(455.0, $this->figureBeside(printedLabel: translate('vendor_Net_Income'), printed: $shopPaper));
    }

    /** On every other order that column is the delivery money of a free delivery: it was never part of the goods, and its bearer is named. */
    public function test_the_free_delivery_of_any_other_order_is_not_taken_off_its_goods(): void
    {
        $transactions = $this->transactions([
            $this->aTransaction(
                order: [
                    'order_type' => 'default_type', 'is_shipping_free' => 1, 'free_delivery_bearer' => 'admin',
                    'extra_discount' => 20, 'extra_discount_type' => 'free_shipping_over_order_amount',
                ],
                line: ['order_details_sum_price' => 1000, 'order_details_sum_discount' => 100],
            ),
        ]);

        $this->assertSame([900.0], $this->columnOfTheScreen('discounted_amount', $transactions));
        $this->assertSame([20.0], $this->columnOfTheScreen('admin_discount', $transactions), 'the free delivery is the platform\'s, once');
        $this->assertSame([0.0], $this->columnOfTheScreen('vendor_discount', $transactions), 'and not the shop\'s, though the shop is who sold');
    }

    /** The whole rule at once, over a set holding all three shapes: every money row of the document totals its own column. */
    public function test_every_money_row_of_the_document_is_the_total_of_its_own_column(): void
    {
        $transactions = $this->transactions([
            $this->aTransaction(
                transaction: ['seller_is' => 'seller', 'order_amount' => 400, 'admin_commission' => 40, 'tax' => 12, 'delivery_charge' => 7],
                order: [
                    'seller_is' => 'seller',
                    'order_amount' => 400,
                    'shipping_cost' => 30,
                    'deliveryman_charge' => 15,
                    'delivery_type' => 'self_delivery',
                    'delivery_man_id' => 9,
                    'discount_amount' => 50,
                    'discount_type' => 'coupon_discount',
                    'coupon_discount_bearer' => 'seller',
                    'refer_and_earn_discount' => 25,
                    'shipping_responsibility' => 'sellerwise_shipping',
                ],
                line: ['order_details_sum_price' => 1000, 'order_details_sum_discount' => 100],
                coupon: ['coupon_type' => 'discount_on_purchase'],
                deliverymanOfSeller: 31,
            ),
            $this->aTransaction(
                transaction: ['seller_is' => 'admin', 'order_amount' => 900, 'admin_commission' => 0, 'tax' => 45, 'delivery_charge' => 11],
                order: [
                    'seller_is' => 'admin',
                    'order_amount' => 900,
                    'shipping_cost' => 20,
                    'is_shipping_free' => 1,
                    'free_delivery_bearer' => 'admin',
                    'extra_discount' => 20,
                    'shipping_responsibility' => 'inhouse_shipping',
                ],
                line: ['order_details_sum_price' => 1200, 'order_details_sum_discount' => 0],
            ),
            $this->aTransaction(
                transaction: ['seller_is' => 'seller', 'order_amount' => 150, 'admin_commission' => 15, 'tax' => 5],
                order: [
                    'seller_is' => 'seller',
                    'order_amount' => 150,
                    'shipping_cost' => 10,
                    'is_shipping_free' => 1,
                    'free_delivery_bearer' => 'seller',
                    'extra_discount' => 10,
                    'discount_amount' => 10,
                    'shipping_responsibility' => 'inhouse_shipping',
                ],
                line: ['order_details_sum_price' => 300, 'order_details_sum_discount' => 30],
                coupon: ['coupon_type' => 'free_delivery'],
            ),
        ]);

        $totals = $this->totalsOfTheDocument($transactions);
        $rows = $this->rowsOfTheScreen($transactions);

        foreach (self::ROW_OF_THE_DOCUMENT_TO_COLUMN_OF_THE_SCREEN as $row => $column) {
            $this->assertSame(
                round(array_sum(array_column($rows, $column)), 10),
                round((float) $totals[$row], 10),
                "the document's {$row} is not the total of the screen's {$column} column",
            );
        }
    }

    /**
     * The one row that is NOT a plain column total, and is right not to be: the screen shows the order's money and its two
     * edit columns side by side, and the document has one row for the three.
     */
    public function test_the_document_nets_the_two_order_edit_columns_the_screen_shows_beside_the_order_amount(): void
    {
        $transactions = $this->transactions([
            $this->aTransaction(
                transaction: ['order_amount' => 500],
                order: ['order_amount' => 500, 'edit_due_amount' => 70, 'edit_return_amount' => 20],
            ),
        ]);

        $rows = $this->rowsOfTheScreen($transactions);
        $this->assertSame(500.0, (float) $rows[1]['order_amount']);
        $this->assertSame(70.0, (float) $rows[1]['edit_due_amount']);
        $this->assertSame(20.0, (float) $rows[1]['edit_return_amount']);

        $this->assertSame(
            550.0,
            $this->rowOfTheDocument('total_order_amount', $transactions),
            'the document stopped netting the two edit columns into the order amount, which is the one row that is not a plain total',
        );
    }

    /**
     * Neither panel's controller works one of THIS document's totals out for itself: its figures have one owner.
     *
     * Named row by row rather than by the shape `$total_... +=`, because the EXPENSE report of both panels still accumulates
     * `$total_expense` in the controller and in its own document -- the same family, one report further on, and a task of its
     * own rather than something to collapse under cover of this one.
     */
    public function test_neither_transaction_report_controller_totals_this_documents_money_for_itself(): void
    {
        $theDocumentsOwn = '(' . implode('|', array_keys(self::ROW_OF_THE_DOCUMENT_TO_COLUMN_OF_THE_SCREEN)) . '|total_order_amount)';

        foreach (['Admin', 'Vendor'] as $panel) {
            $source = (string) file_get_contents(base_path("app/Http/Controllers/{$panel}/TransactionReportController.php"));

            $this->assertSame(
                0,
                preg_match_all('/\$' . $theDocumentsOwn . '\s*[-+]?=/', $source),
                "{$panel}/TransactionReportController works one of the document's own totals out for itself, which is how the"
                . ' document and the screen came to print different figures. Total the rows the report service builds instead.',
            );
        }
    }

    /**
     * And the rows themselves are built in one place, so there is no second copy to drift from.
     *
     * The reading asks for the row's own field BY ANY MEANS OF WRITING IT, because asking only for the array literal is how a fourth
     * copy survived this guard for a round: `Vendor/TransactionReportController::orderTransactionExportExcel` recomputed the whole row
     * for the seller's spreadsheet and set each field by subscript -- `$transaction['vendor_net_income'] = ...` -- which no reading of
     * `'vendor_net_income' =>` can see. What that copy cost the seller is
     * {@see TheVendorsSheetOfThisReportPrintsWhatItsScreenPrintsTest}: ten money columns printed as zero, and the tax credited to them.
     */
    public function test_the_rows_of_the_transaction_report_are_built_in_one_place(): void
    {
        $builders = [];
        foreach (
            [
                'app/Services/Admin/Reports/TransactionReportService.php',
                'app/Services/Admin/Reports/TransectionReportPdfService.php',
                'app/Http/Controllers/Admin/TransactionReportController.php',
                'app/Http/Controllers/Vendor/TransactionReportController.php',
            ] as $path
        ) {
            $source = (string) file_get_contents(base_path($path));

            if (preg_match('/(?:\[\s*)?\x27vendor_net_income\x27(?:\s*\])?\s*(?:=>|=)/', $source) === 1) {
                $builders[] = $path;
            }
        }

        $this->assertSame(
            ['app/Services/Admin/Reports/TransactionReportService.php'],
            $builders,
            'the transaction report\'s row is built in more than one place, and the copies are free to disagree again',
        );
    }

    /**
     * Every figure each document's VIEW reads is one its own controller hands it.
     *
     * The totals this change deleted were dead -- `total_admin_shipping_discount` and `total_seller_shipping_discount`, which the
     * admin service wrote and neither view printed, and the vendor's `in_house_orders`, `seller_orders` and `total_order`. A key
     * a view reads and nobody produces is not an error a money document shows: the row simply prints an empty amount.
     */
    public function test_both_documents_are_handed_every_figure_their_view_reads(): void
    {
        $documents = [
            'admin-views' => ['app/Http/Controllers/Admin/TransactionReportController.php'],
            'vendor-views' => ['app/Http/Controllers/Vendor/TransactionReportController.php'],
        ];

        foreach ($documents as $panel => $sources) {
            $view = (string) file_get_contents(
                base_path("resources/views/{$panel}/transaction/order_transaction_summary_report_pdf.blade.php"),
            );
            $built = implode("\n", array_map(
                static fn (string $path): string => (string) file_get_contents(base_path($path)),
                [...$sources, 'app/Services/Admin/Reports/TransectionReportPdfService.php'],
            ));

            // BOTH ways a figure reaches these views, because the money moved and this guard had to follow it: `$data[...]` is the order
            // COUNTS, and `$block['totals'][...]` is every money row, one block per currency -- the decision recorded at
            // App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted. Reading only the first would leave all 27 money cells
            // of the two documents guarded by nothing.
            preg_match_all("/\\\$data\['([a-z_]+)'\]/", $view, $read);
            preg_match_all("/\\\$block\['totals'\]\['([a-z_]+)'\]/", $view, $readFromBlock);
            $read[1] = [...$read[1], ...$readFromBlock[1]];

            $this->assertNotEmpty($read[1], "no figure was read out of the {$panel} document, so this guard measures nothing");
            $this->assertNotEmpty($readFromBlock[1], "no money was read out of the {$panel} document, so this guard measures nothing");

            foreach (array_unique($read[1]) as $figure) {
                $this->assertStringContainsString(
                    "'{$figure}'",
                    $built,
                    "the {$panel} document prints {$figure} and nothing that builds its data names that key",
                );
            }
        }
    }

    /** One line of 1000 with 100 off it, a coupon of 50 that whoever sold bears, and what the cashier typed. */
    private function aCounterSale(string $soldBy, float $typed, string $kind): OrderTransaction
    {
        return $this->aTransaction(
            transaction: ['seller_is' => $soldBy, 'order_details_sum_price' => 1000, 'order_details_sum_qty' => 1, 'order_details_sum_discount' => 100],
            order: [
                'seller_is' => $soldBy, 'order_type' => 'POS', 'extra_discount' => $typed, 'extra_discount_type' => $kind,
                'discount_amount' => 50, 'discount_type' => 'coupon_discount', 'coupon_discount_bearer' => $soldBy === 'seller' ? 'seller' : 'inhouse',
            ],
            line: ['price' => 1000, 'qty' => 1, 'discount' => 100, 'order_details_sum_price' => 1000, 'order_details_sum_discount' => 100],
            coupon: ['coupon_type' => 'discount_on_purchase'],
        );
    }

    /** The paper asks for the platform's decimals and currency as well, so those are seeded the way the in-house shop is: without a table. */
    private function thePaperOf(OrderTransaction $sale, string $paper): string
    {
        $riyal = (new Currency())->forceFill(['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR']);
        $settings = collect(['decimal_point_settings' => 2, 'system_default_currency' => $riyal->id])
            ->map(fn (int $value, string $type): BusinessSetting => (new BusinessSetting())->forceFill(['type' => $type, 'value' => $value]));
        Cache::put(CACHE_BUSINESS_SETTINGS_TABLE, $settings, CACHE_FOR_3_HOURS);
        session(['system_default_currency_info' => $riyal]);

        return view($paper, ['transaction' => $sale, 'company_phone' => '', 'company_email' => '', 'company_name' => ''])->render();
    }

    /** The figure in the cell after the one that holds this label. */
    private function figureBeside(string $printedLabel, string $printed): float
    {
        $theCellAfterIt = '/>\s*' . preg_quote($printedLabel, '/') . '\s*<\/td>\s*(?:<td[^>]*>\s*<svg.*?<\/svg>\s*<\/td>\s*)?<td[^>]*>\s*(?:<span dir="ltr">)?([\d,.]+)SAR/us';
        $this->assertSame(1, preg_match($theCellAfterIt, $printed, $found), "nothing is printed beside {$printedLabel}");

        return (float) str_replace(',', '', $found[1]);
    }

    /** @param array<int, OrderTransaction> $transactions */
    private function transactions(array $transactions): Collection
    {
        return collect($transactions);
    }

    /** @return array<int, float> */
    private function columnOfTheScreen(string $column, Collection $transactions): array
    {
        return array_map(
            static fn ($value): float => (float) $value,
            array_values(array_column($this->rowsOfTheScreen($transactions), $column)),
        );
    }

    private function rowOfTheDocument(string $row, Collection $transactions): float
    {
        return (float) $this->totalsOfTheDocument($transactions)[$row];
    }

    /** @return array<int, array<string, mixed>> */
    private function rowsOfTheScreen(Collection $transactions): array
    {
        return app(TransactionReportService::class)->getOrderTransactionListFormatedData($transactions);
    }

    /** @return array<string, float|int> */
    private function totalsOfTheDocument(Collection $transactions): array
    {
        return (new TransectionReportPdfService($transactions))->calculateTotals();
    }
}
