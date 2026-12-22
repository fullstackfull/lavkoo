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
 * The payment panel of the admin earning page as it ships: the text it has always shown, out of the one read it has always made.
 *
 * Giving the panel a block per currency (owner-register decision §3.7) changed it while the decision was still off. The total in the ring
 * went through `orderMoney()`, which prints every digit where the page abbreviates (SR7.2K+) and follows the store's own symbol position
 * and decimals where the page does not. And the window was read once per currency and added back together, several times the queries for a
 * sum that was only the same figure while every order was in one of the passes.
 *
 * So the page is rendered here by its own controller and its own view, and the two expressions it held before that change are written out
 * below and compared with what it prints. Which passes are added and which are kept apart is
 * {@see TheEarningCardsTotalOneCurrencyAtATimeTest}; this file is about what reaches the screen.
 */
class ThePaymentPanelReadsOnceAndAbbreviatesItsTotalTest extends TestCase
{
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const TABLES = [
        'order_edit_histories', 'refund_transactions', 'order_transactions', 'orders', 'delivery_men', 'products', 'sellers', 'currencies', 'business_settings',
    ];

    private const TODAY = '2026-10-14 10:00:00';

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
                'settings' => ['decimal_point_settings' => null], 'stored' => 65.75, 'ring' => 'SR65.75', 'legend' => '(SR66)',
            ],
            'and two where the store prints three' => [
                'settings' => ['system_default_currency' => '3', 'decimal_point_settings' => '3'], 'stored' => 20.185, 'ring' => 'KD20.19', 'legend' => '(KD20.185)',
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

    public function test_as_it_ships_the_panel_reads_the_window_once_however_many_currencies_it_holds(): void
    {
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
        return [
            'its code is recorded in small letters' => ['code' => 'sar', 'soldOn' => '2020-02-02 09:00:00', 'perCurrency' => 'SR507.00'],
            'its code is recorded between spaces' => ['code' => ' SAR ', 'soldOn' => '2020-02-02 09:00:00', 'perCurrency' => 'SR507.00'],
            'its currency is first sold in more than three years into the period' => [
                'code' => 'KWD', 'soldOn' => '2026-10-01 09:00:00', 'perCurrency' => 'KD7.00 KWD SR500.00 SAR',
            ],
            'its currency is recorded as nothing but a space' => ['code' => ' ', 'soldOn' => '2020-02-02 09:00:00', 'perCurrency' => 'SR500.00 SAR SR7.00 SAR'],
        ];
    }

    #[DataProvider('ordersAPassPerCurrencyCanLose')]
    public function test_every_delivered_order_of_the_window_is_in_the_total_under_either_reading(string $code, string $soldOn, string $perCurrency): void
    {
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

    /** The cards beside the panel: a block keeps its distance from the one below it, and as they ship there is none below. */
    public function test_a_block_of_the_cards_keeps_a_distance_only_from_a_block_below_it(): void
    {
        $this->aStore();
        $this->oneOrderIn('SAR', 'KWD');
        $figures = 'class="coupon__discount d-flex flex-wrap justify-content-around';

        $asItShips = $this->page();
        self::assertSame(1, substr_count($asItShips, $figures . '"'), 'The attribute as it was, to the character.');
        self::assertSame(1, substr_count($asItShips, $figures));

        $this->theDecisionIsOn();
        $perCurrency = $this->page();
        self::assertSame(1, substr_count($perCurrency, $figures . ' mb-4"'));
        self::assertSame(1, substr_count($perCurrency, $figures . '"'));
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

    private function page(array $filter = []): string
    {
        return app(ReportController::class)->admin_earning(new Request($filter))->render();
    }

    /** Everything a reader sees in the ring, in order. */
    private function ringIn(string $page): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strip_tags($this->partOf($page, from: '<div class="total--orders">', to: '<div class="apex-legends">'))));
    }

    /** @return list<string> the money beside each way of paying, in the order the page lists them */
    private function legendsIn(string $page): array
    {
        preg_match_all('/<span>[^<(]*(\([^<]*\))/', $this->partOf($page, from: '<div class="apex-legends">', to: '<table'), $legends);

        return $legends[1];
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

    private function delivered(float $amount, string $paidBy, ?string $currency = null, string $soldOn = self::TODAY): int
    {
        return DB::table('orders')->insertGetId([
            'order_status' => 'delivered', 'payment_method' => $paidBy, 'seller_id' => 1, 'seller_is' => 'admin', 'order_amount' => $amount, 'init_order_amount' => $amount,
            'currency_code' => $currency, 'currency_rate' => $currency === null ? null : 1, 'created_at' => $soldOn, 'updated_at' => $soldOn,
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
