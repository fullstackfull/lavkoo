<?php

namespace Tests\Feature\Reports;

use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\TaxModule\app\Traits\AdminTaxReportManagement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxReportWorld;
use Tests\TestCase;

/**
 * What the tax reports print over MANY orders, on both readings of {@see HowATotalOverManyCurrenciesIsPrinted} (D1-06, §3.7).
 *
 * The platform's own report is where adding currencies did the most harm: it added the commissions of every order and applied each tax rate
 * to that one sum, so the tax a Saudi company was told it owed was a fifth of riyals and dinars added together.
 *
 *  - On the default reading each figure is the one these reports printed before, from the same reads. The literals below were read off them.
 *  - On a block per currency there is one figure per currency, and a rate multiplies each currency's own sum before anything is cut: a fifth
 *    of 4.6659 dinars is 0.933, where the fifths printed for the three orders come to 0.932.
 *
 * What the row of ONE order prints is {@see ATaxReportPrintsEachOrderInItsOwnMoneyTest}'s question, and no setting decides it.
 */
class ATaxReportTotalsEachCurrencyOnItsOwnTest extends TestCase
{
    use BuildsTaxReportWorld;

    private const RIYALS_ON_THE_SCREENS = [
        'the platform' => '137.54SR | 27.50SR | 88.00SR | 17.60SR | 13.20SR | 4.40SR | 49.53SR | 9.90SR | 7.43SR | 2.47SR',
        'the platform, rates for each income' => '137.54SR | 20.07SR | 88.00SR | 17.60SR | 13.20SR | 4.40SR | 49.53SR | 2.47SR | 2.47SR',
        'the orders behind its commissions' => '987.12SR | 88.00SR | 17.60SR',
        'the orders behind its delivery charges' => '1,112.58SR | 49.53SR | 2.47SR',
        'every vendor' => '1,188.00SR | 156.34SR | 337.96SR | 43.53SR | 6.03SR'
            . ' | 724.58SR | 96.43SR | 78.58SR | 14.10SR | 3.75SR | 125.46SR | 16.36SR | 16.36SR',
        'one vendor' => '649.16SR | 86.60SR',
        'the vendor, on his own panel' => '649.16SR | 86.60SR | 68.74SR | 14.10SR | 3.75SR',
    ];

    private const RIYALS_IN_THE_SHEETS = [
        'the platform' => '27.50SR | 137.54SR | 88.00SR | 17.60SR | 13.20SR | 4.40SR | 49.53SR | 9.90SR | 7.43SR | 2.47SR',
        'the orders behind its commissions' => '17.60SR | 88.00SR',
        'the orders behind its delivery charges' => '2.47SR | 49.53SR',
        'every vendor' => '1,188.00SR | 156.34SR | 337.96SR | 43.53SR | 6.03SR'
            . ' | 724.58SR | 96.43SR | 78.58SR | 14.10SR | 3.75SR | 125.46SR | 16.36SR | 16.36SR',
        'one vendor' => '649.16SR | 86.60SR',
        'the vendor, on his own panel' => '649.16SR | 86.60SR',
    ];

    private const RIYALS_OF_A_PLATFORM_OF_ONE_CURRENCY = [
        'the platform' => '36.67SR | 7.33SR | 23.46SR | 4.69SR | 3.52SR | 1.17SR | 13.20SR | 2.64SR | 1.98SR | 0.66SR',
        'the platform, rates for each income' => '36.67SR | 5.35SR | 23.46SR | 4.69SR | 3.52SR | 1.17SR | 13.20SR | 0.66SR | 0.66SR',
        'the orders behind its commissions' => '263.23SR | 23.46SR | 4.69SR',
        'the orders behind its delivery charges' => '296.69SR | 13.20SR | 0.66SR',
        'every vendor' => '316.80SR | 41.69SR | 90.12SR | 11.61SR | 1.61SR'
            . ' | 193.22SR | 25.71SR | 20.95SR | 3.76SR | 1.00SR | 33.45SR | 4.36SR | 4.36SR',
        'one vendor' => '173.11SR | 23.09SR',
        'the vendor, on his own panel' => '173.11SR | 23.09SR | 18.33SR | 3.76SR | 1.00SR',
    ];

