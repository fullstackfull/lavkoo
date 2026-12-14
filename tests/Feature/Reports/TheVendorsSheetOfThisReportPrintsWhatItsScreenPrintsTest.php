<?php

namespace Tests\Feature\Reports;

use App\Models\Shop;
use App\Services\Admin\Reports\TransactionReportService;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsATransactionReportRow;
use Tests\TestCase;

/**
 * The seller's own spreadsheet of the order-transaction report prints the figures the seller's own SCREEN prints.
 *
 * Card #237 collapsed three owners of this report's totals onto one builder and left a guard saying the ROW is built in one place. A
 * fourth owner survived it: `Vendor/TransactionReportController::orderTransactionExportExcel` recomputed the row inline, in about forty
 * lines, and the guard missed it because that copy assigned by subscript -- `$transaction['vendor_net_income'] = ...` -- where the guard
 * looked for an array literal, `'vendor_net_income' =>`. The guard is widened in
 * {@see ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest::test_the_rows_of_the_transaction_report_are_built_in_one_place()}.
 *
 * TWO THINGS WERE WRONG WITH THE SURVIVING COPY, and a seller reading the sheet had no way to see either.
 *
 * 1. TEN MONEY COLUMNS PRINTED ZERO. `resources/views/file-exports/order-transaction-report-export.blade.php` is shared by the admin's
 *    sheet and the seller's, and it reads the SERVICE's field names. The inline copy set none of `product_discount`, `coupon_discount`,
 *    `referral_discount`, `discounted_amount`, `shipping_charge`, `edit_due_amount`, `edit_return_amount`, `deliveryman_incentive`,
 *    `admin_discount` or `vendor_discount`. Each read fell through to the `OrderTransaction` MODEL, whose table carries none of those ten
 *    (its columns: order_amount, seller_amount, admin_commission, admin_expense, received_by, status, delivery_charge, tax, customer_id,
 *    seller_is, delivered_by, payment_method, transaction_id), and `orderMoney(object|array|null $order, string|int|float|null $amount = 0)`
 *    at `app/Utils/currency.php:375` tolerates a null amount and prints the symbol with a zero. Not a 500 a seller would report: a sheet
 *    of zeros they have no reason to disbelieve.
 *
 * 2. THE ONE FIGURE BOTH COPIES COMPUTED DISAGREED, BY THE TAX. The inline copy's seller net income was
 *    `order_amount + tax - admin_commission`. The tax is the tax authority's money and the service does not credit it to anyone. The same
 *    copy also caught only `delivery_type == 'self_delivery'` where the service catches an order whose `delivery_type` is empty as well,
 *    and never touched `shipping_cost` under in-house shipping, where the service takes it off the seller.
 *
 * The fix is a swap, not new arithmetic: the export now asks the one builder, as the admin's sheet at
 * `Admin/TransactionReportController::orderTransactionExportExcel` already did. `data-from` stays `vendor`, so the document still hides
 * the shop, customer-id and admin-income cells. Whether the service's own rule for seller net income is RIGHT is a separate question --
 * two of its terms are commented out, which card #237 recorded as the owner's call -- and this test does not open it. What it holds is
 * that the seller's two surfaces answer it the same way.
 *
 * Built in memory, with every relation the builder reads already set, for the reason the summary test gives: what is under test is field
 * names and arithmetic over rows that are already loaded, and a schema would only add a way for the measurement to be wrong.
 */
class TheVendorsSheetOfThisReportPrintsWhatItsScreenPrintsTest extends TestCase
{
    use BuildsATransactionReportRow;

    /** The ten the inline copy never set, so the document read them off a model whose table has no such column. */
    private const THE_TEN_THE_SHEET_LEFT_EMPTY = [
        'product_discount',
        'coupon_discount',
        'referral_discount',
        'discounted_amount',
        'shipping_charge',
        'edit_due_amount',
        'edit_return_amount',
        'deliveryman_incentive',
        'admin_discount',
        'vendor_discount',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // The row builder asks `getInHouseShopConfig()` for the in-house shop's name, which reads the `shops` table through the cache and
        // CREATES a default shop when it finds none. Seeding the cache is how a row is read here without a schema.
        Cache::put(CACHE_IN_HOUSE_SHOP_TABLE, (new Shop())->forceFill(['name' => 'The in-house shop']), CACHE_FOR_3_HOURS);
    }

