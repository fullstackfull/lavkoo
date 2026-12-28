<?php

namespace Tests\Feature\PlatformAdmin;

use App\Services\Dashboard\DashboardPeriod;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SeedsPlatformMarketData;

/**
 * The orders and the sales of a period in each market, as lines for the phone of the platform (GCC-20): what the overview counts in a window, seen as it went.
 *
 * Today is Tuesday, 17 November 2026, at noon ({@see SeedsPlatformMarketData}).
 */
class FiguresTest extends PlatformAdminTestCase
{
    use SeedsPlatformMarketData;

    private const URL = self::PREFIX . '/figures';

    private const OVERVIEW = self::PREFIX . '/overview';

    private const SAUDI_COMPANY = 1;

    private const EMIRATES_COMPANY = 2;

    /** A product of each market, so that an order is in it by its line as well as by what it recorded. */
    private const PRODUCT_OF = ['SA' => 1, 'KW' => 7, 'AE' => 15];

    private int $lastOrder = 100;

    private ?string $owner = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    /** @return array<string, array{0: string}> */
    public static function periods(): array
    {
        return [
            'today' => ['?period=today'],
            'this week' => ['?period=this_week'],
            'this month' => ['?period=this_month'],
            'the month, when none is named' => [''],
            'this year, cut to its last days' => ['?period=this_year'],
            'everything, cut to its last days' => ['?period=everything'],
            'days of their own' => ['?period=custom_date&from=2026-10-19&to=2026-11-12'],
            'days of their own, more than are read' => ['?period=custom_date&from=2025-01-01&to=2026-11-14'],
            'no days of their own, which are the days of the overview' => ['?period=custom_date'],
        ];
    }

    #[DataProvider('periods')]
    public function test_what_is_told_of_a_period_is_what_the_overview_counts_in_the_same_days(string $query): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sellInSeveralMarkets();

        $figures = $this->figures($query)->assertOk()->json('data');
        $overview = $this->overview('?' . http_build_query(Arr::only($figures['window'], ['from', 'to'])))->assertOk()->json('data');