    private const READ_BEFORE = [
        'the platform' => 'taxes taxes order_transactions order_taxes taxes orders taxes',
        'the platform, rates for each income' => 'taxes taxes order_transactions order_taxes taxes orders taxes',
        'the orders behind its commissions' => 'taxes taxes order_transactions order_taxes taxes orders',
        'the orders behind its delivery charges' => 'taxes taxes order_transactions order_taxes taxes orders',
        'every vendor' => 'order_transactions order_taxes taxes orders',
        'one vendor' => 'order_transactions order_taxes taxes orders',
        'the vendor, on his own panel' => 'order_transactions order_taxes taxes orders',
    ];

    /** Riyals alone are one currency, so on either reading a Saudi platform files the totals it has always filed. */
    #[DataProvider('readings')]
    public function test_riyals_alone_total_what_they_always_did(string $reading): void
    {
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        $this->printEachTotal($reading);

        $this->assertSame(self::RIYALS_ON_THE_SCREENS, $this->totalsOnTheScreens());
        $this->assertSame(self::RIYALS_IN_THE_SHEETS, $this->totalsInTheSheets(format: 'excel'));

        $this->runASingleCurrencyPlatform();
        $this->assertSame(self::RIYALS_OF_A_PLATFORM_OF_ONE_CURRENCY, $this->totalsOnTheScreens());
    }

    public function test_a_tax_report_without_two_days_is_of_its_last_seven(): void
    {
        $reader = new class () {
            use AdminTaxReportManagement;
        };
        $lastSeven = now()->subDays(6)->format('m/d/Y') . ' - ' . now()->format('m/d/Y');

        foreach ([null, '', '2026-01-05', 'soon - later', ['a'], 'soon - 01/05/2026'] as $dates) {
            $this->assertSame($lastSeven, $reader::getTaxReportDateRange(dates: $dates));
        }
        $this->assertSame('01/05/2026 - 02/06/2026', $reader::getTaxReportDateRange(dates: '01/05/2026 - 02/06/2026'));
    }

    /** Dinars beside them change nothing until the setting is on. The sum is a figure in no currency, which is why there is a setting. */
    public function test_the_default_reading_keeps_the_one_sum(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        $this->sellInDinars();

        $this->assertSame([
            'the platform' => '164.21SR | 32.84SR | 105.50SR | 21.10SR | 15.82SR | 5.27SR | 58.70SR | 11.74SR | 8.80SR | 2.93SR',
            'the platform, rates for each income' => '164.21SR | 24.03SR | 105.50SR | 21.10SR | 15.82SR | 5.27SR | 58.70SR | 2.93SR | 2.93SR',
            'the orders behind its commissions' => '1,185.69SR | 105.50SR | 21.10SR',
            'the orders behind its delivery charges' => '1,311.16SR | 58.70SR | 2.93SR',
            'every vendor' => '1,386.57SR | 182.24SR | 162.49SR | 21.19SR | 21.19SR | 452.17SR | 58.43SR | 14.89SR | 6.03SR'
                . ' | 771.90SR | 102.61SR | 83.21SR | 15.64SR | 3.75SR',
            'one vendor' => '696.48SR | 92.77SR',
            'the vendor, on his own panel' => '696.48SR | 92.77SR | 73.37SR | 15.64SR | 3.75SR',
        ], $this->totalsOnTheScreens());

        foreach (['excel', 'csv'] as $format) {
            $this->assertSame([
                'the platform' => '32.84SR | 164.21SR | 105.50SR | 21.10SR | 15.82SR | 5.27SR | 58.70SR | 11.74SR | 8.80SR | 2.93SR',
                'the orders behind its commissions' => '21.10SR | 105.50SR',
                'the orders behind its delivery charges' => '2.93SR | 58.70SR',
                'every vendor' => '1,386.57SR | 182.24SR | 162.49SR | 21.19SR | 21.19SR | 452.17SR | 58.43SR | 14.89SR | 6.03SR'
                    . ' | 771.90SR | 102.61SR | 83.21SR | 15.64SR | 3.75SR',
                'one vendor' => '696.48SR | 92.77SR',
                'the vendor, on his own panel' => '696.48SR | 92.77SR',
            ], $this->totalsInTheSheets($format), $format);
        }
    }

