<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;

/**
 * The totals above the tables of the nine report SCREENS, read off the page each real route serves.
 *
 * Owner-register decision §3.7 says a labelled total over several currencies is one block per currency and never one converted number. The summary
 * documents, the vendor-sale page and the admin earning page were built to it, and these nine were left: the order report, the order transactions,
 * the expense list and the product report of each panel, and the admin's page of what its vendors earned. Every row of their tables says its own
 * sale's money, and the cards above went on adding riyals to dinars.
 *
 * WHAT IS PINNED, for all nine at once, because a screen left out is how this family stayed open:
 *   1. With the decision OFF, which is how it ships, a period in one currency prints the very same page as with it on, and a period in two prints
 *      the one converted sum it always printed. That the page is the base's byte for byte was measured against the base when this was written; what
 *      stays here is every figure of it, and that nothing is read once per currency.
 *   2. With it ON, each figure is printed once per currency, in that currency, at its own decimals, with a caption naming it -- the recorded
 *      currencies first and the sales that record none last.
 *   3. The big figure in the ring keeps its abbreviation, 1.5K+, in both.
 *   4. The ring and the chart of the vendor's screens are drawn from the sum in both. The platform's screens are drawn in the currency that is open.
 *   5. A period with nothing in it prints zeros, and a seller is never shown another seller's money.
 *
 * The sales are {@see aMarketSells()}: every amount is a multiple of one unit, so the totals can be worked out from that list by hand.
 */
