<?php

namespace Tests\Feature\Reports;

use App\Models\OrderTransaction;
use App\Models\Shop;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Admin\Reports\TransectionReportPdfService;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsATransactionReportRow;
use Tests\TestCase;

/**
 * A summary document's labelled total is the total of ONE currency, not of all of them added together.
 *
 * {@see ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest} settled WHICH figure each row of these two documents prints. This
 * settles the other half of the same sentence: **in what money**. The screen of this report prints every row in the currency its own
 * order was sold in -- `orderMoney(order: $transaction, ...)` at each of its money cells (D1-06) -- and the two documents added every
 * row into one scalar per column, which the view then printed in the panel's own currency. On a six-market platform that figure is
 * riyals plus dinars plus dirhams, multiplied by one further rate: a number in no currency at all, under a symbol that says otherwise.
 *
 * The decision and its reversal are {@see HowATotalOverManyCurrenciesIsPrinted}. What is pinned here:
 *
 *   1. **The default does not move.** On `as_today` there is exactly ONE block whose currency is null, holding byte for byte the
 *      figures `calculateTotals()` has always returned -- and a null currency makes `orderMoney()` fall through to
 *      `setCurrencySymbol(amount: usdToDefaultCurrency(...), currencyCode: getCurrencyCode())`, the expression both views used before.
 *      That is the whole of the owner's "shipped off, Saudi unchanged" rule, measured rather than asserted in prose.
 *   2. **On the decision, each block totals its own currency and nothing else.**
 *   3. **The order of the blocks is the reader's**, not the database's: recorded currencies first in code order, the orders that
 *      record none last.
 *   4. **One currency is one block.** The key is upper-cased and trimmed because the renderer upper-cases and trims, so 'sar',
 *      ' SAR ' and 'SAR' cannot print as three identical blocks.
 *   5. **A rate the platform will not honour is a different state and a different block.** `StorefrontCurrency` honours a recorded
 *      currency only at rate 1, so the same code at another rate prints in the panel's own money -- merging the two would put figures
 *      printed in two currencies under one caption.
 *   6. **A block's caption and its figures are read through one call path**, so they can never name different money.
 *
 * Built in memory with every relation the row builder reads already set, like its sibling: what is under test is which rows are added
 * to which total, and a schema would only add a way for the measurement to be wrong.
 */
class ASummaryDocumentTotalsEachCurrencyOnItsOwnTest extends TestCase
{
    use BuildsATransactionReportRow;

    private const SAUDI = 'SAR';

    private const KUWAIT = 'KWD';

    private const EMIRATES = 'AED';

    protected function setUp(): void
    {
        parent::setUp();

        // As the sibling does: the row builder asks `getInHouseShopConfig()` for a name, which reads `shops` through the cache and
        // CREATES a default shop when it finds none. The name is never asserted here, only the money beside it.
        Cache::put(CACHE_IN_HOUSE_SHOP_TABLE, (new Shop())->forceFill(['name' => 'The in-house shop']), CACHE_FOR_3_HOURS);
    }

    /** The default reading: one block, no currency, and the figures the document has always printed. */
    public function test_one_block_in_no_particular_currency_is_still_there_for_whoever_chooses_it(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);

        $transactions = $this->transactions([
            $this->anOrderSoldIn(self::SAUDI, lineTotal: 1000),
            $this->anOrderSoldIn(self::KUWAIT, lineTotal: 300),
        ]);

        $blocks = $this->blocksOf($transactions);

