<?php

namespace Tests\Feature\Storefront;

use App\Services\SellerCenter\Lists\HomeMetrics;
use App\Services\SellerIntelligence\DailyBriefingService;
use App\Services\Vendor\VendorDashboardStatsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/**
 * The dormant path of E-18, statement by statement: with `gcc.seller.revenue_by_currency` off, the four seller-facing revenue figures do
 * exactly the work the base of this change did, in the same order, and answer exactly what it answered.
 *
 * ## How the base figures below were measured
 *
 * Each of the four paths was driven through this very test file with the four changed services reverted to their state at `fbc305f4` (the
 * tip of round 5) -- the test file, the new {@see \App\Services\Marketplace\SellerRevenueCurrency} and the config key stay, because none of
 * them is reached while the switch is off. The statement counts and digests below are what the base issued; the head must match them.
 *
 * Read-only questions about the schema are left out of the digest and counted separately, because they are the only kind of statement a
 * `Schema::hasTable`/`hasColumn` guard can add or move, and they are cache-warming rather than work. The quoting of identifiers is stripped,
 * so one statement reads the same on SQLite and on MySQL.
 *
 * The caches are flushed before every capture, so each path's statements are its own and not whatever the path before it had already warmed.
 *
 * **ONLY SQLITE'S FIGURES ARE RECORDED, AND ON A REAL ENGINE THIS SKIPS RATHER THAN PASSING.** A real engine asks `information_schema` for
 * what SQLite answers from `sqlite_master` and does not ask it the same number of times, so this engine's own counts and digests have to be
 * measured on it and not derived from SQLite's. Round 6 reserved MariaDB for the coordinator's gate, so they were not measured here; a skip
 * with a reason is visible in `--display-skipped`, which the SQLite jobs pass, where a silent pass would be the failure this test exists to
 * prevent. The figures test below is engine-independent and runs everywhere.
 *
 * ## What it does not prove
 *
 * It proves that nothing moved while the switch is off. It says nothing about the switch being on, which is
 * {@see SellerRevenueNamesItsCurrencyTest}'s subject, and it is not a performance claim about the path with the switch on, which issues one
 * grouped query per window in place of each plain sum.
 */
class SellerRevenueDormancyPinTest extends TestCase
{
    use DatabaseTransactions;
    use SellsInSeveralCurrencies;

    private const MONTH_FROM = '2027-03-10 00:00:00';
    private const MONTH_TO = '2027-03-15 00:00:00';

    /**
     * What each path did on the base of this change on SQLite: how many statements it issues that touch the data, the digest of those
     * statements in order, and how many read-only questions it asks about the schema.
     *
     * Measured at `fbc305f4` through this very file with the four changed services reverted; 27 statements and four digests, all four of
     * which the head reproduces exactly.
     *
     * @var array<string, array{statements: int, digest: string, schema: int}>
     */
    private const BASE = [
        /*
         * The dashboard's digest MOVED, once and on purpose, and the old value is kept here so a reader can see what
         * changed rather than take it on trust:
         *
         *   fbc305f4  5a48e1ab4074ec8659399f117d234d15bdbc1bdf9abede2f87e9f675d77705c5
         *   this head ff05413bb957311489c2accc2eb036701b2b1cdc25b550920f953b871061208d
         *
         * `VendorDashboardStatsService` filtered its three order queries on `seller_id` alone, which counted the
         * platform's in-house orders as this seller's, because an in-house order is stored under `seller_id = 1`.
         * Each of those three statements now also carries `and seller_is = ?`. It is still three statements, in the
         * same order, with the same columns and the same three schema questions -- the whole difference is that one
         * predicate, which was verified by reading the statements and not by trusting the digest. The fix and its
         * measurements: `tests/Feature/Security/VendorDashboardCountsOnlyTheSellersOwnOrdersTest`.
         *
         * Nothing about the SWITCH moved. This pin's subject is the dormant path, and the dormant path is still the
         * only thing it measures; what changed is the base it is pinned to.
         */
        'dashboard' => ['statements' => 3, 'digest' => 'ff05413bb957311489c2accc2eb036701b2b1cdc25b550920f953b871061208d', 'schema' => 3],
        'kpis' => ['statements' => 10, 'digest' => '10323887acda8ad5141f88bae94101da092ba19cf6f19f4de2d69bb470cf55a3', 'schema' => 10],
        'trend' => ['statements' => 2, 'digest' => '9d353472408007797bcfee61536cd74014efec6d27cd00d9005d09831bfb1a15', 'schema' => 2],
        // Since 2026-12-26 (F-045) the briefing rounds its sum to the decimals of the store's currencies, so it reads the settings before the counts and not after
        // them, and asks once whether there are currencies and which is the default. Without that one read, in the old order, it is the base's digest. Before: 12, 'b1a5e6ed81cccdb726b9160a8a35657cd5e699a69b94d8c4f6d2ba522ee2c446'.
        'briefing' => ['statements' => 13, 'digest' => '23287761871c3f6e5c8c048c20371bf7bcf7872a69a19f344af2bf51cd755a59', 'schema' => 13],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();

        // A seller of three currencies, which is the state the switch exists for: while it is off, every figure below is the mixed sum the
        // platform prints today, and these are the rows that make it one.
        $this->aDeliveredSale(orderId: 1, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 200, currency: 'AED', on: Carbon::parse('2027-03-13 09:00:00'));
        $this->aDeliveredSale(orderId: 3, amount: 30, currency: 'KWD', on: Carbon::parse('2027-03-13 10:00:00'));
        $this->aDeliveredSale(orderId: 4, amount: 400, currency: null, on: Carbon::parse('2027-03-07 09:00:00'));
        $this->aDeliveredSale(orderId: 5, amount: 90, currency: 'SAR', on: Carbon::parse('2027-03-15 09:00:00'));
    }