    /**
     * The guard that was missing: every figure the shared document reads is a field of the row it is handed.
     *
     * This is the check that makes the defect impossible to reintroduce by any route -- a new column in the document, a field renamed in
     * the service, or a fifth copy of the row. It reads the template rather than a list written out here, so adding a column to the
     * document without adding it to the builder fails here and not in a seller's spreadsheet.
     */
    public function test_every_figure_the_shared_document_reads_is_a_field_of_the_row_it_is_handed(): void
    {
        $document = (string) file_get_contents(
            base_path('resources/views/file-exports/order-transaction-report-export.blade.php'),
        );

        preg_match_all("/\\\$transaction\['([a-z_]+)'\]/", $document, $read);
        $this->assertNotEmpty($read[1], 'no figure was read out of the document, so this guard measures nothing');

        $row = $this->theRowBothSurfacesAreHanded();

        foreach (array_unique($read[1]) as $figure) {
            $this->assertArrayHasKey(
                $figure,
                $row,
                "the order-transaction document prints {$figure} and the row it is handed has no such field, so the cell falls through to"
                . ' the transaction model and prints whatever that is -- a zero, for any of the ten this card named',
            );
        }
    }

    /** And the ten that used to fall through carry the figures the screen shows, not the zeros the sheet printed. */
    public function test_the_ten_columns_the_sheets_own_row_left_empty_carry_the_screens_own_figures(): void
    {
        $row = $this->theRowBothSurfacesAreHanded();

        $this->assertSame(
            [
                'product_discount' => 11.0,
                'coupon_discount' => 22.0,
                'referral_discount' => 33.0,
                // 900 - 11 - 22 - 33: the price, less the line discount, the coupon and the referral.
                'discounted_amount' => 834.0,
                'shipping_charge' => 55.0,
                'edit_due_amount' => 66.0,
                'edit_return_amount' => 77.0,
                // `self_delivery` with a deliveryman, which is the pair the screen's column counts.
                'deliveryman_incentive' => 88.0,
                // The in-house coupon bearer's 22, the admin's free-delivery discount of 121, and the referral's 33.
                'admin_discount' => 176.0,
                'vendor_discount' => 0.0,
            ],
            array_map(
                static fn (string $figure): float => (float) $row[$figure],
                array_combine(self::THE_TEN_THE_SHEET_LEFT_EMPTY, self::THE_TEN_THE_SHEET_LEFT_EMPTY),
            ),
            'the ten columns the seller\'s sheet printed as zero no longer carry the screen\'s figures',
        );
    }

    /** A seller-borne coupon and a seller-borne free delivery are the seller\'s own discount, which is the tenth column. */
    public function test_a_sellers_own_discounts_are_the_column_the_document_calls_the_vendor_discount(): void
    {
        $row = $this->aRow(
            order: [
                'discount_amount' => 23,
                'discount_type' => 'coupon_discount',
                'coupon_discount_bearer' => 'seller',
                'is_shipping_free' => 1,
                'free_delivery_bearer' => 'seller',
                'extra_discount' => 131,
            ],
            coupon: ['coupon_type' => 'discount_on_purchase'],
        );

        $this->assertSame(154.0, (float) $row['vendor_discount'], 'the seller\'s own coupon and free delivery are not their discount');
        $this->assertSame(0.0, (float) $row['admin_discount'], 'a seller-borne discount was filed as the platform\'s');
    }

    /**
     * The tax is nobody's income. The inline copy added it to the seller's.
     *
     * An order of 1,000 with 44 of tax and 99 of commission: the seller's net income is 901, which is the order less the commission. The
     * copy this change deleted answered 945.
     */
    public function test_the_tax_is_not_credited_to_the_seller(): void
    {
        $row = $this->aRow(
            transaction: ['order_amount' => 1000, 'tax' => 44, 'admin_commission' => 99],
            order: ['order_amount' => 1000, 'shipping_responsibility' => 'sellerwise_shipping'],
        );

        $this->assertSame(
            901.0,
            (float) $row['vendor_net_income'],
            'the seller is credited a figure that is not the order less the commission -- adding the tax back gives 945',
        );
        $this->assertSame(44.0, (float) $row['tax'], 'the tax is still printed as its own column, which is where a reader reads it');
    }

