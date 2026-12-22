<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsTaxReportWorld;
use Tests\TestCase;

/**
 * A word typed into the search box of a tax report narrows the report, and never widens it.
 *
 * The words are looked for in more than one place, and the alternatives stand inside brackets of their own, so the shop, the status and the
 * period of a report go on holding for each of them.
 *
 * Beside the sales of the world the vendor has one whose money is still on hold and one that is two years old. Both were charged both taxes.
 */
class TheSearchOfATaxReportStaysInsideItTest extends TestCase
{
    use BuildsTaxReportWorld;

    private const ON_HOLD = 107;

    private const TWO_YEARS_OLD = 108;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        foreach ([self::ON_HOLD, self::TWO_YEARS_OLD] as $order) {
            $this->sell(order: $order, shop: self::SHOP, money: [10, 1, 1, 2], taxes: ['basic' => [self::VAT => 1.5, self::MUNICIPALITY_FEE => 0.5]]);
        }
        DB::table('order_transactions')->where('order_id', self::ON_HOLD)->update(['status' => 'hold']);
        DB::table('order_transactions')->where('order_id', self::TWO_YEARS_OLD)->update(['updated_at' => now()->subYears(2)]);
    }

    public function test_a_vendor_is_listed_his_own_sales_whatever_he_searches_for(): void
    {
        $this->assertSearches(
            found: ['' => [102, 101], 'VAT' => [102, 101], 'fee' => [101], '10' => [102, 101], '101' => [101], '106' => [], '107' => [], '108' => []],
            search: fn (string $word): TestResponse => $this->asTheVendor('get-vat-report?search=' . $word),
        );

        $this->assertSame(['649.16SR', '86.60SR'], array_slice($this->amountsOn($this->asTheVendor('get-vat-report?search=VAT')), 0, 2),
            'the cards above the list come to what the list holds');
    }

    /** On his panel, on the sheet he takes from it and in his app. */
    public function test_a_vendor_who_has_no_shop_is_shown_no_sale(): void
    {
        DB::table('shops')->where('seller_id', self::VENDOR)->delete();

        $this->assertSearches(found: ['' => [], 'VAT' => []], search: fn (string $word): TestResponse => $this->asTheVendor('get-vat-report?search=' . $word));
        $this->assertSame([], $this->ordersOnTheSheet());
        $this->assertSame(0, $this->asTheVendorsApp()->assertOk()->json('total_orders'));
    }

    /** The sheet of the vendor's own screen, and the one of that vendor's screen in the admin panel. */
    public function test_a_sheet_holds_what_the_screen_it_is_taken_from_lists(): void
    {
        foreach (['' => [101, 102], 'VAT' => [101, 102], 'fee' => [101], '101' => [101], '106' => [], '107' => [], '108' => []] as $word => $orders) {
            $this->assertEqualsCanonicalizing($orders, $this->ordersOnTheSheet(search: (string) $word), 'searching for "' . $word . '"');
            $this->assertEqualsCanonicalizing($orders, $this->ordersOn($this->asTheAdmin('vendor-tax-export?shop_id=7&export_type=excel&search=' . $word)));
        }
    }

    /** @return list<int> */
    private function ordersOnTheSheet(string $search = ''): array
    {
        return $this->ordersOn($this->asTheVendor('get-vat-report-export?export_type=excel&search=' . $search));
    }

    /** @return list<int> */
    private function ordersOn(TestResponse $sheet): array
    {
        return array_values(array_map(static fn (string $cell): int => (int) ltrim($cell, '#'), preg_grep('/^#\d+$/', $this->cellsOf($sheet))));
    }

    public function test_the_screen_of_one_vendor_lists_that_vendor(): void
    {
        $this->assertSearches(
            found: ['' => [106, 105], 'VAT' => [], 'fee' => [106], '10' => [106, 105], '101' => []],
            search: fn (string $word): TestResponse => $this->asTheAdmin('vendor-tax-report?shop_id=8&search=' . $word),
        );
        $this->assertSearches(
            found: ['VAT' => [102, 101], '107' => [], '108' => []],
            search: fn (string $word): TestResponse => $this->asTheAdmin('vendor-tax-report?shop_id=7&search=' . $word),
        );
    }

    /** The list of every vendor prints shops and not orders, so what tells whose sales are in it is what they come to. */
    public function test_the_list_of_every_vendor_keeps_to_the_shop_and_the_period(): void
    {
        $cards = fn (string $query): array => array_slice($this->amountsOn($this->asTheAdmin('vendor-wise-taxes?' . $query)), 0, 2);

        $this->assertSame(['724.58SR', '96.43SR'], $cards('shop_id=7&search=VAT'));
        $this->assertSame(['850.04SR', '112.80SR'], $cards('search=VAT'), 'the shops of every order that was charged VAT, and nothing on hold');
        $this->assertSame(['724.58SR', '96.43SR'], $cards('search=Olaya'));
    }

    /** What the platform is owed tax on is what it was paid itself: the cash of 101 is with the seller, and its commission is not in here. */
    public function test_the_platforms_own_report_keeps_to_what_it_was_paid(): void
    {
        DB::table('order_transactions')->where('order_id', 101)->update(['delivered_by' => 'seller']);

        $this->assertSearches(
            found: ['' => [106, 105, 102], 'VAT' => [102], 'fee' => [106], '9102' => [102], '9101' => [], '101' => [], '107' => [], '108' => []],
            search: fn (string $word): TestResponse => $this->asTheAdmin(
                'get-tax-details?source=admin_commission&' . self::EVERY_SOURCE . '&search=' . $word,
            ),
        );
    }

    /** @param array<string, list<int>> $found word => the orders it lists, the newest first */
    private function assertSearches(array $found, callable $search): void
    {
        foreach ($found as $word => $orders) {
            $listed = html_entity_decode(strip_tags($search((string) $word)->assertOk()->getContent()));
            preg_match_all('~#\s*(\d{3})\b~', $listed, $numbers);

            $this->assertSame($orders, array_map(intval(...), array_values(array_unique($numbers[1]))), 'searching for "' . $word . '"');
        }
    }
}
