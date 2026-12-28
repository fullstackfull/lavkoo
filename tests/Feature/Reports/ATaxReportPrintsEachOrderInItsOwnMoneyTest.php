<?php

namespace Tests\Feature\Reports;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxReportWorld;
use Tests\TestCase;

/**
 * Every tax report prints an order in the money it was sold in (D1-06, `axis-d:145`).
 *
 * A company files these reports with a tax authority, and the row of a Kuwaiti order read 6.17 riyals of tax where 1.646 dinars had been
 * charged: each cell multiplied the stored amount by the rate of the panel's own currency and put that currency's sign after it.
 *
 * No setting decides what a cell of ONE order prints: the lists below are the same on either reading of the one that decides a total over
 * several currencies. What the totals above each table print is the question of {@see ATaxReportTotalsEachCurrencyOnItsOwnTest}, so they are
 * left out here.
 *
 * The riyal orders beside the dinar ones are the Saudi orders of today. They record no currency, and print what they printed.
 */
class ATaxReportPrintsEachOrderInItsOwnMoneyTest extends TestCase
{
    use BuildsTaxReportWorld;

    /** What the platform earned on each order, the tax on it and what each rate came to. The in-house order owes no commission. */
    #[DataProvider('readings')]
    public function test_the_orders_behind_an_income_of_the_platform(string $reading): void
    {
        $this->sellInBothCurrencies();
        $this->printEachTotal($reading);

        $this->assertSame([
            ['9.876KD', '0.555KD', '0.111KD', '0.083KD', '0.028KD'],
            ['30.456KD', '3.045KD', '0.609KD', '0.456KD', '0.153KD'],
            ['12.619KD', '1.064KD', '0.212KD', '0.159KD', '0.053KD'],
            ['46.29SR', '4.62SR', '0.92SR', '0.69SR', '0.23SR'],
            ['291.66SR', '29.16SR', '5.83SR', '4.37SR', '1.45SR'],
            ['216.66SR', '16.66SR', '3.33SR', '2.50SR', '0.83SR'],
            ['432.49SR', '37.54SR', '7.50SR', '5.63SR', '1.87SR'],
        ], $this->rowsUnderThreeTotals('get-tax-details?source=admin_commission&' . self::EVERY_SOURCE, amountsInARow: 5));

        $this->assertSame([
            ['9.876KD', '0.444KD', '0.022KD', '0.022KD'],
            ['30.456KD', '0.750KD', '0.037KD', '0.037KD'],
            ['12.619KD', '1.250KD', '0.062KD', '0.062KD'],
            ['46.29SR', '4.16SR', '0.20SR', '0.20SR'],
            ['291.66SR', '4.16SR', '0.20SR', '0.20SR'],
            ['125.46SR', '8.33SR', '0.41SR', '0.41SR'],
            ['216.66SR', '12.49SR', '0.62SR', '0.62SR'],
            ['432.49SR', '20.37SR', '1.01SR', '1.01SR'],
        ], $this->rowsUnderThreeTotals('get-tax-details?source=delivery_charge&' . self::EACH_SOURCE, amountsInARow: 4));
    }