    /**
     * An order whose `delivery_type` was never written is a self-delivery as far as this report is concerned.
     *
     * The service asks `empty($delivery_type) || $delivery_type == 'self_delivery'`; the deleted copy asked only the second, so an order
     * with no delivery type was credited the courier's fee the seller in fact pays.
     */
    public function test_an_order_that_names_no_delivery_type_is_charged_the_couriers_fee_as_the_screen_charges_it(): void
    {
        $withNoDeliveryType = $this->aRow(
            transaction: ['order_amount' => 500, 'admin_commission' => 0],
            order: ['order_amount' => 500, 'delivery_type' => null, 'deliveryman_charge' => 40, 'shipping_responsibility' => 'sellerwise_shipping'],
        );

        $namedSelfDelivery = $this->aRow(
            transaction: ['order_amount' => 500, 'admin_commission' => 0],
            order: ['order_amount' => 500, 'delivery_type' => 'self_delivery', 'deliveryman_charge' => 40, 'shipping_responsibility' => 'sellerwise_shipping'],
        );

        $this->assertSame(
            (float) $namedSelfDelivery['vendor_net_income'],
            (float) $withNoDeliveryType['vendor_net_income'],
            'an order with no delivery type is credited the courier\'s fee that an order calling itself a self-delivery is charged',
        );
        $this->assertSame(460.0, (float) $withNoDeliveryType['vendor_net_income'], 'the courier\'s fee is not taken off the seller at all');
    }

    /**
     * Under in-house shipping the platform carries the parcel, so the shipping it charged is not the seller's to keep.
     *
     * The deleted copy never touched `shipping_cost` on this branch at all, so a seller whose parcels the platform carries was credited
     * the delivery the customer paid the platform.
     */
    public function test_in_house_shipping_takes_the_delivery_off_the_seller_as_the_screen_takes_it(): void
    {
        $row = $this->aRow(
            transaction: ['order_amount' => 700, 'admin_commission' => 70],
            order: ['order_amount' => 700, 'shipping_cost' => 50, 'shipping_responsibility' => 'inhouse_shipping'],
        );

        $this->assertSame(
            580.0,
            (float) $row['vendor_net_income'],
            'the delivery the platform carried is credited to the seller: 700 - 70 - 50 is the figure the screen shows',
        );
    }

    /** Both of the seller's surfaces ask the one builder, so neither can drift from the other again. */
    public function test_both_of_the_sellers_surfaces_ask_the_one_builder(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/Vendor/TransactionReportController.php'));

        $this->assertSame(
            2,
            substr_count($source, 'getOrderTransactionListFormatedData'),
            'the seller\'s screen and the seller\'s spreadsheet do not both ask the report service for the row',
        );

        // Keyed on `$transaction[...]`, which is how the deleted copy wrote every field of the row, and not on the bare name: the
        // EXPENSE report in the same class reads a `coupon_discount` of its own off `$expense[...]`, and that is a different report with
        // a row of its own (card #238).
        foreach ([...self::THE_TEN_THE_SHEET_LEFT_EMPTY, 'vendor_net_income'] as $figure) {
            $this->assertStringNotContainsString(
                "\$transaction['{$figure}']",
                $source,
                "the seller's controller works {$figure} out for itself again, which is the copy this change deleted",
            );
        }
    }

    /** @return array<string, mixed> the row the service hands both surfaces, for the order every figure of the document is set on */
    private function theRowBothSurfacesAreHanded(): array
    {
        return $this->aRow(
            transaction: ['order_amount' => 1000, 'tax' => 44, 'admin_commission' => 99, 'delivery_charge' => 12],
            order: [
                'order_amount' => 1000,
                'shipping_cost' => 55,
                'edit_due_amount' => 66,
                'edit_return_amount' => 77,
                'deliveryman_charge' => 88,
                'delivery_man_id' => 5,
                'delivery_type' => 'self_delivery',
                'discount_amount' => 22,
                'discount_type' => 'coupon_discount',
                'coupon_discount_bearer' => 'inhouse',
                'is_shipping_free' => 1,
                'free_delivery_bearer' => 'admin',
                'extra_discount' => 121,
                'refer_and_earn_discount' => 33,
                'shipping_responsibility' => 'sellerwise_shipping',
            ],
            line: ['order_details_sum_price' => 900, 'order_details_sum_discount' => 11],
            coupon: ['coupon_type' => 'discount_on_purchase'],
        );
    }

    /** @return array<string, mixed> */
    private function aRow(array $transaction = [], array $order = [], array $line = [], ?array $coupon = null): array
    {
        $rows = (new TransactionReportService())->getOrderTransactionListFormatedData(collect([
            $this->aTransaction(transaction: $transaction, order: $order, line: $line, coupon: $coupon),
        ]));

        return (array) reset($rows);
    }
}