        $this->assertCount(1, $blocks, 'the default reading split a money document into blocks, which is a change to a Saudi document');
        $this->assertNull($blocks[0]['currency_code'], 'the one block of the default reading names a currency, so the view would print it');
        $this->assertNull($blocks[0]['currency_rate']);
        $this->assertSame(
            (new TransectionReportPdfService($transactions))->calculateTotals(),
            $blocks[0]['totals'],
            'the default reading no longer prints the figures the document has always printed',
        );
        $this->assertSame(1300.0, (float) $blocks[0]['totals']['total_ordered_product_price']);
    }

    /** And on the decision, each currency is totalled alone. */
    public function test_each_currency_is_totalled_on_its_own(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf($this->transactions([
            $this->anOrderSoldIn(self::SAUDI, lineTotal: 1000),
            $this->anOrderSoldIn(self::SAUDI, lineTotal: 500),
            $this->anOrderSoldIn(self::KUWAIT, lineTotal: 300),
        ]));

        $this->assertSame(
            [self::KUWAIT => 300.0, self::SAUDI => 1500.0],
            $this->productPriceByCurrency($blocks),
            'a block carries money that was not sold in its own currency',
        );
    }

    /** No currency is added into another, whichever column is read: every one of the fourteen rows is grouped the same way. */
    public function test_no_column_of_one_currency_leaks_into_another(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf($this->transactions([
            $this->anOrderSoldIn(self::SAUDI, lineTotal: 1000, tax: 150, commission: 90),
            $this->anOrderSoldIn(self::KUWAIT, lineTotal: 300, tax: 0, commission: 12),
        ]));

        $byCode = $this->blocksByCode($blocks);

        $this->assertSame(150.0, (float) $byCode[self::SAUDI]['totals']['total_tax']);
        $this->assertSame(0.0, (float) $byCode[self::KUWAIT]['totals']['total_tax']);
        $this->assertSame(90.0, (float) $byCode[self::SAUDI]['totals']['total_admin_commission']);
        $this->assertSame(12.0, (float) $byCode[self::KUWAIT]['totals']['total_admin_commission']);
    }

    /** Every block carries every row of the document, so no currency prints a document with a figure missing. */
    public function test_every_block_carries_every_row_the_document_prints(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf($this->transactions([
            $this->anOrderSoldIn(self::SAUDI, lineTotal: 1000),
            $this->anOrderSoldIn(self::KUWAIT, lineTotal: 300),
        ]));

        $everyRow = array_keys((new TransectionReportPdfService($this->transactions([])))->calculateTotals());
        $this->assertNotEmpty($everyRow, 'the document prints no money rows, so this guard measures nothing');

        foreach ($blocks as $block) {
            $this->assertSame(
                $everyRow,
                array_keys($block['totals']),
                'a per-currency block does not carry the same money rows as the document, so one block would print a blank amount',
            );
        }
    }

    /** The reader meets the money the platform could name first, in code order, and the money it could not name last. */
    public function test_the_blocks_are_ordered_for_a_reader_and_not_by_the_database(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf($this->transactions([
            $this->anOrderSoldIn(self::KUWAIT, lineTotal: 300),
            $this->anOrderSoldIn(null, lineTotal: 70),
            $this->anOrderSoldIn(self::SAUDI, lineTotal: 1000),
            $this->anOrderSoldIn(self::EMIRATES, lineTotal: 20),
        ]));

        $this->assertSame(
            [self::EMIRATES, self::KUWAIT, self::SAUDI, null],
            array_column($blocks, 'currency_code'),
            'the blocks are not in an order a reader can rely on, or the orders that record no currency are not last',
        );
    }

    /** Orders that record no currency are one group, not one block each. */
    public function test_the_orders_recording_no_currency_are_one_block(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf($this->transactions([
            $this->anOrderSoldIn(null, lineTotal: 70),
            $this->anOrderSoldIn('', lineTotal: 30),
            $this->anOrderSoldIn('   ', lineTotal: 5),
        ]));

        $this->assertCount(1, $blocks, 'an order recording no currency started a block of its own, so the document repeats itself');
        $this->assertNull($blocks[0]['currency_code']);
        $this->assertSame(105.0, (float) $blocks[0]['totals']['total_ordered_product_price']);
    }

    /**
     * One currency is one block, whatever case or padding the row recorded.
     *
     * The renderer upper-cases and trims the code before it looks a currency up, so three spellings of one currency would otherwise
     * print as three blocks with the same caption and the same symbol -- the figures split for no reason a reader could see.
     */
    public function test_one_currency_is_one_block_whatever_case_it_was_recorded_in(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf($this->transactions([
            $this->anOrderSoldIn('sar', lineTotal: 1000),
            $this->anOrderSoldIn(' SAR ', lineTotal: 500),
            $this->anOrderSoldIn('Sar', lineTotal: 250),
        ]));

        $this->assertCount(1, $blocks, 'one currency recorded in three spellings printed as more than one block');
        $this->assertSame(self::SAUDI, $blocks[0]['currency_code'], 'the block carries the code in a spelling the renderer does not read');
        $this->assertSame(1750.0, (float) $blocks[0]['totals']['total_ordered_product_price']);
    }

    /**
     * A currency recorded at a rate the platform will not honour is its own block.
     *
     * `StorefrontCurrency::currencyRecordedOn()` honours a recorded currency ONLY at rate 1 -- what any other rate means for a stored
     * amount is an open decision and an order is not re-scaled by a guess -- so such a row prints in the panel's own money. Merging it
     * with the rate-1 rows of the same code would put two currencies' figures under one caption, which is the defect this decision
     * exists to end.
     */
    public function test_a_rate_the_platform_will_not_honour_is_a_block_of_its_own(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf($this->transactions([
            $this->anOrderSoldIn(self::KUWAIT, lineTotal: 300),
            $this->anOrderSoldIn(self::KUWAIT, lineTotal: 90, rate: 3.26),
        ]));

        $this->assertCount(2, $blocks, 'two different recorded states of one currency were added together');
        $this->assertSame([self::KUWAIT, self::KUWAIT], array_column($blocks, 'currency_code'));
        $this->assertSame(
            [1, 3.26],
            array_column($blocks, 'currency_rate'),
            'a block does not carry the rate it was grouped by, so the view cannot print it in the money it was grouped as',
        );
    }

    /** A period with no settlements still prints a document: one block of zeroes, not an empty page. */
    public function test_a_period_with_no_settlements_still_prints_one_block(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf($this->transactions([]));

        $this->assertCount(1, $blocks, 'a report over a period with no settlements prints no block at all, so its view would crash');
        $this->assertNull($blocks[0]['currency_code']);
        $this->assertSame(0.0, (float) $blocks[0]['totals']['total_order_amount']);
    }

    /**
     * A deployment that sets NOTHING prints as it always has.
     *
     * The owner's rule is that new behaviour "ships off", and what ships is a tree with no such variable in its environment at all --
     * not a tree whose variable happens to say `as_today`. So the absent value is measured, and separately from the default string.
     */
    public function test_a_deployment_that_sets_nothing_prints_as_it_always_has(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => null]);

        $this->assertSame(HowATotalOverManyCurrenciesIsPrinted::AS_TODAY, app(HowATotalOverManyCurrenciesIsPrinted::class)->reading());
        $this->assertFalse(app(HowATotalOverManyCurrenciesIsPrinted::class)->aBlockPerCurrency());
        $this->assertCount(1, $this->blocksOf($this->transactions([$this->anOrderSoldIn(self::KUWAIT, lineTotal: 300)])));
    }

    /**
     * A block with no currency puts NOTHING in force, so its money cell is the expression the document used before this decision.
     *
     * This is the mechanism the "Saudi document is unchanged" claim rests on, and it is measured rather than asserted.
     * `orderMoney()` is `withinOrderCurrency(order: $order, callback: fn () => setCurrencySymbol(amount: usdToDefaultCurrency(...),
     * currencyCode: getCurrencyCode()))` -- the exact expression both blades held before -- and this shows that a null-currency order
     * runs that callback ONCE with no currency in force, under whatever money the request already had. So the default reading's one
     * block renders byte for byte as the old document did, with no settings table and no rate consulted here to prove it.
     */
    public function test_a_block_with_no_currency_puts_nothing_in_force(): void
    {
        $currency = app(StorefrontCurrency::class);
        $ran = 0;

        $answer = $currency->withinOrderCurrency(
            order: $this->blocksOf($this->transactions([$this->anOrderSoldIn(self::KUWAIT, lineTotal: 300)]))[0],
            callback: function () use (&$ran, $currency): string {
                $ran++;
                $this->assertNull(
                    $currency->currencyCodeInForce(),
                    'the one block of the default reading puts a currency in force, so a Saudi document would print a different symbol',
                );

                return 'the expression both blades held before';
            },
        );

        $this->assertSame(1, $ran, 'a money cell of the default reading runs its own expression other than exactly once');
        $this->assertSame('the expression both blades held before', $answer);
    }

    /** A value nobody recognises is the default, so a typo in the setting never reshapes a money document. */
    public function test_an_unrecognised_setting_reads_as_the_default(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'per-currency']);

        $this->assertSame(HowATotalOverManyCurrenciesIsPrinted::AS_TODAY, app(HowATotalOverManyCurrenciesIsPrinted::class)->reading());
        $this->assertFalse(app(HowATotalOverManyCurrenciesIsPrinted::class)->aBlockPerCurrency());
        $this->assertCount(1, $this->blocksOf($this->transactions([$this->anOrderSoldIn(self::KUWAIT, lineTotal: 300)])));
    }

    /**
     * A block's caption and its figures are read through ONE call path, so they cannot name different money.
     *
     * This is the invariant the whole decision rests on, and it is structural rather than arithmetic: both views hand the SAME
     * `$block` to `orderMoney()` and to `orderCurrencyCode()`, and both of those put the block's currency in force through
     * `StorefrontCurrency::withinOrderCurrency()`. A view that captioned a block from one source and printed it from another would be
     * the old defect wearing a per-currency heading, and no arithmetic test would catch it.
     */
    public function test_both_documents_caption_a_block_from_the_same_place_they_print_it(): void
    {
        foreach (['admin-views', 'vendor-views'] as $panel) {
            $view = (string) file_get_contents(
                base_path("resources/views/{$panel}/transaction/order_transaction_summary_report_pdf.blade.php"),
            );

            $money = preg_match_all('/orderMoney\(order: \$block, amount: \$block\[\x27totals\x27\]\[\x27[a-z_]+\x27\]\)/', $view);
            $this->assertGreaterThan(
                0,
                $money,
                "the {$panel} document prints no money through its own block, so its figures are not in the block's currency",
            );

            $this->assertSame(
                0,
                preg_match_all('/setCurrencySymbol\(amount: usdToDefaultCurrency\(amount: \$data\[/', $view),
                "the {$panel} document still prints money from \$data, which is the mixed total this decision replaced",
            );

            $this->assertGreaterThan(
                0,
                preg_match_all('/orderCurrencyCode\(order: \$block\)/', $view),
                "the {$panel} document captions a block from something other than the block, so the caption and the figures can disagree",
            );
        }
    }

    private function printABlockPerCurrency(): void
    {
        config([
            'gcc.reports.how_a_total_over_many_currencies_is_printed' => HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY,
        ]);
    }

    private function anOrderSoldIn(
        ?string $currencyCode,
        float|int $lineTotal = 0,
        float|int $tax = 0,
        float|int $commission = 0,
        float|int $rate = 1,
    ): OrderTransaction {
        return $this->aTransaction(
            transaction: ['tax' => $tax, 'admin_commission' => $commission],
            order: ['currency_code' => $currencyCode, 'currency_rate' => $rate],
            line: ['order_details_sum_price' => $lineTotal],
        );
    }

    /** @param array<int, OrderTransaction> $transactions */
    private function transactions(array $transactions): Collection
    {
        return collect($transactions);
    }

    /** @return array<int, array<string, mixed>> */
    private function blocksOf(Collection $transactions): array
    {
        return (new TransectionReportPdfService($transactions))->totalsInBlocks();
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @return array<string, array<string, mixed>>
     */
    private function blocksByCode(array $blocks): array
    {
        return array_column($blocks, null, 'currency_code');
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @return array<string, float>
     */
    private function productPriceByCurrency(array $blocks): array
    {
        $byCurrency = [];

        foreach ($blocks as $block) {
            $byCurrency[(string) $block['currency_code']] = (float) $block['totals']['total_ordered_product_price'];
        }

        return $byCurrency;
    }
}