    /** With the setting on, no figure of any report adds dinars to riyals, and a rate is taken on each currency's own base. */
    public function test_a_block_per_currency_never_adds_one_currency_to_another(): void
    {
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        $this->sellInDinars();
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $this->assertSame([
            'the platform' => '7.111KD | 1.422KD | 4.665KD | 0.933KD | 0.699KD | 0.233KD | 2.445KD | 0.489KD | 0.366KD | 0.122KD'
                . ' | 137.54SR | 27.50SR | 88.00SR | 17.60SR | 13.20SR | 4.40SR | 49.53SR | 9.90SR | 7.43SR | 2.47SR',
            'the platform, rates for each income' => '7.111KD | 1.055KD | 4.665KD | 0.933KD | 0.699KD | 0.233KD | 2.445KD | 0.122KD | 0.122KD'
                . ' | 137.54SR | 20.07SR | 88.00SR | 17.60SR | 13.20SR | 4.40SR | 49.53SR | 2.47SR | 2.47SR',
            'the orders behind its commissions' => '52.952KD + 987.12SR | 4.665KD + 88.00SR | 0.933KD + 17.60SR',
            'the orders behind its delivery charges' => '52.952KD + 1,112.58SR | 2.445KD + 49.53SR | 0.122KD + 2.47SR',
            'every vendor' => '52.952KD + 1,188.00SR | 6.906KD + 156.34SR'
                . ' | 9.876KD + 125.46SR | 1.288KD + 16.36SR | 1.288KD + 16.36SR'
                . ' | 30.456KD + 337.96SR | 3.972KD + 43.53SR | 3.972KD | 6.03SR'
                . ' | 12.619KD + 724.58SR | 1.646KD + 96.43SR | 1.234KD + 78.58SR | 0.411KD + 14.10SR | 3.75SR',
            'one vendor' => '12.619KD + 649.16SR | 1.646KD + 86.60SR',
            // His panel draws a field of a hundred for each currency, with its sales and its tax beside it; then each kind of tax.
            'the vendor, on his own panel' => '12.619KD | 1.646KD | 649.16SR | 86.60SR | 1.234KD + 68.74SR | 0.411KD + 14.10SR | 3.75SR',
        ], $this->totalsOnTheScreens(ofTheVendorsPanel: 7));
    }

    /**
     * A period that sold in dinars alone is a report in dinars. An income the administrator chose no rate for owes no tax in the money it was
     * earned in, and the riyals of the panel, which nobody paid, are not a second currency under the total.
     */
    public function test_an_income_without_a_rate_owes_nothing_in_the_money_it_was_earned_in(): void
    {
        $this->buildTaxReportWorld();
        $this->sellInDinars();
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);
        $commissionsOnly = 'date_range_type=this_fiscal_year&calculate_tax_on=individual_source&tax_on_order_commission[]=1';

        $this->assertSame(['7.111KD', '0.699KD', '4.665KD', '0.699KD', '0.699KD', '2.445KD', '0.000KD'],
            $this->amountsOn($this->asTheAdmin('get-tax-report?' . $commissionsOnly)));
        foreach (['excel', 'csv'] as $format) {
            $cells = $this->cellsOf($this->asTheAdmin('admin-tax-report-export?' . $commissionsOnly . '&export_type=' . $format));
            $this->assertSame(['Total Tax Amount', '0.699KD', 'Total amount', '7.111KD'], [$cells['A3'], $cells['C3'], $cells['A4'], $cells['C4']], $format);
            $this->assertSame('Total (0%): 0.000KD', $cells['D7'], $format);
        }

