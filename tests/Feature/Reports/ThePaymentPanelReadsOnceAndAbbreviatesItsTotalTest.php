<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\ReportController;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * The payment panel of the admin earning page as it ships: the markup it has always been, out of the one read it has always made. And, once
 * a block per currency is turned on, every row of the period in exactly one block and in its own money.
 *
 * Giving the panel a block per currency (owner-register decision §3.7) changed it while the decision was still off. The total in the ring
 * went through `orderMoney()`, which prints every digit where the page abbreviates (SR7.2K+) and follows the store's own symbol position
 * and decimals where the page does not. And the window was read once per currency and added back together, several times the queries for a
 * sum that was only the same figure while every order was in one of the passes.
 *
 * So the page is rendered here by its own controller and its own view, and the two expressions it held before that change are written out
 * below and compared with what it prints.
 *
 * A page read one currency at a time is only as good as its list of currencies, so the rows below are the ones a list can miss, read twice
 * or call by another money: sold on the period's last afternoon, spelled another way, or recorded by a tax or a refund alone. The cards and
 * the table are made of the same passes as the panel, and are read here with it. Which passes are added and which are kept apart is
 * {@see TheEarningCardsTotalOneCurrencyAtATimeTest}; this file is about what reaches the screen.
 */
class ThePaymentPanelReadsOnceAndAbbreviatesItsTotalTest extends TestCase
{
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const TABLES = [
        'order_edit_histories', 'refund_transactions', 'order_transactions', 'orders', 'delivery_men', 'products', 'sellers', 'currencies', 'business_settings',
    ];

    private const TODAY = '2026-10-14 10:00:00';

    private const OCTOBER = ['date_type' => 'custom_date', 'from' => '2026-10-01', 'to' => '2026-10-31'];