        $this->assertSame(Arr::except($overview['window'], 'clamped'), Arr::except($figures['window'], 'clamped'));
        $this->assertSame(Arr::only($overview, ['scope', 'market', 'generated_at', 'freshness']), Arr::only($figures, ['scope', 'market', 'generated_at', 'freshness']));
        $this->assertSame(Arr::only($overview['attribution'], ['orders', 'currency']), $figures['attribution']);
        $this->assertSame(
            array_map($this->countedByTheOverview(...), [...$overview['markets'], $overview['unattributed']]),
            array_map($this->countedHere(...), [...$figures['markets'], $figures['unattributed']]),
        );
        $this->assertGreaterThan(0, $figures['orders']['value'], 'nothing was ordered in the period, so the two would be equal whatever was counted');
        $this->assertSame(array_sum(array_column(array_column($overview['markets'], 'orders'), 'total')), $figures['orders']['value']);
    }

    public function test_a_line_adds_up_to_what_stands_over_it(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sellInSeveralMarkets();
        $figures = $this->figures('?period=this_month')->json('data');

        foreach ([$figures, ...$figures['markets'], $figures['unattributed']] as $told) {
            $this->assertEquals($told['orders']['value'], array_sum($told['orders']['series']));
            $this->assertEquals($told['orders']['before'], array_sum($told['orders']['series_before']));
        }
        foreach (Arr::collapse(array_column($figures['markets'], 'sales')) as $block) {
            $this->assertEqualsWithDelta($block['value'], array_sum($block['series']), 0.0001);
            $this->assertEqualsWithDelta($block['before'], array_sum($block['series_before']), 0.0001);
            $this->assertEquals($block['orders'], array_sum($block['paid_series']));
            $this->assertEqualsWithDelta($block['back'], array_sum($block['back_series']), 0.0001);
        }
    }

    public function test_an_order_of_no_single_market_is_told_apart_and_only_where_every_market_is_asked_for(): void
    {
        $figures = $this->figures('?period=custom_date&from=2026-10-19&to=2026-11-17')->json('data');

        $this->assertSame(['SA' => 5, 'AE' => 1, 'KW' => 3, 'QA' => 0, 'BH' => 0, 'OM' => 0], array_map(static fn (array $market): int => $market['orders']['value'], array_column($figures['markets'], null, 'market')));
        $this->assertSame(4, $figures['unattributed']['orders']['value']);
        $this->assertSame('no_single_market', $figures['unattributed']['reason']);
        $this->assertSame(9, $figures['orders']['value'], 'the orders over the markets are those of the markets, without the ones of no market');

        $saudi = $this->figures('?period=custom_date&from=2026-10-19&to=2026-11-17&market=sa')->json('data');
        $this->assertSame(['SA'], array_column($saudi['markets'], 'market'));
        $this->assertNull($saudi['unattributed']);
        $this->assertSame(5, $saudi['orders']['value']);
    }

    public function test_an_admin_of_some_markets_is_told_of_those_alone(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sellInSeveralMarkets();
        $token = $this->mintToken($this->platformAdmin(countries: ['KW', 'AE']));

        $answer = $this->figures('?period=custom_date&from=2026-10-01&to=2026-11-17', $token)->assertOk();
        $figures = $answer->json('data');

        $this->assertSame(['restricted', ['AE', 'KW']], [$figures['scope'], array_column($figures['markets'], 'market')]);
        $this->assertNull($figures['unattributed'], 'an order of no single market may be one of a market this admin may not see');
        $this->assertSame([2, 6], array_map(static fn (array $market): int => $market['orders']['value'], $figures['markets']));
        $this->assertSame(8, $figures['orders']['value']);
        $this->assertStringNotContainsString('SAR', $answer->getContent());
        $this->assertSame($this->saying($this->overview('?market=SA', $token)), $this->saying($this->figures('?market=SA', $token)->assertForbidden()));
    }

    public function test_who_may_not_read_the_overview_is_refused_here_as_there(): void
    {
        $token = $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode(['markets', 'alerts', 'reports'])]));

        $refusal = $this->figures(token: $token)->assertForbidden();

        $this->assertSame('capability_not_allowed', $refusal->json('errors.0.code'));
        $this->assertSame($this->saying($this->overview(token: $token)), $this->saying($refusal));
        $this->getJson(self::URL)->assertUnauthorized()->assertExactJson($this->uniformRefusal());
    }

    public function test_money_of_another_company_or_another_currency_stands_in_a_block_of_its_own(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sell(at: '2026-11-16 10:00:00', market: 'SA', currency: 'SAR', amount: '100.00');
        $this->sell(at: '2026-11-15 10:00:00', market: 'SA', currency: 'SAR', amount: '20.00');
        $this->sell(at: '2026-11-16 10:00:00', market: 'SA', currency: 'SAR', amount: '3.00', company: self::EMIRATES_COMPANY);
        $this->sell(at: '2026-11-16 10:00:00', market: 'SA', currency: 'SAR', amount: '5.00', company: null);
        $this->sell(at: '2026-11-16 10:00:00', market: 'SA', currency: 'KWD', amount: '4.500');

        $this->assertSame([
            ['KWD', 1, 'Lavkoo Trading Company', 1, '4.500KWD'],
            ['SAR', null, null, 1, '5.00SAR'],
            ['SAR', 1, 'Lavkoo Trading Company', 2, '120.00SAR'],
            ['SAR', 2, 'Lavkoo Emirates', 1, '3.00SAR'],
        ], array_map(static fn (array $block): array => [$block['currency'], $block['legal_entity_id'], $block['legal_entity'], $block['orders'], $block['text']], $this->salesOf(market: 'SA')));
        $this->assertSame([], $this->salesOf(market: 'KW'), 'a market that sold nothing has no block rather than a zero in some currency');
    }

    public function test_an_order_whose_money_cannot_be_read_is_counted_and_has_no_amount(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sell(at: '2026-11-16 10:00:00', market: 'AE', currency: 'AED', amount: '10.00');
        $this->sell(at: '2026-11-16 11:00:00', market: 'AE', currency: 'AED', amount: '10.00', rate: '3.75');
        $this->sell(at: '2026-11-16 12:00:00', market: 'AE', currency: null, amount: '10.00');

        $emirates = $this->marketOf(code: 'AE');

        $this->assertSame([1, '10.00AED'], [$emirates['sales'][0]['orders'], $emirates['sales'][0]['text']]);
        $this->assertSame(['orders' => 2, 'reason' => 'order_currency_not_recorded'], $emirates['unpriced']);
    }

    public function test_while_no_order_records_its_currency_no_sale_is_told_and_the_answer_says_why(): void
    {
        $figures = $this->figures()->assertOk()->json('data');

        foreach ([...$figures['markets'], $figures['unattributed']] as $told) {
            $this->assertSame([null, null], [$told['sales'], $told['unpriced']]);
        }
        $this->assertSame(['per_order' => false, 'reason' => 'order_currency_not_recorded'], $figures['attribution']['currency']);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function periodsLongerThanAreRead(): array
    {
        return [
            'this year' => ['this_year', '?period=this_year'],
            'everything' => ['everything', '?period=everything'],
            'days of their own' => ['custom_date', '?period=custom_date&from=2020-01-01&to=2026-11-17'],
        ];
    }

    #[DataProvider('periodsLongerThanAreRead')]
    public function test_a_period_longer_than_the_overview_reads_is_cut_at_its_old_end_and_says_so(string $type, string $query): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sell(at: '2026-08-17 23:59:59', market: 'AE', currency: 'AED', amount: '1000.00');
        $this->sell(at: '2026-08-18 00:00:00', market: 'AE', currency: 'AED', amount: '5.00');

        $figures = $this->figures($query)->json('data');

        $this->assertSame(['from' => '2026-08-18', 'to' => '2026-11-17', 'days' => 92, 'clamped' => true, 'timezone' => date_default_timezone_get()], $figures['window']);
        $this->assertSame([$type, 'month', ['August', 'September', 'October', 'November']], [$figures['period']['type'], $figures['period']['bucket'], $figures['period']['marks']]);
        $this->assertSame('18 August – 17 November 2026', $figures['period']['words']);
        $this->assertSame('5.00AED', $figures['markets'][1]['sales'][0]['text']);
    }

    public function test_everything_there_is_is_held_against_nothing(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sell(at: '2026-11-16 10:00:00', market: 'SA', currency: 'SAR', amount: '10.00');

        $figures = $this->figures('?period=everything')->json('data');
        $block = $figures['markets'][0]['sales'][0];

        $this->assertSame([null, null, null, null], [$figures['period']['before'], $figures['period']['before_labels'], $figures['period']['before_marks'], $figures['period']['before_long_labels']]);
        $this->assertSame([null, null, []], [$figures['orders']['before'], $figures['orders']['change'], $figures['orders']['series_before']]);
        $this->assertSame([null, null, null, null, []], [$block['before'], $block['before_text'], $block['change'], $block['average_before'], $block['series_before']]);
    }

    public function test_a_period_that_still_runs_is_held_against_as_much_of_the_one_before_it(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        foreach (['2026-09-30 23:59:59' => '1.00', '2026-10-01 00:00:00' => '10.00', '2026-10-17 12:00:00' => '20.00', '2026-10-17 12:00:01' => '400.00', '2026-11-02 09:00:00' => '60.00'] as $at => $amount) {
            $this->sell(at: $at, market: 'QA', currency: 'SAR', amount: $amount);
        }

        $figures = $this->figures('?period=this_month&market=QA')->json('data');
        $block = $figures['markets'][0]['sales'][0];

        $this->assertSame(['1 – 17 November 2026', '1 – 17 October 2026'], [$figures['period']['words'], $figures['period']['before']]);
        $this->assertSame(['60.00SAR', '30.00SAR'], [$block['text'], $block['before_text']]);
        $this->assertEquals(100, $block['change']);
        $this->assertEquals([10, ...array_fill(0, 15, 0), 20], $block['series_before']);
        $this->assertEquals([1, ...array_fill(0, 15, 0), 1], $block['paid_series_before']);
    }

    public function test_a_currency_that_sold_only_in_the_period_before_stands_there_with_a_zero(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sell(at: '2026-10-05 10:00:00', market: 'QA', currency: 'KWD', amount: '8.250');
        $this->sell(at: '2026-11-05 10:00:00', market: 'QA', currency: 'SAR', amount: '10.00');

        [$dinars, $riyals] = $this->salesOf(market: 'QA');

        $this->assertSame(['KWD', 'Lavkoo Trading Company', 0, '0.000KWD', '8.250KWD', null], [$dinars['currency'], $dinars['legal_entity'], $dinars['orders'], $dinars['text'], $dinars['before_text'], $dinars['average']]);
        $this->assertEquals([-100, 8.25], [$dinars['change'], $dinars['average_before']]);
        $this->assertSame(['SAR', '10.00SAR', null], [$riyals['currency'], $riyals['text'], $riyals['change']]);
    }

    public function test_the_orders_of_a_market_are_held_against_the_orders_of_the_same_market(): void
    {
        foreach ([['2026-10-05 10:00:00', 'QA', 3], ['2026-11-05 10:00:00', 'QA', 6], ['2026-10-06 10:00:00', 'BH', 2]] as [$at, $market, $orders]) {
            $this->product(id: $orders + 900, country: $market, stock: 9);
            for ($placed = 0; $placed < $orders; $placed++) {
                $this->order(id: ++$this->lastOrder, status: 'pending', at: $at, products: [$orders + 900]);
            }
        }

        $markets = array_column($this->figures('?period=this_month')->json('data.markets'), 'orders', 'market');

        $this->assertEquals([6, 3, 100], [$markets['QA']['value'], $markets['QA']['before'], $markets['QA']['change']]);
        $this->assertEquals([0, 2, -100], [$markets['BH']['value'], $markets['BH']['before'], $markets['BH']['change']]);
        $this->assertEquals(3, $markets['QA']['series_before'][4]);
    }

    public function test_a_day_that_has_not_come_is_null_and_a_day_without_an_order_is_a_zero(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sell(at: '2026-11-02 09:00:00', market: 'BH', currency: 'SAR', amount: '60.00');

        $figures = $this->figures('?period=this_month&market=BH')->json('data');
        $block = $figures['markets'][0]['sales'][0];
        $toCome = array_fill(0, 13, null);

        $this->assertCount(30, $figures['period']['labels']);
        $this->assertEquals([0, 60, ...array_fill(0, 15, 0), ...$toCome], $block['series']);
        $this->assertEquals([0, 1, ...array_fill(0, 15, 0), ...$toCome], $block['paid_series']);
        foreach ([$figures['orders'], $figures['markets'][0]['orders']] as $orders) {
            $this->assertSame($toCome, array_slice($orders['series'], 17));
            $this->assertNotContains(null, array_slice($orders['series'], 0, 17));
        }
    }

    public function test_a_block_says_how_many_orders_it_is_of_and_what_did_not_stay_sold(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        foreach ([['2026-11-02', '100.00', 'delivered'], ['2026-11-03', '50.00', 'returned'], ['2026-11-03', '30.00', 'canceled'], ['2026-11-04', '20.00', 'failed'], ['2026-10-02', '40.00', 'returned'], ['2026-10-03', '10.00', 'pending']] as [$day, $amount, $status]) {
            $this->sell(at: "{$day} 10:00:00", market: 'OM', currency: 'SAR', amount: $amount, status: $status);
        }
        $this->sell(at: '2026-11-05 10:00:00', market: 'OM', currency: 'KWD', amount: '7.125', status: 'canceled');

        [$dinars, $riyals] = $this->salesOf(market: 'OM');

        $this->assertEquals([4, 200, 50, 25, 100, 40], [$riyals['paid'], $riyals['value'], $riyals['average'], $riyals['average_before'], $riyals['back'], $riyals['back_before']]);
        $this->assertSame(['50.00SAR', '100.00SAR'], [$riyals['average_text'], $riyals['back_text']]);
        $this->assertEquals([0, 0, 80, 20], array_slice($riyals['back_series'], 0, 4));
        $this->assertEquals([0, 40, 0], array_slice($riyals['back_series_before'], 0, 3));
        $this->assertEquals([0, 1, 2, 1], array_slice($riyals['paid_series'], 0, 4));
        $this->assertSame(['7.125KWD', '7.125KWD', 1], [$dinars['text'], $dinars['back_text'], $dinars['paid']], 'the overview counts a cancelled order among the sales, so it is told there and here');
    }

    public function test_an_amount_in_a_currency_the_platform_does_not_keep_is_written_with_its_code(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sell(at: '2026-11-16 10:00:00', market: 'OM', currency: 'OMR', amount: '1234.500');

        $written = static fn (array $block): array => Arr::only($block, ['text', 'short', 'before_text', 'average_text', 'back_text']);

        $this->assertSame(['text' => '1,234.500 OMR', 'short' => '1,234.500 OMR', 'before_text' => '0.000 OMR', 'average_text' => '1,234.500 OMR', 'back_text' => '0.000 OMR'], $written($this->salesOf(market: 'OM')[0]));
        $this->assertNull($this->salesOf(market: 'OM', period: 'everything')[0]['before_text']);
    }

    public function test_the_period_is_named_in_the_language_the_phone_asks_for(): void
    {
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([
            ['id' => 1, 'name' => 'english', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true],
            ['id' => 2, 'name' => 'arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => false],
        ])]);
        $periodIn = fn (string $language): array => $this->getJson(self::URL . '?period=custom_date&from=2026-11-15&to=2026-11-17', $this->bearer($this->ownersToken()) + ['Accept-Language' => $language])
            ->assertOk()->json('data.period');

        [$english, $arabic] = [$periodIn('en'), $periodIn('ar-KW')];

        $this->assertSame(['15 – 17 November 2026', 'Sunday 15 November'], [$english['words'], $english['long_labels'][0]]);
        $this->assertSame(['15 – 17 نوفمبر 2026', 'الأحد 15 نوفمبر'], [$arabic['words'], $arabic['long_labels'][0]]);
    }

    public function test_a_period_nobody_offers_is_refused_and_told_which_ones_there_are(): void
    {
        $this->assertSame(['this_month', 'this_month', 'today'], array_map(fn (string $query): string => $this->figures($query)->json('data.period.type'), ['', '?period=', '?period=today']));

        foreach (['?period=yesterday', '?period=THIS_MONTH', '?period[]=today'] as $query) {
            $refusal = $this->figures($query)->assertUnprocessable()->json('errors.0');

            $this->assertSame(['invalid_field', 'period', DashboardPeriod::TYPES], [$refusal['code'], $refusal['field'], $refusal['allowed']]);
        }
    }

    public function test_days_that_cannot_be_read_are_refused_as_the_overview_refuses_them(): void
    {
        foreach (['from=2026-13-01', 'from=2026-11-10&to=2026-11-01', 'to=tomorrow'] as $days) {
            $refusal = $this->figures("?period=custom_date&{$days}")->assertUnprocessable();

            $this->assertSame('invalid_window', $refusal->json('errors.0.code'));
            $this->assertSame($this->saying($this->overview("?{$days}")), $this->saying($refusal));
        }

        $this->assertSame('2026-11-17', $this->figures('?period=today&from=2026-11-01&to=2026-11-02')->json('data.window.from'), 'a named period has days of its own');
    }

    public function test_the_statements_do_not_grow_with_the_days_the_markets_or_the_orders(): void
    {
        $this->recordWhatOrdersAreSoldIn();
        $this->sell(at: '2026-11-17 09:00:00', market: 'SA', currency: 'SAR', amount: '1.00');
        $this->sell(at: '2026-11-17 09:00:00', market: 'SA', currency: 'KWD', amount: '1.00');
        $this->figures()->assertOk();
        $ofOneDay = $this->statementsFor('?period=today&market=SA');

        foreach (['SA', 'KW', 'AE'] as $market) {
            foreach (range(1, 16) as $day) {
                $this->sell(at: sprintf('2026-11-%02d 09:00:00', $day), market: $market, currency: $day % 2 === 0 ? 'SAR' : 'KWD', amount: '1.00', company: $day % 3 === 0 ? self::EMIRATES_COMPANY : self::SAUDI_COMPANY);
            }
        }
        $ofAMonth = $this->statementsFor('?period=this_month');

        $this->assertSame(count($ofOneDay), count($ofAMonth), implode("\n", $ofAMonth));
        $this->assertCount(4, $this->readingOrders($ofAMonth), 'the orders and the sales, now and before');
        $this->assertCount(2, $this->readingOrders($this->statementsFor('?period=everything')), 'there is nothing before everything');
    }

    public function test_the_trail_names_the_period_that_was_asked_for(): void
    {
        $this->figures('?period=this_week&market=KW')->assertOk();

        $line = DB::table('platform_admin_audit_logs')->where('action', 'figures.view')->sole();

        $this->assertSame('KW', $line->market);
        $this->assertEqualsCanonicalizing(['market' => 'KW', 'period' => 'this_week'], json_decode($line->context, true)['params']);
    }

    /** @return array<string, mixed> */
    private function marketOf(string $code, string $period = 'this_month'): array
    {
        return array_column($this->figures("?period={$period}")->assertOk()->json('data.markets'), null, 'market')[$code];
    }

    /** @return list<array<string, mixed>> */
    private function salesOf(string $market, string $period = 'this_month'): array
    {
        return $this->marketOf(code: $market, period: $period)['sales'];
    }

    /** @return list<string> what an answer asks the database, without the questions about its schema and what the trail writes */
    private function statementsFor(string $query): array
    {
        return $this->withoutAuditTrail($this->withoutSchemaChecks($this->statementsRunBy(fn (): TestResponse => $this->figures($query)->assertOk())));
    }

    /**
     * @param list<string> $statements
     *
     * @return list<string>
     */
    private function readingOrders(array $statements): array
    {
        return array_values(array_filter($statements, static fn (string $statement): bool => preg_match('/from [`"]orders[`"]/', $statement) === 1));
    }

    private function figures(string $query = '', ?string $token = null): TestResponse
    {
        return $this->getJson(self::URL . $query, $this->bearer($token ?? $this->ownersToken()));
    }

    private function overview(string $query = '', ?string $token = null): TestResponse
    {
        return $this->getJson(self::OVERVIEW . $query, $this->bearer($token ?? $this->ownersToken()));
    }

    private function ownersToken(): string
    {
        return $this->owner ??= $this->mintToken($this->platformAdmin());
    }

    /** @return array<string, mixed> */
    private function countedByTheOverview(array $told): array
    {
        return [
            ...Arr::only($told, ['market', 'storefront_currency', 'active', 'reason']),
            'orders' => $told['orders']['total'],
            'sales' => array_map(static fn (array $row): array => [...$row, 'gross' => (float) $row['gross']], $told['sales']['by_currency']),
            'unpriced' => $told['sales']['unpriced'],
        ];
    }

    /** What sold in the period before and not in this one stands here with a zero, and the overview does not name it. */
    private function countedHere(array $told): array
    {
        return [
            ...Arr::only($told, ['market', 'storefront_currency', 'active', 'reason']),
            'orders' => $told['orders']['value'],
            'sales' => array_values(array_map(
                static fn (array $block): array => [...Arr::only($block, ['currency', 'legal_entity_id', 'legal_entity', 'orders']), 'gross' => (float) $block['value']],
                array_filter($told['sales'], static fn (array $block): bool => $block['orders'] > 0),
            )),
            'unpriced' => $told['unpriced'],
        ];
    }

    /** The columns an order records its market, its money and its company in, from their own migrations, and the two companies there are. */
    private function recordWhatOrdersAreSoldIn(): void
    {
        foreach (['2026_11_26_100000_add_storefront_snapshot_to_orders_table', '2026_11_27_100100_add_legal_entity_to_orders_table', '2026_11_27_100000_create_legal_entities_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        DB::table('legal_entities')->insert([
            ['id' => self::SAUDI_COMPANY, 'country' => 'SA', 'legal_name' => 'Lavkoo Trading Company', 'status' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => self::EMIRATES_COMPANY, 'country' => 'AE', 'legal_name' => 'Lavkoo Emirates', 'status' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('currencies')->insert(array_map(static fn (string $code): array => ['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => '1', 'status' => 1], ['SAR', 'AED', 'KWD']));
        DB::table('business_settings')->insert([['type' => 'currency_model', 'value' => 'single_currency'], ['type' => 'system_default_currency', 'value' => (string) DB::table('currencies')->where('code', 'SAR')->value('id')]]);
        Cache::flush();
    }

    private function sell(string $at, ?string $market, ?string $currency, string $amount, ?int $company = self::SAUDI_COMPANY, string $status = 'delivered', string $rate = '1'): void
    {
        $this->order(id: ++$this->lastOrder, status: $status, at: $at, products: [self::PRODUCT_OF[$market] ?? 9999]);
        DB::table('orders')->where('id', $this->lastOrder)->update([
            'order_amount' => $amount,
            'storefront_country' => $market,
            'currency_code' => $currency,
            'currency_rate' => $currency === null ? null : $rate,
            'legal_entity_id' => $company,
        ]);
    }

    /** Sales at the edges of every period, in two currencies of one market, of two companies, of no market, and in money that cannot be read. */
    private function sellInSeveralMarkets(): void
    {
        $this->sell(at: '2026-11-17 08:15:00', market: 'SA', currency: 'SAR', amount: '100.10');
        $this->sell(at: '2026-11-17 11:59:59', market: 'SA', currency: 'SAR', amount: '20.20', status: 'pending');
        $this->sell(at: '2026-11-16 00:00:00', market: 'SA', currency: 'SAR', amount: '0.03', company: self::EMIRATES_COMPANY);
        $this->sell(at: '2026-11-15 23:59:59', market: 'SA', currency: 'KWD', amount: '7.125');
        $this->sell(at: '2026-11-12 23:59:59', market: 'SA', currency: 'SAR', amount: '33.33', status: 'returned');
        $this->sell(at: '2026-11-13 00:00:00', market: 'SA', currency: 'SAR', amount: '44.44', rate: '3.75');
        $this->sell(at: '2026-11-01 00:00:00', market: 'KW', currency: 'KWD', amount: '12.500', company: null);
        $this->sell(at: '2026-10-31 23:59:59', market: 'KW', currency: 'KWD', amount: '99.999', company: null);
        $this->sell(at: '2026-10-10 10:00:00', market: 'AE', currency: 'AED', amount: '70.00', company: self::EMIRATES_COMPANY);
        $this->sell(at: '2026-08-18 00:00:00', market: 'AE', currency: 'AED', amount: '5.00', company: self::EMIRATES_COMPANY);
        $this->sell(at: '2026-08-17 23:59:59', market: 'AE', currency: 'AED', amount: '1000.00', company: self::EMIRATES_COMPANY);
        $this->sell(at: '2026-11-14 10:00:00', market: null, currency: 'SAR', amount: '500.00');
        $this->sell(at: '2026-11-17 10:00:00', market: 'KW', currency: null, amount: '64.00');
    }
}