        $this->sellInRiyals();
        $this->assertSame(['7.111KD', '0.699KD', '4.665KD', '0.699KD', '0.699KD', '2.445KD', '0.000KD',
            '137.54SR', '13.20SR', '88.00SR', '13.20SR', '13.20SR', '49.53SR', '0.00SR'], $this->amountsOn($this->asTheAdmin('get-tax-report?' . $commissionsOnly)));
    }

    /** "All" among the rates is every rate there is, and not a tax of nothing. */
    public function test_all_rates_are_every_rate(): void
    {
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        $period = 'get-tax-report?date_range_type=this_fiscal_year&calculate_tax_on=all_source&';
        $each = implode('&', array_map(static fn (int $id): string => "tax_rate[]=$id", DB::table('taxes')->pluck('id')->all()));

        $this->assertSame($this->amountsOn($this->asTheAdmin($period . $each)), $this->amountsOn($this->asTheAdmin($period . 'tax_rate[]=all')));
        $this->assertNotSame('0.00SR', $this->amountsOn($this->asTheAdmin($period . 'tax_rate[]=all'))[1]);
    }

    /** An income no order brought in is a zero in the money the report was earned in, and adds no line to the totals of the income that did come in. */
    #[DataProvider('moneyOfOneSale')]
    public function test_an_income_nobody_paid_adds_no_currency_to_the_totals(string $soldIn, array $totals): void
    {
        $this->buildTaxReportWorld();
        $this->sell(order: 203, shop: self::IN_HOUSE_SHOP, money: [9.8765, 0, 2.4455, 1.2882], in: $soldIn);
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);
        $printed = [...$totals, ...array_fill(0, 4, $soldIn === 'KWD' ? '0.000KD' : '0.00SR')];

        foreach (['multi_currency', 'single_currency'] as $model) {
            $this->set(['currency_model' => $model]);

            $this->assertSame($printed, array_slice($this->amountsOn($this->asTheAdmin('get-tax-report?' . self::EVERY_SOURCE)), 0, 6), $model);
            $cells = $this->cellsOf($this->asTheAdmin('admin-tax-report-export?' . self::EVERY_SOURCE . '&export_type=csv'));
            $this->assertSame([$totals[1], $totals[0]], $this->amountsIn($cells['C3'] . ' ' . $cells['C4']), $model);
        }
    }

    /** @return array<string, array{0: string, 1: list<string>}> the currency of the one sale, and the income and the tax above the table */
    public static function moneyOfOneSale(): array
    {
        return [
            'a sale in dinars' => ['KWD', ['2.445KD', '0.489KD']],
            'a sale that records riyals' => ['SAR', ['2.44SR', '0.48SR']],
        ];
    }

    /** A figure for each currency is a line of its own in the cell the one amount had, so a sheet keeps the rows it has. */
    public function test_the_sheets_keep_the_currencies_apart_too(): void
    {
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        $this->sellInDinars();
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $platform = $this->cellsOf($this->asTheAdmin('admin-tax-report-export?' . self::EVERY_SOURCE . '&export_type=excel'));
        $this->assertSame(['Total Tax Amount', "1.422KD\n27.50SR", 'Total amount', "7.111KD\n137.54SR"], [$platform['A3'], $platform['C3'], $platform['A4'], $platform['C4']]);
        $this->assertSame("4.665KD\n88.00SR", $platform['C6']);
        $this->assertSame("Total (20%): 0.933KD\n17.60SR\nVAT (15%): 0.699KD\n13.20SR\nMunicipality fee (5%): 0.233KD\n4.40SR", $platform['D6']);
        $this->assertArrayNotHasKey('A8', $platform, 'a second currency became a row of its own under an income the sheet counts once');

        foreach (['excel', 'csv'] as $format) {
            $this->assertSame([
                'the platform' => '1.422KD + 27.50SR | 7.111KD + 137.54SR'
                    . ' | 4.665KD + 88.00SR | 0.933KD + 17.60SR | 0.699KD + 13.20SR | 0.233KD + 4.40SR'
                    . ' | 2.445KD + 49.53SR | 0.489KD + 9.90SR | 0.366KD + 7.43SR | 0.122KD + 2.47SR',
                'the orders behind its commissions' => '0.933KD + 17.60SR | 4.665KD + 88.00SR',
                'the orders behind its delivery charges' => '0.122KD + 2.47SR | 2.445KD + 49.53SR',
                'every vendor' => '52.952KD + 1,188.00SR | 6.906KD + 156.34SR'
                    . ' | 9.876KD + 125.46SR | 1.288KD + 16.36SR | 1.288KD + 16.36SR'
                    . ' | 30.456KD + 337.96SR | 3.972KD + 43.53SR | 3.972KD | 6.03SR'
                    . ' | 12.619KD + 724.58SR | 1.646KD + 96.43SR | 1.234KD + 78.58SR | 0.411KD + 14.10SR | 3.75SR',
                'one vendor' => '12.619KD + 649.16SR | 1.646KD + 86.60SR',
                'the vendor, on his own panel' => '12.619KD + 649.16SR | 1.646KD + 86.60SR',
            ], $this->totalsInTheSheets($format), $format);
        }
    }

    /**
     * A platform of one currency began to record its riyals on the orders themselves at some point of its life. Both halves of its history are
     * riyals, held as riyals, so a Saudi company still files one total.
     */
    #[DataProvider('readings')]
    public function test_the_two_halves_of_a_saudi_history_are_one_total(string $reading): void
    {
        $this->buildTaxReportWorld();
        $this->runASingleCurrencyPlatform();
        $this->sellInRiyals();
        DB::table('order_transactions')->where('order_id', '>', 103)->update(['currency_code' => 'SAR', 'currency_rate' => 1]);
        $this->printEachTotal($reading);

        $this->assertSame(self::RIYALS_OF_A_PLATFORM_OF_ONE_CURRENCY, $this->totalsOnTheScreens());
    }

    /** A currency recorded at a rate the platform does not honour prints as the platform's own money, so it cannot join the one it names. */
    public function test_an_amount_that_is_not_in_the_currency_it_names_is_kept_out_of_that_currencys_total(): void
    {
        $this->buildTaxReportWorld();
        $this->sellInDinars();
        DB::table('order_transactions')->where('order_id', 203)->update(['currency_rate' => 0.307]);
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $this->assertSame(['37.03SR + 43.076KD', '4.83SR + 5.618KD'],
            array_slice($this->amountsOn($this->asTheAdmin('vendor-wise-taxes')), 0, 2));
    }

    /**
     * A platform that converts holds an order that names no currency in its base unit, and one that names riyals in riyals. The two are not
     * added up as if they were one unit: 115.3333 of the first are 432.49 riyals, and 115.3333 of the second are 115.33.
     */
    public function test_on_a_platform_that_converts_an_order_without_a_record_is_kept_to_itself(): void
    {
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        DB::table('order_transactions')->where('order_id', 101)->update(['currency_code' => 'SAR', 'currency_rate' => 1]);
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $this->assertSame(['115.33SR + 216.66SR', '15.04SR + 30.18SR'],
            array_slice($this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=7')), 0, 2));
    }

    /** A period nobody bought anything in prints one zero on either reading, not an empty cell. */
    #[DataProvider('readings')]
    public function test_a_period_without_a_sale_totals_nothing(string $reading): void
    {
        $this->buildTaxReportWorld();
        $this->printEachTotal($reading);

        $this->assertSame(['0.00SR', '0.00SR'], $this->amountsOn($this->asTheAdmin('vendor-wise-taxes')));
        $this->assertSame(['0.00SR', '0.00SR', '0.00SR'],
            $this->amountsOn($this->asTheAdmin('get-tax-details?source=admin_commission&' . self::EVERY_SOURCE)));
    }

    /** The tables each report read before any of this, in order. A report about riyals reads neither more nor other ones. */
    public function test_a_report_about_riyals_reads_what_it_did(): void
    {
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        $this->asTheAdmin('get-tax-report?' . self::EVERY_SOURCE)->assertOk();

        $this->assertSame(self::READ_BEFORE, $this->whatEachScreenReads());
    }

    /** Dinars cost one read of their currency, by the first screen that prints one. Keeping them apart from the riyals costs none. */
    public function test_a_second_currency_is_read_once_and_the_setting_reads_nothing(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);
        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        $this->sellInDinars();
        $this->asTheAdmin('get-tax-report?' . self::EVERY_SOURCE)->assertOk();
        $first = 'the orders behind its commissions';

        $this->assertSame([...self::READ_BEFORE, $first => self::READ_BEFORE[$first] . ' currencies'], $this->whatEachScreenReads());

        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);
        $this->assertSame(self::READ_BEFORE, $this->whatEachScreenReads());
    }

    /** @return array<string, array{0: Closure(): TestResponse, 1: ?int}> screen => how it is opened, and how many totals stand above its rows */
    private function screens(int $ofTheVendorsPanel = 5): array
    {
        return [
            'the platform' => [fn () => $this->asTheAdmin('get-tax-report?' . self::EVERY_SOURCE), null],
            'the platform, rates for each income' => [fn () => $this->asTheAdmin('get-tax-report?' . self::EACH_SOURCE), null],
            'the orders behind its commissions' => [
                fn () => $this->asTheAdmin('get-tax-details?source=admin_commission&' . self::EVERY_SOURCE), 3,
            ],
            'the orders behind its delivery charges' => [
                fn () => $this->asTheAdmin('get-tax-details?source=delivery_charge&' . self::EACH_SOURCE), 3,
            ],
            'every vendor' => [fn () => $this->asTheAdmin('vendor-wise-taxes'), null],
            'one vendor' => [fn () => $this->asTheAdmin('vendor-tax-report?shop_id=7'), 2],
            'the vendor, on his own panel' => [fn () => $this->asTheVendor('get-vat-report'), $ofTheVendorsPanel],
        ];
    }

    /** @return array<string, string> screen => the figures over many orders that it prints, as a reader meets them */
    private function totalsOnTheScreens(int $ofTheVendorsPanel = 5): array
    {
        return array_map(
            fn (array $screen): string => implode(' | ', array_slice($this->amountsOn($screen[0]()), 0, $screen[1])),
            $this->screens(ofTheVendorsPanel: $ofTheVendorsPanel),
        );
    }

    /** @return array<string, string> sheet => the figures over many orders that its cells print: every cell, or the two totals above its rows */
    private function totalsInTheSheets(string $format): array
    {
        $as = '&export_type=' . $format;
        $summaryOf = fn (TestResponse $sheet): array => array_intersect_key($this->cellsOf($sheet), ['C3' => true, 'C4' => true]);
        $behind = fn (string $source): TestResponse => $this->asTheAdmin('tax-details-report-export?source=' . $source . $as);
        $cells = [
            'the platform' => $this->cellsOf($this->asTheAdmin('admin-tax-report-export?' . self::EVERY_SOURCE . $as)),
            'the orders behind its commissions' => $summaryOf($behind('admin_commission&' . self::EVERY_SOURCE)),
            'the orders behind its delivery charges' => $summaryOf($behind('delivery_charge&' . self::EACH_SOURCE)),
            'every vendor' => $this->cellsOf($this->asTheAdmin('vendor-wise-taxes-export?' . $as)),
            'one vendor' => $summaryOf($this->asTheAdmin('vendor-tax-export?shop_id=7' . $as)),
            'the vendor, on his own panel' => $summaryOf($this->asTheVendor('get-vat-report-export?' . $as)),
        ];

        return array_map(
            fn (array $printed): string => implode(' | ', $this->amountsIn(str_replace("\n", ' + ', implode(' | ', $printed)))),
            $cells,
        );
    }

    /** @return array<string, string> screen => the tables of its figures, one word for each query */
    private function whatEachScreenReads(): array
    {
        return array_map(static function (array $screen): string {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $screen[0]()->assertOk();
            $tables = array_map(
                static fn (array $sent): string => preg_match('~ from ["`](\w+)["`]~', $sent['query'], $table) ? $table[1] : '',
                DB::getQueryLog(),
            );

            return implode(' ', array_intersect($tables, ['order_transactions', 'orders', 'order_taxes', 'taxes', 'currencies']));
        }, $this->screens());
    }
}