    protected function tearDown(): void
    {
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function thePaths(): array
    {
        return [
            'the vendor dashboard\'s revenue card' => ['dashboard'],
            'Seller Home\'s KPI strip' => ['kpis'],
            'Seller Home\'s sales trend' => ['trend'],
            'the daily briefing' => ['briefing'],
        ];
    }

    /**
     * The pin: each path issues the base's statements, in the base's order, and no others.
     */
    #[DataProvider('thePaths')]
    public function test_with_the_switch_off_the_path_does_exactly_the_work_the_base_did(string $path): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('The base statement counts and digests of this engine were not measured: round 6 reserved the real engine for the coordinator\'s gate. Only SQLite\'s are recorded.');
        }

        $base = self::BASE[$path];
        $measured = $this->whatThePathDid($path);

        $this->assertSame($base['statements'], count($measured['work']), $path . ' does the work the base did, and no more');
        $this->assertSame($base['digest'], $measured['digest'], 'every statement of ' . $path . ' that touches the data, in order, is the one the base issued');
        $this->assertSame($base['schema'], $measured['schema'], $path . ' asks the schema the base\'s questions, and no others');
    }

    /**
     * And the figures themselves: with the switch off the three currencies are added into one number under no currency at all, which is
     * today's platform and the thing the switch exists to stop. Recorded rather than fixed, because changing it without the switch would
     * change what every seller of today is shown.
     */
    public function test_with_the_switch_off_the_figures_are_still_the_mixed_sum(): void
    {
        $summary = app(VendorDashboardStatsService::class)->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(['revenue' => 1230.0, 'orders' => 3], $summary, 'a thousand riyals, two hundred dirhams and thirty dinars, printed as 1230');
        $this->assertArrayNotHasKey('currency_code', $summary, 'and no key of the change is added while it is off');

        $kpis = array_column(app(HomeMetrics::class)->kpis(sellerId: self::SELLER, period: '7d'), null, 'key');

        $this->assertSame(1320.0, $kpis['sales']['value'], 'the week\'s riyals plus dirhams plus dinars');
        $this->assertSame(['key', 'value', 'money', 'delta', 'improving'], array_keys($kpis['sales']), 'the KPI carries the base\'s keys and no others');

        $trend = app(HomeMetrics::class)->trend(sellerId: self::SELLER, period: 'today');

        $this->assertSame(['labels', 'current', 'previous'], array_keys($trend), 'the trend carries the base\'s keys and no others');
        $this->assertSame([90.0], $trend['current']);

        $briefing = app(DailyBriefingService::class)->forSeller(sellerId: self::SELLER);

        $this->assertSame(90.0, $briefing['today']['revenue']);
        $this->assertSame(['orders', 'revenue', 'cancelled', 'returned'], array_keys($briefing['today']), 'the briefing\'s day carries the base\'s keys and no others');
    }

    /**
     * A read-only question to the database about its own schema, which is the only kind of statement this change could add while it is off.
     */
    private static function isASchemaQuestion(string $sql): bool
    {
        return preg_match('/sqlite_master|pragma_|information_schema|^\s*show (columns|tables|full columns)/i', $sql) === 1;
    }

    /** The statement with the quoting of its identifiers taken off, so the same statement reads the same on SQLite and on MySQL. */
    private static function plain(string $sql): string
    {
        return str_replace(['"', '`'], '', $sql);
    }

    /** @return array{work: list<string>, digest: string, schema: int} */
    private function whatThePathDid(string $path): array
    {
        Cache::flush();

        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        $this->drive($path);

        $work = array_values(array_map(self::plain(...), array_filter($statements, static fn (string $sql): bool => !self::isASchemaQuestion($sql))));

        return [
            'work' => $work,
            'digest' => hash('sha256', implode("\n", $work)),
            'schema' => count($statements) - count($work),
        ];
    }

    private function drive(string $path): void
    {
        match ($path) {
            'dashboard' => app(VendorDashboardStatsService::class)->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO),
            'kpis' => app(HomeMetrics::class)->kpis(sellerId: self::SELLER, period: '7d'),
            'trend' => app(HomeMetrics::class)->trend(sellerId: self::SELLER, period: 'today'),
            'briefing' => app(DailyBriefingService::class)->forSeller(sellerId: self::SELLER),
        };
    }
}