class EveryReportScreenTotalsOneCurrencyAtATimeTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;

    /** The nine screens, by whose panel each is on. */
    private const SCREENS = [
        'the admin order report' => ['admin', '/admin/report/order'],
        'the admin order transactions' => ['admin', '/admin/transaction/order-transaction-list'],
        'the admin expense list' => ['admin', '/admin/transaction/expense-transaction-list'],
        'the admin product report' => ['admin', '/admin/report/all-product'],
        'what the vendors earned' => ['admin', '/admin/report/vendor-earning'],
        'the vendor order report' => ['vendor', '/vendor/report/order-report'],
        'the vendor order transactions' => ['vendor', '/vendor/transaction/order-list'],
        'the vendor expense list' => ['vendor', '/vendor/transaction/expense-list'],
        'the vendor product report' => ['vendor', '/vendor/report/all-product'],
    ];

    /** The four of them that show how the orders were paid. */
    private const SCREENS_WITH_THE_PAYMENTS = [
        'the admin order report',
        'the admin order transactions',
        ...self::SCREENS_WITH_A_RING,
    ];

    /** The two that draw it as a ring, by a script, from hidden elements. The platform's draw it as they print it, a part for each currency. */
    private const SCREENS_WITH_A_RING = [
        'the vendor order report',
        'the vendor order transactions',
    ];

    /** What each shop sells: its own product, because the product report lists nothing else. */
    private const PRODUCT_OF = [self::FIRST_VENDOR => 51, self::SECOND_VENDOR => 52];

    /** One unit of {@see aMarketSells()} in Kuwait, with a third decimal to lose. */
    private const DINARS_A_UNIT = 10.136;

    /** One unit of it in a sale that records no currency: 8 of the base unit, which the operator's riyal makes 30.00 of. */
    private const BASE_UNITS_A_UNIT = 8.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        foreach (self::PRODUCT_OF as $vendor => $product) {
            $this->insertCatalogProduct(id: $product, name: 'Hair tonic ' . $product, price: 3.5);
            DB::table('products')->where('id', $product)
                ->update(['added_by' => 'seller', 'user_id' => $vendor, 'created_at' => now(), 'updated_at' => now()]);
        }
        // What a vendor's wallet holds has no currency to be told apart by, so the ring of the earning page is no part of this.
        DB::table('seller_wallets')->delete();
    }

    /** What the period of each case is sold in, and what the panel prints one unit of it as. */
    public static function periodsInOneCurrency(): array
    {
        return [
            'a platform that converts, whose sales record no currency' => ['multi_currency', self::NOTHING_RECORDED, self::BASE_UNITS_A_UNIT],
            'a riyal platform, whose sales record no currency' => ['single_currency', self::NOTHING_RECORDED, 30.0],
            'a riyal platform, whose sales record riyals' => ['single_currency', self::RIYALS, 30.0],
        ];
    }

    #[DataProvider('periodsInOneCurrency')]
    public function test_a_period_in_one_currency_prints_the_same_page_either_way(string $model, array $money, float $unit): void
    {
        $this->setSetting('currency_model', $model);
        $this->aMarketSells(from: 100, money: $money, unit: $unit);

        foreach (['admin', 'vendor'] as $panel) {
            $this->openThePanel(of: $panel);

            foreach ($this->screensOf(panel: $panel) as $screen => $url) {
                $asToday = $this->servedAt(url: $url);

                $this->assertSame($this->inRiyals()[$screen], $this->printedAboveTheTable($asToday), "{$screen}, with the decision off");
                $this->assertSame([], $this->captionsIn($asToday), "{$screen} names the currency of a page that has one");

                $this->printABlockPerCurrency();
                $this->assertSame($asToday, $this->servedAt(url: $url), "{$screen}: one currency is one block, and one block is the page it was");
                $this->printABlockPerCurrency(on: false);
            }
        }
    }

    /** "Custom date" chosen and the days left empty, or written as no day at all: the report is of this year, and its filter says so. */
    public function test_a_custom_period_without_two_days_is_this_year(): void
    {
        $this->aMarketSells(from: 100, money: self::RIYALS, unit: 30.0);

        foreach (['admin', 'vendor'] as $panel) {
            $this->openThePanel(of: $panel);

            foreach ($this->screensOf(panel: $panel) as $screen => $url) {
                $asked = fn (string $period): string => preg_replace('/(date_type|from|to)(=|%5B)[^"\'\s<]*/', '', $this->servedAt(url: "{$url}?date_type={$period}"));
                $thisYear = $asked('this_year');

                foreach (['', '&from=&to=', '&from=2026-01-05', '&from=yesterdayish&to=soon'] as $days) {
                    $served = $asked("custom_date{$days}");
                    $this->assertSame($this->printedAboveTheTable($thisYear), $this->printedAboveTheTable($served), "{$screen}{$days}");
                    $this->assertMatchesRegularExpression('/value="this_year"\s+selected/', $served, "{$screen}{$days}");
                }
            }
        }
    }

    public function test_while_the_decision_is_off_a_period_in_two_currencies_prints_the_one_sum_it_always_printed(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);
        $this->aPeriodInTwoCurrencies();

        foreach (['admin', 'vendor'] as $panel) {
            $this->openThePanel(of: $panel);

            foreach ($this->screensOf(panel: $panel) as $screen => $url) {
                $html = $this->servedAt(url: $url);

                $this->assertSame($this->theOneSum()[$screen], $this->printedAboveTheTable($html), $screen);
                $this->assertSame([], $this->captionsIn($html), $screen);
            }
        }
    }

    /** What is sold beside the dinars, and what the panel prints one unit of it as: 30 riyals, recorded or not. */
    public static function whatIsSoldBesideTheDinars(): array
    {
        return [
            'a platform that converts, whose other sales record no currency' => ['multi_currency', self::NOTHING_RECORDED, self::BASE_UNITS_A_UNIT],
            'a riyal platform, whose other sales record riyals' => ['single_currency', self::RIYALS, 30.0],
        ];
    }

    #[DataProvider('whatIsSoldBesideTheDinars')]
    public function test_with_the_decision_on_every_total_is_printed_once_for_each_currency_it_holds(string $model, array $money, float $unit): void
    {
        $this->setSetting('currency_model', $model);
        $this->aMarketSells(from: 100, money: $money, unit: $unit);
        $this->aMarketSells(from: 200, money: self::DINARS, unit: self::DINARS_A_UNIT);
        $this->printABlockPerCurrency();

        foreach (['admin', 'vendor'] as $panel) {
            $this->openThePanel(of: $panel);

            foreach ($this->screensOf(panel: $panel) as $screen => $url) {
                $html = $this->servedAt(url: $url);

                [$printed, $captions] = $this->aBlockForEachCurrency()[$screen];
                $this->assertSame($printed, $this->printedAboveTheTable($html), $screen);
                $this->assertSame($captions, $this->captionsIn($html), "{$screen}: a figure whose currency is not named beside it");
            }
        }
    }

    /**
     * The ring is drawn by a script from hidden elements, and by decision it goes on reading the period's sum in the panel's own currency. The copies
     * beside them, abbreviated, are its labels.
     */
    public function test_the_ring_is_drawn_from_the_sum_of_the_period_either_way(): void
    {
        $this->aPeriodInTwoCurrencies();

        foreach (['vendor'] as $panel) {
            $this->openThePanel(of: $panel);

            foreach (array_intersect_key($this->screensOf(panel: $panel), array_flip(self::SCREENS_WITH_A_RING)) as $screen => $url) {
                foreach ([false, true] as $aBlockPerCurrency) {
                    $this->printABlockPerCurrency(on: $aBlockPerCurrency);

                    $this->assertEquals([
                        'cash_payment' => '680.1', 'digital_payment' => '2720.4', 'wallet_payment' => '1564.23',
                        'offline_payment' => '5440.8', 'return_amount' => '136.02',
                        'cash_payment_format' => '680.10', 'digital_payment_format' => '2.7K+', 'wallet_payment_format' => '1.6K+',
                        'offline_payment_format' => '5.4K+', 'return_amount_format' => '136.02',
                    ], $this->ringOf($this->servedAt(url: $url)), $screen . ($aBlockPerCurrency ? ', with the decision on' : ''));
                }
            }
        }
    }

    public function test_a_period_with_nothing_in_it_prints_its_zeros_either_way(): void
    {
        foreach (['admin', 'vendor'] as $panel) {
            $this->openThePanel(of: $panel);

            foreach ($this->screensOf(panel: $panel) as $screen => $url) {
                $asToday = $this->servedAt(url: $url);
                $figures = $this->printedAboveTheTable($asToday);

                // A river without a sale has no arms to name and nobody leads: what the vendors earned and their four wallets stand at zero.
                $printed = $screen === 'what the vendors earned' ? 5 : count($this->inRiyals()[$screen]);
                $this->assertCount($printed, $figures, "{$screen}: a card that disappears is a worse answer than a zero");
                $this->assertSame([], array_diff($figures, ['0.00SAR', 'SAR0.00']), $screen);

                $this->printABlockPerCurrency();
                $this->assertSame($asToday, $this->servedAt(url: $url), $screen);
                $this->printABlockPerCurrency(on: false);
            }
        }
    }

    /** The blocks are found from the query each screen already narrows to its reader, so a block can hold nothing the sum did not. */
    public function test_a_seller_is_never_shown_another_sellers_money(): void
    {
        $this->aPeriodInTwoCurrencies();
        $this->aMarketSells(from: 300, money: ['currency_code' => 'AED', 'currency_rate' => 1], unit: 10.0, vendor: self::SECOND_VENDOR);
        $this->printABlockPerCurrency();

        $dirhams = ['AED1.5K+', '100.00AED', '400.00AED', '230.00AED', '800.00AED', '20.00AED'];
        $figuresOf = [
            self::FIRST_VENDOR => array_map(static fn (array $figuresAndCaptions): array => $figuresAndCaptions[0], $this->aBlockForEachCurrency()),
            self::SECOND_VENDOR => [
                'the vendor order report' => ['3,100.00AED', '1,600.00AED', '1,500.00AED', ...$dirhams],
                'the vendor order transactions' => $dirhams,
                'the vendor expense list' => ['150.00AED', '60.00AED', '90.00AED'],
                'the vendor product report' => ['20.00AED'],
            ],
        ];

        foreach ($figuresOf as $vendor => $figures) {
            $this->openThePanel(of: 'vendor', vendor: $vendor);

            foreach ($this->screensOf(panel: 'vendor') as $screen => $url) {
                $this->assertSame($figures[$screen], $this->printedAboveTheTable($this->servedAt(url: $url)), "{$screen}, read by shop {$vendor}");
            }
        }
    }

    /**
     * The panel's four sums are four statements while the decision is off, over the whole period and told apart by nothing. With it on, the admin's
     * are the same four told apart by currency, however many the period holds. The vendor's screen has them from its app's report too, which is read
     * as it was, so it takes those four beside its own.
     */
    public function test_no_screen_reads_its_period_once_per_currency(): void
    {
        $this->aPeriodInTwoCurrencies();

        foreach (['admin', 'vendor'] as $panel) {
            $this->openThePanel(of: $panel);

            foreach (array_intersect_key($this->screensOf(panel: $panel), array_flip(self::SCREENS_WITH_THE_PAYMENTS)) as $screen => $url) {
                $this->printABlockPerCurrency(on: false);
                $this->assertSame([4, 0], $this->sumsOfFirstPaymentsBehind(url: $url), "{$screen} is read as it always was");

                $this->printABlockPerCurrency();
                $this->assertSame($screen === 'the vendor order report' ? [8, 4] : [4, 4], $this->sumsOfFirstPaymentsBehind(url: $url), $screen);
            }
        }
    }

    private function aPeriodInTwoCurrencies(): void
    {
        $this->aMarketSells(from: 100, money: self::NOTHING_RECORDED, unit: self::BASE_UNITS_A_UNIT);
        $this->aMarketSells(from: 200, money: self::DINARS, unit: self::DINARS_A_UNIT);
    }

    /**
     * What one market sells in the period, in units:
     *
     *      10  paid in cash; the vendor bore 6 of delivery on it and 1 was a referral's discount; 3 more were paid later from the wallet
     *      20  paid from the wallet; the platform bore 5 of delivery on it
     *      40  paid by card; 7 of it a coupon the platform bore; 2 were given back later
     *      80  paid by transfer; 9 of it a coupon the vendor bore
     *     160  not delivered yet
     *
     * So 160 is due, 150 is settled, and 151 were paid. The line of the first sale was discounted by 2.
     *
     * @param array{currency_code: ?string, currency_rate: float|int|null} $money
     */
    private function aMarketSells(int $from, array $money, float $unit, int $vendor = self::FIRST_VENDOR): void
    {
        $soldBy = ['seller_id' => $vendor];
        $line = ['product_id' => self::PRODUCT_OF[$vendor]];
        $freeDelivery = $soldBy + ['is_shipping_free' => 1, 'extra_discount_type' => 'free_shipping_over_order_amount'];
        $withACoupon = $soldBy + ['discount_type' => 'coupon_discount'];

        $this->sell($from + 1, 10 * $unit, $money, $freeDelivery + [
            'refer_and_earn_discount' => $unit, 'coupon_discount_bearer' => 'inhouse',
            'free_delivery_bearer' => 'seller', 'extra_discount' => 6 * $unit,
        ], $line + ['discount' => 2 * $unit]);
        $this->sell($from + 2, 20 * $unit, $money, $freeDelivery + [
            'payment_method' => 'pay_by_wallet', 'free_delivery_bearer' => 'admin', 'extra_discount' => 5 * $unit,
        ], $line);
        $this->sell($from + 3, 40 * $unit, $money, $withACoupon + [
            'payment_method' => 'paypal', 'coupon_code' => 'HOUSE', 'coupon_discount_bearer' => 'inhouse', 'discount_amount' => 7 * $unit,
        ], $line);
        $this->sell($from + 4, 80 * $unit, $money, $withACoupon + [
            'payment_method' => 'offline_payment', 'coupon_code' => 'SHOP', 'coupon_discount_bearer' => 'seller', 'discount_amount' => 9 * $unit,
        ], $line);
        $this->sell($from + 5, 160 * $unit, $money, $soldBy + ['order_status' => 'pending', 'payment_status' => 'unpaid'], $line);

        $this->editTheOrder($from + 1, [
            'order_due_amount' => 3 * $unit, 'order_due_payment_method' => 'wallet', 'order_due_payment_status' => 'paid',
        ]);
        $this->editTheOrder($from + 3, ['order_return_amount' => 2 * $unit, 'order_return_payment_status' => 'returned']);
    }

    /** One market at 30 riyals a unit, whether the platform converted to them or sold in them: every figure of each screen, top to bottom. */
    private function inRiyals(): array
    {
        // total paid, cash, card, wallet, transfer, given back
        $panel = ['SAR4.5K+', '300.00SAR', '1,200.00SAR', '690.00SAR', '2,400.00SAR', '60.00SAR'];
        // what stays; the orders, the delivery and the tax it came from; the commission, the discounts, the refunds and the couriers it went to
        $river = ['5,220.00SAR', '5,340.00SAR', '330.00SAR', '0.00SAR', '0.00SAR', '450.00SAR', '0.00SAR', '0.00SAR'];

        return [
            'the admin order report' => ['9,270.00SAR', '4,800.00SAR', '4,500.00SAR', ...$panel],
            'the admin order transactions' => ['4,530.00SAR', ...array_slice($panel, 1)],
            'the admin expense list' => ['390.00SAR', '150.00SAR', '210.00SAR', '30.00SAR'],
            'the admin product report' => ['60.00SAR'],
            // The river, the one vendor who leads, and the wallets, which hold nothing.
            'what the vendors earned' => [...$river, '5,220.00SAR', 'SAR0.00', '0.00SAR', '0.00SAR', '0.00SAR'],
            'the vendor order report' => ['9,300.00SAR', '4,800.00SAR', '4,500.00SAR', ...$panel],
            'the vendor order transactions' => $panel,
            'the vendor expense list' => ['450.00SAR', '180.00SAR', '270.00SAR'],
            'the vendor product report' => ['60.00SAR'],
        ];
    }

    /** Dinars added to base units and the answer converted to riyals, 18.136 x 3.75 = 68.01 a unit: the figure the decision is about. */
    private function theOneSum(): array
    {
        $panel = ['SAR10.3K+', '680.10SAR', '2,720.40SAR', '1,564.23SAR', '5,440.80SAR', '136.02SAR'];

        return [
            'the admin order report' => ['21,015.09SAR', '10,881.60SAR', '10,201.50SAR', ...$panel],
            'the admin order transactions' => ['10,269.51SAR', ...array_slice($panel, 1)],
            'the admin expense list' => ['884.13SAR', '340.05SAR', '476.07SAR', '68.01SAR'],
            'the admin product report' => ['136.02SAR'],
            // The river of the one sum, the leading vendor's line in each currency as its rows are, and no figure of the wallets beside them: they add
            // the two currencies too, and a balance that does names neither (d:144).
            'what the vendors earned' => [
                '11,833.74SAR', '12,105.78SAR', '748.11SAR', '0.00SAR', '0.00SAR', '1,020.15SAR', '0.00SAR', '0.00SAR', '1,763.664KD', '5,220.00SAR',
            ],
            'the vendor order report' => ['21,083.10SAR', '10,881.60SAR', '10,201.50SAR', ...$panel],
            'the vendor order transactions' => $panel,
            'the vendor expense list' => ['1,020.15SAR', '408.06SAR', '612.09SAR'],
            'the vendor product report' => ['136.02SAR'],
        ];
    }

    /** The same two markets kept apart, dinars first: each screen's figures, and the captions beside the ones that need naming. */
    private function aBlockForEachCurrency(): array
    {
        $panel = [
            'KD1.5K+', 'SAR4.5K+',
            '101.360KD', '300.00SAR',
            '405.440KD', '1,200.00SAR',
            '233.128KD', '690.00SAR',
            '810.880KD', '2,400.00SAR',
            '20.272KD', '60.00SAR',
        ];

        return [
            'the admin order report' => [
                ['3,132.024KD', '1,621.760KD', '1,520.400KD', '9,270.00SAR', '4,800.00SAR', '4,500.00SAR', ...$panel],
                ['KWD', 'SAR'],
            ],
            // The composed screens hold one whole part for each currency, and the switch above them names what is open.
            'the admin order transactions' => [
                [
                    '1,530.536KD', '101.360KD', '405.440KD', '233.128KD', '810.880KD', '20.272KD',
                    '4,530.00SAR', '300.00SAR', '1,200.00SAR', '690.00SAR', '2,400.00SAR', '60.00SAR',
                ],
                ['KWD', 'SAR'],
            ],
            'the admin expense list' => [
                ['131.768KD', '50.680KD', '70.952KD', '10.136KD', '390.00SAR', '150.00SAR', '210.00SAR', '30.00SAR'],
                ['KWD', 'SAR'],
            ],
            'the admin product report' => [['20.272KD', '60.00SAR'], ['KWD', 'SAR']],
            'what the vendors earned' => [
                [
                    '1,763.664KD', '1,804.208KD', '111.496KD', '0.000KD', '0.000KD', '152.040KD', '0.000KD', '0.000KD',
                    '5,220.00SAR', '5,340.00SAR', '330.00SAR', '0.00SAR', '0.00SAR', '450.00SAR', '0.00SAR', '0.00SAR',
                    '1,763.664KD', '5,220.00SAR',
                ],
                ['KWD', 'SAR'],
            ],
            'the vendor order report' => [
                ['3,142.160KD', '1,621.760KD', '1,520.400KD', '9,300.00SAR', '4,800.00SAR', '4,500.00SAR', ...$panel],
                ['KWD', 'SAR', 'KWD', 'SAR'],
            ],
            'the vendor order transactions' => [$panel, ['KWD', 'SAR']],
            'the vendor expense list' => [
                ['152.040KD', '450.00SAR', '60.816KD', '180.00SAR', '91.224KD', '270.00SAR'],
                ['KWD', 'SAR', 'KWD', 'SAR', 'KWD', 'SAR'],
            ],
            'the vendor product report' => [['20.272KD', '60.00SAR'], ['KWD', 'SAR']],
        ];
    }

    /** @return array<string, string> the address of each of the panel's screens, by the screen's name */
    private function screensOf(string $panel): array
    {
        $screens = array_filter(self::SCREENS, static fn (array $screen): bool => $screen[0] === $panel);

        return array_map(static fn (array $screen): string => $screen[1], $screens);
    }

    private function servedAt(string $url): string
    {
        return $this->get($url)->assertOk()->getContent();
    }

    /**
     * Every amount the page prints before its table begins, repeats and all, in the order a reader meets them. The average a chart may carry above it
     * is the chart's own, which goes on reading the sum. An amount always prints its decimals, and asking for them is what keeps the random letters
     * of the page's form token from being read as one.
     */
    private function printedAboveTheTable(string $html): array
    {
        // A composed report of an empty period says so once and lays no empty table beneath it.
        $aboveTheTable = strstr($html, '<table', before_needle: true) ?: (str_contains($html, 'data-k-report>') ? $html : false);
        $this->assertNotFalse($aboveTheTable, 'the page has no table to stop at');
        // What a composed screen draws its line from is given to the script in the money it is printed in, and is no figure of its own.
        $aboveTheTable = preg_replace('/ data-k-report-sky="[^"]*"/', '', $aboveTheTable);
        $aboveTheTable = preg_replace('#<h5>\s*<span>[^<]*:</span>\s*<span>[^<]*</span>\s*</h5>#', '', $aboveTheTable);
        // A currency in letters stands apart from its amount; the figures below are written without that space.
        $aboveTheTable = str_replace("\u{00A0}", '', $aboveTheTable);

        preg_match_all('/(?:SAR|KD|AED)[\d,]+\.\d+(?:K\+|M\+)?|-?[\d,]+\.\d{2,3}(?:SAR|KD|AED)/', $aboveTheTable, $amounts);

        return $amounts[0];
    }

    /** @return list<string> the currencies the page names beside its totals, or the ones its reader opens one at a time */
    private function captionsIn(string $html): array
    {
        preg_match_all('#<(?:div class="fs-12 text-muted"|button type="button" value="[^"]*" aria-pressed="(?:true|false)"|dt)>([A-Z]{3})</#', $html, $captions);

        return $captions[1];
    }

    /** @return array<string, string> what each hidden element the ring is drawn from holds */
    private function ringOf(string $html): array
    {
        $named = '(?:cash|digital|wallet|offline)_payment|return_amount';
        preg_match_all('/id="((?:' . $named . ')(?:_format)?)" data-text="([^"]*)"/', $html, $elements);

        return array_combine($elements[1], $elements[2]);
    }

    /** @return array{int, int} how many statements of the page sum what orders were first paid, and how many of those are told apart by currency */
    private function sumsOfFirstPaymentsBehind(string $url): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->servedAt(url: $url);
        $sums = preg_grep('/sum\(\W?init_order_amount/i', array_column(DB::getQueryLog(), 'query'));
        DB::disableQueryLog();

        return [count($sums), count(preg_grep('/group by\W.*currency_code/i', $sums))];
    }
}