    /** The amount of each order, its tax and the taxes that make it up: the administrator's screen, and the vendor's with its side panels. */
    #[DataProvider('readings')]
    public function test_the_orders_behind_a_vendors_tax(string $reading): void
    {
        $this->sellInBothCurrencies();
        $this->printEachTotal($reading);
        $rows = [
            '12.619KD', '1.646KD', '1.234KD', '0.412KD',
            '216.66SR', '30.18SR', '26.43SR', '3.75SR',
            '432.49SR', '56.41SR', '42.30SR', '14.10SR',
        ];
        $sidePanels = [
            '12.619KD', '1.234KD', '0.412KD', '1.646KD',
            '216.66SR', '26.43SR', '3.75SR', '30.18SR',
            '432.49SR', '42.30SR', '14.10SR', '56.41SR',
        ];

        $this->assertSame($rows, array_slice($this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=7')), 2));
        $this->assertSame([...$rows, ...$sidePanels], array_slice($this->amountsOn($this->asTheVendor('get-vat-report')), $reading === 'as_today' ? 5 : 7));
    }

    /** Both formats of every sheet that has a row for an order print what the screens print. */
    #[DataProvider('readings')]
    public function test_the_sheets_of_those_orders(string $reading): void
    {
        $this->sellInBothCurrencies();
        $this->printEachTotal($reading);
        $behindTheCommissions = 'tax-details-report-export?source=admin_commission&' . self::EVERY_SOURCE;
        $behindTheDeliveryCharges = 'tax-details-report-export?source=delivery_charge&' . self::EACH_SOURCE;

        foreach (['excel', 'csv'] as $format) {
            $cells = $this->cellsOf($this->asTheAdmin($behindTheCommissions . '&export_type=' . $format));
            $this->assertSame(['#203', '0.555KD', "Total Tax (20%): 0.111KD\nVAT (15%): 0.083KD\nMunicipality fee (5%): 0.028KD"],
                [$cells['B4'], $cells['D4'], $cells['E4']], $format);
            $this->assertSame(['#201', '1.064KD', "Total Tax (20%): 0.212KD\nVAT (15%): 0.159KD\nMunicipality fee (5%): 0.053KD"],
                [$cells['B6'], $cells['D6'], $cells['E6']], $format);
            $this->assertSame(['#101', '37.54SR', "Total Tax (20%): 7.50SR\nVAT (15%): 5.63SR\nMunicipality fee (5%): 1.87SR"],
                [$cells['B10'], $cells['D10'], $cells['E10']], $format);

            $cells = $this->cellsOf($this->asTheAdmin($behindTheDeliveryCharges . '&export_type=' . $format));
            $this->assertSame(['#203', '0.444KD', "Total Tax (5%): 0.022KD\nMunicipality fee (5%): 0.022KD"],
                [$cells['B4'], $cells['D4'], $cells['E4']], $format);
            $this->assertSame(['#101', '20.37SR', "Total Tax (5%): 1.01SR\nMunicipality fee (5%): 1.01SR"],
                [$cells['B11'], $cells['D11'], $cells['E11']], $format);

            foreach ([
                $this->asTheAdmin('vendor-tax-export?shop_id=7&export_type=' . $format),
                $this->asTheVendor('get-vat-report-export?export_type=' . $format),
            ] as $sheet) {
                $cells = $this->cellsOf($sheet);
                $this->assertSame(['#201', '12.619KD', ['1.646KD', '1.234KD', '0.412KD']],
                    [$cells['B4'], $cells['D4'], $this->amountsIn($cells['F4'])], $format);
                $this->assertSame(['#101', '432.49SR', ['56.41SR', '42.30SR', '14.10SR']],
                    [$cells['B6'], $cells['D6'], $this->amountsIn($cells['F6'])], $format);
            }
        }
    }

    /** The currency columns of a transaction are younger than some transactions, and an order of that age says what it was sold in itself. */
    public function test_an_order_whose_transaction_records_nothing_is_read_through_the_order(): void
    {
        $this->buildTaxReportWorld();
        $this->sell(order: 202, shop: self::SHOP, money: [30.4567, 3.0459, 0.7505, 3.9725], in: 'KWD', theTransactionRecordsIt: false,
            taxes: ['basic' => [self::VAT => 3.9725]]);
        $asTheVendorOwesIt = ['30.456KD', '3.972KD', '3.972KD'];
        $behindTheCommissions = 'admin_commission&' . self::EVERY_SOURCE;
        $behindTheDeliveryCharges = 'delivery_charge&' . self::EACH_SOURCE;

        $this->assertSame([['30.456KD', '3.045KD', '0.609KD', '0.456KD', '0.153KD']],
            $this->rowsUnderThreeTotals('get-tax-details?source=' . $behindTheCommissions, amountsInARow: 5));
        $this->assertSame($asTheVendorOwesIt, array_slice($this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=7')), 2));
        // The vendor's own row writes a tax that stands alone once, its slip names it above the sum.
        $this->assertSame(['30.456KD', '3.972KD', ...$asTheVendorOwesIt],
            array_slice($this->amountsOn($this->asTheVendor('get-vat-report')), 3));

        $cells = $this->cellsOf($this->asTheAdmin('tax-details-report-export?export_type=excel&source=' . $behindTheCommissions));
        $this->assertSame(['3.045KD', '0.609KD', '0.456KD', '0.153KD'], $this->amountsIn($cells['D4'] . ' ' . $cells['E4']));
        $cells = $this->cellsOf($this->asTheAdmin('tax-details-report-export?export_type=excel&source=' . $behindTheDeliveryCharges));
        $this->assertSame(['0.750KD', '0.037KD', '0.037KD'], $this->amountsIn($cells['D4'] . ' ' . $cells['E4']));
        $cells = $this->cellsOf($this->asTheVendor('get-vat-report-export?export_type=excel'));
        $this->assertSame($asTheVendorOwesIt, $this->amountsIn($cells['D4'] . ' ' . $cells['F4']));
    }

    /**
     * An order whose checkout filed no tax rows prints the tax the order itself carries, and that is money of the order too. The
     * administrator's screen printed a tax of nothing for it, under a card that counted the tax.
     */
    public function test_a_tax_that_was_filed_without_its_rows_is_the_orders_own(): void
    {
        $this->buildTaxReportWorld();
        $this->sell(order: 301, shop: self::SHOP, money: [7.6737, 0, 0, 1.0011], in: 'KWD', theTransactionRecordsIt: false);
        $theOrder = ['7.673KD', '1.001KD'];

        $this->assertSame([...$theOrder, ...$theOrder], array_slice($this->amountsOn($this->asTheVendor('get-vat-report')), 2));
        $this->assertSame($theOrder, array_slice($this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=7')), 2));
        $cells = $this->cellsOf($this->asTheVendor('get-vat-report-export?export_type=excel'));
        $this->assertSame($theOrder, [...$this->amountsIn($cells['D4']), ...$this->amountsIn($cells['F4'])]);

        $this->sell(order: 105, shop: self::OTHER_SHOP, money: [77.7777, 7.7777, 1.1111, 9.9999]);
        $this->assertSame(['291.66SR', '37.49SR'], array_slice($this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=8')), 2));
    }

    /**
     * Three taxes of 0.3337 dinars each print 0.333 cut one by one, which is two thousandths short of the 1.001 above them. The two that
     * are left over go to the lines that brought the running total past them.
     */
    public function test_the_taxes_of_one_order_add_up_to_the_tax_printed_above_them(): void
    {
        $this->buildTaxReportWorld();
        $this->sell(order: 301, shop: self::SHOP, money: [7.6737, 0, 0, 1.0011], in: 'KWD',
            taxes: ['basic' => [self::VAT => 0.3337, self::MUNICIPALITY_FEE => 0.3337], 'tax_on_delivery_charge' => [self::VAT => 0.3337]]);

        $this->assertSame(['7.673KD', '1.001KD', '0.333KD', '0.334KD', '0.334KD'],
            array_slice($this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=7')), 2));
        $this->assertSame(['1.001KD', '0.333KD', '0.334KD', '0.334KD'],
            $this->amountsIn($this->cellsOf($this->asTheVendor('get-vat-report-export?export_type=excel'))['F4']));
    }

    /**
     * A Saudi order of a platform of one currency records its riyals, so its lines add up too: 1.16 and 0.39 under 1.55. The same order from
     * before the record keeps the 1.16 and 0.38 it has always printed, because nothing an unrecorded order prints may move.
     */
    public function test_an_order_that_records_riyals_adds_up_and_one_that_records_nothing_is_left_as_it_was(): void
    {
        $this->buildTaxReportWorld();
        $this->runASingleCurrencyPlatform();
        $this->sell(order: 105, shop: self::OTHER_SHOP, money: [77.7777, 7.7777, 1.1111, 9.9999]);
        $this->sell(order: 106, shop: self::OTHER_SHOP, money: [77.7777, 7.7777, 1.1111, 9.9999], in: 'SAR');

        $this->assertSame([
            ['77.77SR', '7.77SR', '1.55SR', '1.16SR', '0.39SR'],
            ['77.77SR', '7.77SR', '1.55SR', '1.16SR', '0.38SR'],
        ], $this->rowsUnderThreeTotals('get-tax-details?source=admin_commission&' . self::EVERY_SOURCE, amountsInARow: 5));
    }

    /** A deployment that has not run the two migrations yet reads no currency off any order, and its reports are the ones it had. */
    public function test_a_database_without_the_currency_columns_prints_what_it_printed(): void
    {
        $this->buildTaxReportWorld(ordersRecordTheirCurrency: false);
        $this->sellInRiyals();

        $this->assertSame([
            '216.66SR', '30.18SR', '26.43SR', '3.75SR',
            '432.49SR', '56.41SR', '42.30SR', '14.10SR',
        ], array_slice($this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=7')), 2));
        $this->assertSame([
            ['46.29SR', '4.62SR', '0.92SR', '0.69SR', '0.23SR'],
            ['291.66SR', '29.16SR', '5.83SR', '4.37SR', '1.45SR'],
            ['216.66SR', '16.66SR', '3.33SR', '2.50SR', '0.83SR'],
            ['432.49SR', '37.54SR', '7.50SR', '5.63SR', '1.87SR'],
        ], $this->rowsUnderThreeTotals('get-tax-details?source=admin_commission&' . self::EVERY_SOURCE, amountsInARow: 5));
    }

    private function sellInBothCurrencies(): void
    {
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        $this->sellInDinars();
    }

    /** @return list<list<string>> the amounts of each order of the platform's own details screen, which prints three totals above its table */
    private function rowsUnderThreeTotals(string $uri, int $amountsInARow): array
    {
        return array_chunk(array_slice($this->amountsOn($this->asTheAdmin($uri)), 3), $amountsInARow);
    }
}