    /** A store in riyals that converts nothing, so a figure on the page is the figure in the table. */
    private const A_RIYAL_STORE = ['currency_model' => 'single_currency', 'system_default_currency' => '2', 'decimal_point_settings' => '2', 'currency_symbol_position' => 'left'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::TODAY);
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->dropTheTables();
        $this->createTheTablesThePageReads();
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'US Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => '1'],
            ['id' => 2, 'name' => 'Saudi Riyal', 'symbol' => 'SR', 'code' => 'SAR', 'exchange_rate' => '3.75'],
            ['id' => 3, 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'code' => 'KWD', 'exchange_rate' => '0.307'],
            ['id' => 4, 'name' => 'Bahraini Dinar', 'symbol' => 'BD', 'code' => 'BHD', 'exchange_rate' => '0.376'],
            ['id' => 5, 'name' => 'Omani Rial', 'symbol' => 'OR', 'code' => 'OMR', 'exchange_rate' => '0.385'],
        ]);
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
    }

    protected function tearDown(): void
    {
        $this->dropTheTables();

        parent::tearDown();
    }

    /** @return array<string, array{settings: array<string, string|null>, stored: float, ring: string, legend: string}> */
    public static function totalsAsTheyShip(): array
    {
        return [
            'over a thousand it is abbreviated' => ['settings' => [], 'stored' => 7150.37, 'ring' => 'SR7.2K+', 'legend' => '(SR7,150.37)'],
            'and over a million' => ['settings' => [], 'stored' => 5735000.0, 'ring' => 'SR5.7M+', 'legend' => '(SR5,735,000.00)'],
            'under a thousand it is written out' => ['settings' => [], 'stored' => 999.99, 'ring' => 'SR999.99', 'legend' => '(SR999.99)'],
            'its symbol is on the left where the store puts it on the right' => [
                'settings' => ['currency_symbol_position' => 'right'], 'stored' => 65.75, 'ring' => 'SR65.75', 'legend' => '(65.75SR)',
            ],
            'it has two decimals where the store has not said how many it prints' => [
                'settings' => ['decimal_point_settings' => null], 'stored' => 65.75, 'ring' => 'SR65.75', 'legend' => '(SR65.75)',
            ],
            'and three where the money is a dinar' => [
                'settings' => ['system_default_currency' => '3', 'decimal_point_settings' => '3'], 'stored' => 20.185, 'ring' => 'KD20.185', 'legend' => '(KD20.185)',
            ],
            'a store that converts abbreviates the converted figure' => [
                'settings' => ['currency_model' => 'multi_currency'], 'stored' => 2000.0, 'ring' => 'SR7.5K+', 'legend' => '(SR7,500.00)',
            ],
        ];
    }

    #[DataProvider('totalsAsTheyShip')]
    public function test_as_it_ships_the_ring_and_its_legend_print_what_they_always_printed(array $settings, float $stored, string $ring, string $legend): void
    {
        $this->aStore(settings: $settings);
        $this->delivered(amount: $stored, paidBy: 'cash_on_delivery');

        $page = $this->page();

        self::assertSame($ring . ' ' . translate('payments_Amount'), $this->ringIn($page), 'The total and its caption, and nothing between them.');
        self::assertSame($legend, $this->legendsIn($page)[0]);
        self::assertSame($ring, $this->theTotalAsThePageWroteIt(total: $stored));
        self::assertSame($legend, '(' . $this->anAmountAsThePageWroteIt(amount: $stored) . ')');
    }

    public function test_as_it_ships_every_group_is_beside_its_own_way_of_paying_and_the_total_is_the_four_less_what_was_returned(): void
    {
        $this->aStore();
        $this->delivered(amount: 1000.0, paidBy: 'cash_on_delivery');
        $this->delivered(amount: 2000.0, paidBy: 'stripe');
        $this->delivered(amount: 300.0, paidBy: 'pay_by_wallet');
        $edited = $this->delivered(amount: 40.0, paidBy: 'offline_payment');
        $this->edited(orderId: $edited, dueAmount: 5.5, dueMethod: 'cash_on_delivery');
        $this->edited(orderId: $edited, returnAmount: 45.25);

        $page = $this->page();

        self::assertSame(['(SR1,005.50)', '(SR2,000.00)', '(SR300.00)', '(SR40.00)', '(SR45.25)'], $this->legendsIn($page), 'Cash, digital, wallet, offline, returned.');
        self::assertSame('SR3.3K+ ' . translate('payments_Amount'), $this->ringIn($page), '3,300.25');
    }

    /** The cases above read what a person sees. This one sees the blanks too, which a line holding nothing but a directive leaves in the page. */
    public function test_as_it_ships_the_markup_of_the_panel_is_this_to_the_byte(): void
    {
        $this->aStore();
        $this->delivered(amount: 7150.37, paidBy: 'cash_on_delivery');
        [$total, $cash, $digital, $wallet, $offline, $returned] = array_map(
            static fn (string $key): string => translate($key),
            ['payments_Amount', 'cash_payments', 'digital_payments', 'wallet', 'offline_payments', 'Returned_Amount'],
        );

        self::assertSame(
            <<<HTML
            <div class="k-paid__all" data-k-paid-total>
                                <div ><b dir="ltr">SR7.2K+</b></div>
                            <span>{$total}</span>
                </div>
                                <div class="k-ribbon" aria-hidden="true" >
                                                            <i class="k-ribbon__part" data-k-slice="2" style="--k-share: 100" data-k-tip="{$cash}" data-k-tip-note="100%"></i>
                                                                                                                                                                </div>
                    <ul class="k-paid__ways" data-k-paid-ways>
                                <li data-k-slice="2">
                            <span>{$cash}</span>
                            <span class="k-paid__sums"><b >SR7,150.37</b></span>
                        </li>
                                <li data-k-slice="1">
                            <span>{$digital}</span>
                            <span class="k-paid__sums"><b >SR0.00</b></span>
                        </li>
                                <li data-k-slice="3">
                            <span>{$wallet}</span>
                            <span class="k-paid__sums"><b >SR0.00</b></span>
                        </li>
                                <li data-k-slice="4">
                            <span>{$offline}</span>
                            <span class="k-paid__sums"><b >SR0.00</b></span>
                        </li>
                                <li data-k-slice="5">
                            <span>{$returned}</span>
                            <span class="k-paid__sums"><b >SR0.00</b></span>
                        </li>
                        </ul>
            HTML,
            $this->partOf($this->page(), from: '<div class="k-paid__all"', to: '</ul>') . '</ul>',
        );
    }

    public function test_as_it_ships_the_panel_reads_the_window_once_however_many_currencies_it_holds(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);
        $this->aStore();
        $this->oneOrderIn('SAR', 'KWD', 'AED');

        [$sums, $editHistories] = $this->readsOfThePanel();

        self::assertCount(4, $sums, 'One sum for each of the four ways of paying.');
        self::assertSame([], array_filter($sums, static fn (string $sum): bool => str_contains($sum, 'currency_code')), 'None of them is narrowed to a currency.');
        self::assertCount(1, $editHistories, 'And one read of the edits, of every order at once.');
        self::assertStringContainsString('in (1, 2, 3)', $editHistories[0]);
    }

    /** The control: the case above would prove nothing if the reads were counted wrongly, or if the decision had stopped narrowing them. */
    public function test_with_the_decision_on_the_panel_reads_the_window_once_for_each_currency(): void
    {
        $this->aStore();
        $this->theDecisionIsOn();
        $this->oneOrderIn('SAR', 'KWD', 'AED');

        [$sums, $editHistories] = $this->readsOfThePanel();

        self::assertCount(12, $sums);
        self::assertCount(12, array_filter($sums, static fn (string $sum): bool => str_contains($sum, 'currency_code')));
        self::assertCount(3, $editHistories);
    }

    /** @return array<string, array{code: string, soldOn: string, perCurrency: string}> a second order that a read per currency can lose */
    public static function ordersAPassPerCurrencyCanLose(): array
    {
        $early = '2020-02-02 09:00:00';

        return [
            'its code is recorded in small letters' => ['code' => 'sar', 'soldOn' => $early, 'perCurrency' => 'SR507.00'],
            'its code is recorded between spaces' => ['code' => ' SAR ', 'soldOn' => $early, 'perCurrency' => 'SR507.00'],
            'its code is recorded with a tab after it' => ['code' => "SAR\t", 'soldOn' => $early, 'perCurrency' => 'SR507.00'],
            'its code is recorded with a line break before it' => ['code' => "\r\nSAR", 'soldOn' => $early, 'perCurrency' => 'SR507.00'],
            'its code is recorded with an accent, which makes it another code' => [
                'code' => 'SÁR', 'soldOn' => $early, 'perCurrency' => 'SR500.00 SAR SR7.00 SAR',
            ],
            'its currency is recorded as nothing but a space' => ['code' => ' ', 'soldOn' => $early, 'perCurrency' => 'SR500.00 SAR SR7.00 SAR'],
            'its currency is recorded as nothing but a tab' => ['code' => "\t", 'soldOn' => $early, 'perCurrency' => 'SR500.00 SAR SR7.00 SAR'],
            'its currency is first sold in more than three years into the period' => [
                'code' => 'KWD', 'soldOn' => '2026-10-01 09:00:00', 'perCurrency' => 'KD7.000 KWD SR500.00 SAR',
            ],
            'its currency is first sold in on the last afternoon of the period' => [
                'code' => 'KWD', 'soldOn' => '2026-10-14 15:00:00', 'perCurrency' => 'KD7.000 KWD SR500.00 SAR',
            ],
        ];
    }

    #[DataProvider('ordersAPassPerCurrencyCanLose')]
    public function test_every_delivered_order_of_the_window_is_in_the_total_under_either_reading(string $code, string $soldOn, string $perCurrency): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);
        $this->aStore();
        $this->delivered(amount: 500.0, paidBy: 'cash_on_delivery', currency: 'SAR', soldOn: '2020-02-01 09:00:00');
        $this->delivered(amount: 7.0, paidBy: 'cash_on_delivery', currency: $code, soldOn: $soldOn);
        $sixYears = ['date_type' => 'custom_date', 'from' => '2020-01-01', 'to' => '2026-10-14'];

        $asItShips = $this->page(filter: $sixYears);
        self::assertSame('SR507.00 ' . translate('payments_Amount'), $this->ringIn($asItShips));
        self::assertSame('(SR507.00)', $this->legendsIn($asItShips)[0]);

        $this->theDecisionIsOn();
        self::assertSame($perCurrency . ' ' . translate('payments_Amount'), $this->ringIn($this->page(filter: $sixYears)));
    }

    public function test_with_the_decision_on_each_currency_has_its_own_total_in_its_own_money(): void
    {
        $this->aStore();
        $this->theDecisionIsOn();
        $this->delivered(amount: 7150.37, paidBy: 'cash_on_delivery', currency: 'SAR');
        $this->delivered(amount: 2185.125, paidBy: 'cash_on_delivery', currency: 'KWD');

        $page = $this->page();

        self::assertSame('KD2.2K+ KWD SR7.2K+ SAR ' . translate('payments_Amount'), $this->ringIn($page));
        self::assertSame('(KD2,185.125)(SR7,150.37)', $this->legendsIn($page)[0]);
    }

    /** @return array<string, array{sold: array<string, float>, ring: string, legend: string}> totals under a thousand, in money of three decimals */
    public static function totalsOfMoneyWithThreeDecimals(): array
    {
        return [
            'dinars beside riyals, which have two' => [
                'sold' => ['KWD' => 20.185, 'SAR' => 500.0], 'ring' => 'KD20.185 KWD SR500.00 SAR', 'legend' => '(KD20.185)(SR500.00)',
            ],
            'four fils' => ['sold' => ['KWD' => 0.004], 'ring' => 'KD0.004', 'legend' => '(KD0.004)'],
            'every currency that has three, one of them just under a thousand' => [
                'sold' => ['BHD' => 12.345, 'KWD' => 999.999, 'OMR' => 1.005],
                'ring' => 'BD12.345 BHD KD999.999 KWD OR1.005 OMR',
                'legend' => '(BD12.345)(KD999.999)(OR1.005)',
            ],
        ];
    }

    #[DataProvider('totalsOfMoneyWithThreeDecimals')]
    public function test_with_the_decision_on_a_total_written_out_has_every_decimal_of_its_currency(array $sold, string $ring, string $legend): void
    {
        $this->aStore();
        $this->theDecisionIsOn();
        foreach ($sold as $currency => $amount) {
            $this->delivered(amount: $amount, paidBy: 'cash_on_delivery', currency: $currency);
        }

        $page = $this->page();

        self::assertSame($ring . ' ' . translate('payments_Amount'), $this->ringIn($page));
        self::assertSame($legend, $this->legendsIn($page)[0], 'The one amount each total is made of.');
    }

    /** @return array<string, array{filter: array<string, string>, partOfIt: string}> a period for each of the five ways the report reads one */
    public static function periodsAsTheReportReadsThem(): array
    {
        return [
            'today' => ['filter' => ['date_type' => 'today'], 'partOfIt' => 'Wednesday'],
            'this week' => ['filter' => ['date_type' => 'this_week'], 'partOfIt' => 'Wednesday'],
            'days of one month' => ['filter' => self::OCTOBER, 'partOfIt' => '14'],
            'months of one year' => ['filter' => ['from' => '2026-02-01'] + self::OCTOBER, 'partOfIt' => 'October'],
            'days of two years' => ['filter' => ['from' => '2025-11-01'] + self::OCTOBER, 'partOfIt' => '2026'],
        ];
    }

    /** The tax and the refund are in currencies nothing was sold in: a read that forgets its currency puts them, or the sales, in another's line. */
    #[DataProvider('periodsAsTheReportReadsThem')]
    public function test_with_the_decision_on_every_line_and_card_is_made_of_the_rows_of_its_own_currency(array $filter, string $partOfIt): void
    {
        $this->aStore();
        $this->theDecisionIsOn();
        $sold = $this->delivered(amount: 520.0, paidBy: 'cash_on_delivery', currency: 'SAR', also: [
            'shipping_cost' => 20, 'shipping_responsibility' => 'inhouse_shipping', 'discount_type' => 'coupon_discount', 'discount_amount' => 9,
        ]);
        $this->delivered(amount: 70.0, paidBy: 'cash_on_delivery', currency: 'SAR', also: ['seller_is' => 'seller', 'admin_commission' => 7]);
        $this->taxed(amount: 7.125, currency: 'KWD');
        $this->refunded(orderId: $sold, amount: 2.375, currency: 'BHD');

        $page = $this->page(filter: $filter);

        self::assertSame([
            $partOfIt . ' BD0.000 BD0.000 BD0.000 BD0.000 BD0.000 BD0.000 BD2.375 BD-2.375',
            $partOfIt . ' KD0.000 KD0.000 KD0.000 KD0.000 KD0.000 KD7.125 KD0.000 KD7.125',
            $partOfIt . ' SR509.00 SR7.00 SR20.00 SR0.00 SR9.00 SR0.00 SR0.00 SR527.00',
        ], $this->linesIn($page), 'In house, commission, shipping, courier, discount, tax, refund, and what is left of them.');
        self::assertSame(['BD-2.375', 'KD7.125', 'SR527.00'], $this->cardsIn($page));
    }

    /** @return array<string, array{model: string}> */
    public static function storesThatConvertAndThatDoNot(): array
    {
        return ['one currency' => ['model' => 'single_currency'], 'several, converted from the first' => ['model' => 'multi_currency']];
    }

    /** The table has a line per currency under either reading, so it names the money of each under either. */
    #[DataProvider('storesThatConvertAndThatDoNot')]
    public function test_a_currency_that_only_a_refund_of_the_period_is_in_is_printed_as_that_currency(string $model): void
    {
        $this->aStore(settings: ['currency_model' => $model]);
        $soldBefore = $this->delivered(amount: 20.185, paidBy: 'cash_on_delivery', currency: 'KWD', soldOn: '2026-09-20 12:00:00');
        $this->delivered(amount: 500.0, paidBy: 'cash_on_delivery', currency: 'SAR');
        $this->refunded(orderId: $soldBefore, amount: 7.125, currency: 'KWD');
        $lines = [
            '14 KD0.000 KD0.000 KD0.000 KD0.000 KD0.000 KD0.000 KD7.125 KD-7.125',
            '14 SR500.00 SR0.00 SR0.00 SR0.00 SR0.00 SR0.00 SR0.00 SR500.00',
        ];

        self::assertSame($lines, $this->linesIn($this->page(filter: self::OCTOBER)));

        $this->theDecisionIsOn();
        $perCurrency = $this->page(filter: self::OCTOBER);
        self::assertSame($lines, $this->linesIn($perCurrency));
        self::assertSame(['KD-7.125', 'SR500.00'], $this->cardsIn($perCurrency));
        self::assertSame('KD0.000 KWD SR500.00 SAR ' . translate('payments_Amount'), $this->ringIn($perCurrency));
    }

    /** @return array<string, array{spelling: string, ring: string, cards: list<string>}> how the refund of a riyal order can name its currency */
    public static function spellingsOfARefundsCurrency(): array
    {
        return [
            'in small letters' => ['spelling' => 'sar', 'ring' => 'SR500.00', 'cards' => ['SR493.00']],
            'with a tab after it' => ['spelling' => "SAR\t", 'ring' => 'SR500.00', 'cards' => ['SR493.00']],
            'with an accent, which makes it another code' => [
                'spelling' => 'SÁR', 'ring' => 'SR500.00 SAR SR0.00 SAR', 'cards' => ['SR500.00', 'SR-7.00'],
            ],
            'with a no-break space after it, which does too' => [
                'spelling' => "SAR\u{00A0}", 'ring' => 'SR500.00 SAR SR0.00 SAR', 'cards' => ['SR500.00', 'SR-7.00'],
            ],
        ];
    }

    /** Whatever an engine takes for the same letters: each currency is listed once and each row is read for one of them. */
    #[DataProvider('spellingsOfARefundsCurrency')]
    public function test_with_the_decision_on_an_order_and_its_refund_are_each_in_one_block_whatever_the_spelling(
        string $spelling,
        string $ring,
        array $cards,
    ): void {
        $this->aStore();
        $this->theDecisionIsOn();
        $this->refunded(orderId: $this->delivered(amount: 500.0, paidBy: 'cash_on_delivery', currency: 'SAR'), amount: 7.0, currency: $spelling);

        $page = $this->page();

        self::assertSame($ring . ' ' . translate('payments_Amount'), $this->ringIn($page));
        self::assertSame($cards, $this->cardsIn($page));
    }

    /** @return array<string, array{soldAt: list<float>, refundedAt: float|null}> */
    public static function ratesThatDoNotAgree(): array
    {
        return [
            'of two orders' => ['soldAt' => [1.0, 0.307], 'refundedAt' => null],
            'of two orders, the other way round' => ['soldAt' => [0.307, 1.0], 'refundedAt' => null],
            'of an order and a refund' => ['soldAt' => [1.0], 'refundedAt' => 0.307],
        ];
    }

    /** Neither rate is the rate of their sum, so the total is printed in the money of an order that names none, and not as that currency's. */
    #[DataProvider('ratesThatDoNotAgree')]
    public function test_with_the_decision_on_a_currency_recorded_at_two_rates_is_in_the_stores_own_money(array $soldAt, ?float $refundedAt): void
    {
        $this->aStore();
        $this->theDecisionIsOn();
        $this->delivered(amount: 500.0, paidBy: 'cash_on_delivery', currency: 'SAR');
        foreach ($soldAt as $rate) {
            $dinars = $this->delivered(amount: 150.0 / count($soldAt), paidBy: 'cash_on_delivery', currency: 'KWD', also: ['currency_rate' => $rate]);
        }
        if ($refundedAt !== null) {
            $this->refunded(orderId: $dinars, amount: 7.0, currency: 'KWD', rate: $refundedAt);
        }

        self::assertSame('SR150.00 SAR SR500.00 SAR ' . translate('payments_Amount'), $this->ringIn($this->page()));
    }

    /** One currency has nothing to choose. Of several one is open, and what is counted in the others is in the page and waits to be asked for. */
    public function test_every_currency_has_its_block_and_only_one_is_open(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);
        $this->aStore();
        $this->oneOrderIn('SAR', 'KWD');

        $asItShips = $this->page();
        self::assertSame(1, substr_count($asItShips, '<div class="k-earned-stage__one"'));
        self::assertStringNotContainsString('data-k-of="', $asItShips, 'Nothing to choose, nothing marked and nothing hidden.');
        self::assertStringNotContainsString('data-k-money', $asItShips);

        $this->theDecisionIsOn();
        $perCurrency = $this->page();
        self::assertSame(1, preg_match_all('#<div class="k-earned-stage__one" data-k-of="KWD\|[^"]*" hidden>#', $perCurrency));
        self::assertSame(1, preg_match_all('#<div class="k-earned-stage__one" data-k-of="SAR\|[^"]*">#', $perCurrency), "The store's own is the one that is open.");
        self::assertSame(2, preg_match_all('#<button type="button" value="[A-Z]{3}\|#', $perCurrency));
    }

    /** The ring's total as the page wrote it before it had blocks. */
    private function theTotalAsThePageWroteIt(float $total): string
    {
        return getCurrencySymbol(currencyCode: getCurrencyCode()) . getFormatCurrency(amount: usdToDefaultCurrency(amount: $total));
    }

    /** One legend's amount as the page wrote it before it had blocks. */
    private function anAmountAsThePageWroteIt(float $amount): string
    {
        return setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode());
    }

    /** A period is always named: the one the report opens with is the year of the machine's own clock, and what is sold here is sold on one day. */
    private function page(array $filter = ['date_type' => 'today']): string
    {
        return app(ReportController::class)->admin_earning(new Request($filter))->render();
    }

    /** Everything a reader sees in the ring, in order. */
    private function ringIn(string $page): string
    {
        return $this->textOf('<div ' . $this->partOf($page, from: 'data-k-paid-total>', to: '<div class="k-ribbon"'));
    }

    /** @return list<string> the money beside each way of paying, in the order the page lists them */
    private function legendsIn(string $page): array
    {
        preg_match_all('#<li data-k-slice="\d">.*?</li>#s', $this->partOf($page, from: 'data-k-paid-ways>', to: '</ul>'), $ways);

        return array_map(static function (string $way): string {
            preg_match_all('#<b [^>]*>([^<]*)</b>#', $way, $amounts);

            return implode('', array_map(static fn (string $amount): string => '(' . $amount . ')', $amounts[1]));
        }, $ways[0]);
    }

    /** @return list<string> what each block of the cards says was earned in all */
    private function cardsIn(string $page): array
    {
        preg_match_all('#<b [^>]*data-k-earned[^>]*>([^<]*)</b>#', $page, $cards);

        return $cards[1];
    }

    /** @return list<string> the lines of the table that hold a figure: which part of the period, and its eight amounts */
    private function linesIn(string $page): array
    {
        preg_match_all('#<td[^>]*>\d+</td>\s*((?:<td[^>]*>[^<]*</td>\s*){9})#', $this->partOf($page, from: '<tbody>', to: '</tbody>'), $lines);
        self::assertNotSame([], $lines[1], 'The table no longer holds a line this test can read.');

        return array_values(array_filter(
            array_map($this->textOf(...), $lines[1]),
            static fn (string $line): bool => preg_match('/[A-Z]{2}-?[\d.,]*[1-9]/', $line) === 1,
        ));
    }

    /** The words of a piece of the page, with a space wherever an element or a line ends. */
    private function textOf(string $html): string
    {
        return trim((string) preg_replace('/(?:<[^>]*>|\s)+/', ' ', $html));
    }

    private function partOf(string $page, string $from, string $to): string
    {
        $start = strpos($page, $from);
        self::assertNotFalse($start, "The page no longer holds {$from}, so nothing here is reading the panel.");
        $end = strpos($page, $to, $start);
        self::assertNotFalse($end, "The page no longer holds {$to} after the panel.");

        return substr($page, $start, $end - $start);
    }

    /** @return array{0: list<string>, 1: list<string>} the sums of what was paid, and the reads of the order edits */
    private function readsOfThePanel(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->page();
        $statements = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return [
            array_values(array_filter($statements, static fn (string $sql): bool => preg_match('/^select sum\(.init_order_amount.\)/', $sql) === 1)),
            array_values(array_filter($statements, static fn (string $sql): bool => preg_match('/ from .order_edit_histories. /', $sql) === 1)),
        ];
    }

    private function theDecisionIsOn(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY]);
    }

    /** @param array<string, string|null> $settings what differs from the riyal store; null is a setting the store has no row for */
    private function aStore(array $settings = []): void
    {
        foreach (array_filter(array_replace(self::A_RIYAL_STORE, $settings), static fn (?string $value): bool => $value !== null) as $type => $value) {
            DB::table('business_settings')->insert(['type' => $type, 'value' => $value]);
        }
    }

    private function oneOrderIn(string ...$currencies): void
    {
        foreach ($currencies as $currency) {
            $this->delivered(amount: 100.0, paidBy: 'cash_on_delivery', currency: $currency);
        }
    }

    /** @param array<string, mixed> $also columns of the order a case gives a value of its own */
    private function delivered(float $amount, string $paidBy, ?string $currency = null, string $soldOn = self::TODAY, array $also = []): int
    {
        return DB::table('orders')->insertGetId($also + [
            'order_status' => 'delivered', 'payment_method' => $paidBy, 'seller_id' => 1, 'seller_is' => 'admin', 'order_amount' => $amount, 'init_order_amount' => $amount,
            'currency_code' => $currency, 'currency_rate' => $currency === null ? null : 1, 'created_at' => $soldOn, 'updated_at' => $soldOn,
        ]);
    }

    /** The tax of a sale the platform made itself, paid out to it. */
    private function taxed(float $amount, string $currency): void
    {
        DB::table('order_transactions')->insert([
            'seller_id' => 1, 'seller_is' => 'admin', 'status' => 'disburse', 'tax' => $amount,
            'currency_code' => $currency, 'currency_rate' => 1, 'created_at' => self::TODAY, 'updated_at' => self::TODAY,
        ]);
    }

    /** Money the platform gave back. */
    private function refunded(int $orderId, float $amount, string $currency, float $rate = 1.0): void
    {
        DB::table('refund_transactions')->insert([
            'order_id' => $orderId, 'paid_by' => 'admin', 'payment_status' => 'paid', 'amount' => $amount,
            'currency_code' => $currency, 'currency_rate' => $rate, 'created_at' => self::TODAY, 'updated_at' => self::TODAY,
        ]);
    }

    private function edited(int $orderId, float $dueAmount = 0.0, ?string $dueMethod = null, float $returnAmount = 0.0): void
    {
        DB::table('order_edit_histories')->insert([
            'order_id' => $orderId, 'order_due_amount' => $dueAmount, 'order_due_payment_method' => $dueMethod, 'order_due_payment_status' => $dueMethod === null ? null : 'paid',
            'order_return_amount' => $returnAmount, 'order_return_payment_status' => $returnAmount > 0 ? 'returned' : null,
        ]);
    }

    private function dropTheTables(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createTheTablesThePageReads(): void
    {
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code')->nullable();
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('pending');
            $table->string('payment_method');
            $table->string('order_type')->default('default_type');
            $table->bigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->bigInteger('delivery_man_id')->nullable();
            foreach ([
                'order_amount', 'init_order_amount', 'shipping_cost', 'extra_discount', 'discount_amount', 'admin_commission', 'total_tax_amount',
                'refer_and_earn_discount', 'deliveryman_charge',
            ] as $money) {
                $table->decimal($money, 40, 20)->default(0);
            }
            $table->string('shipping_responsibility')->nullable();
            $table->string('delivery_type')->nullable();
            $table->boolean('is_shipping_free')->default(false);
            $table->string('free_delivery_bearer')->nullable();
            $table->string('coupon_discount_bearer')->default('inhouse');
            $table->string('discount_type')->nullable();
            $table->string('currency_code', 8)->nullable();
            $table->decimal('currency_rate', 20, 8)->nullable();
            $table->timestamps();
        });
        Schema::create('order_edit_histories', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->decimal('order_due_amount', 40, 20)->default(0);
            $table->string('order_due_payment_status')->nullable();
            $table->string('order_due_payment_method')->nullable();
            $table->decimal('order_return_amount', 40, 20)->default(0);
            $table->string('order_return_payment_status')->nullable();
            $table->timestamps();
        });
        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('seller_id');
            $table->string('seller_is')->nullable();
            $table->string('status')->nullable();
            $table->decimal('tax', 40, 20)->default(0);
            $table->string('currency_code', 8)->nullable();
            $table->decimal('currency_rate', 20, 8)->nullable();
            $table->timestamps();
        });
        Schema::create('refund_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payer_id')->nullable();
            $table->string('paid_by')->nullable();
            $table->string('payment_status')->nullable();
            $table->decimal('amount', 40, 20)->default(0);
            $table->string('currency_code', 8)->nullable();
            $table->decimal('currency_rate', 20, 8)->nullable();
            $table->timestamps();
        });
        Schema::create('delivery_men', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('seller_id')->nullable();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->string('added_by')->nullable();
            $table->timestamps();
        });
        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->string('status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
