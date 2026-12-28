<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\Vendor\AnalyticsController;
use App\Models\Seller;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Marketplace\SellerMarketTotals;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * `GET api/v3/seller/seller-center/analytics`: the seller analytics screen's `revenue` (K-04.2).
 *
 * This was the last surface of this programme's money rule that nobody had named. Every other seller figure that could span markets had
 * already been dealt with -- the payout screen, the ledger statement, the stock value, the order report, the product report, the daily
 * briefing -- each through {@see SellerMarketTotals}, each withholding the single total the moment a second currency is present. The
 * analytics summary was not: `revenue` was `SUM(value)` over every `order_placed` event of the window whatever currency the order was taken
 * in, so a seller trading in Riyadh and Dubai read one money figure that was riyals plus dirhams, under no currency at all.
 *
 * **It is the DISPLAY half and only that.** The currency is read from `analytics_events.currency`, the one analytics table that has the
 * column, and from the same rows the total itself is read from -- so the split and the total cannot disagree and no retention window
 * applies to one and not the other. The pre-aggregated `revenue` of `analytics_sessions`, `analytics_visitors` and `analytics_campaigns` is
 * accumulated with no currency key at all; giving them one is a migration plus a decision about the rows already written, which is the
 * owner's and is not touched here.
 *
 * Driven through the real route with a real bearer token, because the point of the change is what the SCREEN is given.
 */
class SellerAnalyticsRevenueIsNotAMixedSumTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use RestoresLanguageFiles;

    private const ADDRESS = '/api/v3/seller/seller-center/analytics';

    /** The columns `realEvents()`, the summary query and the per-currency query read. The installation dump owns the real table. */
    private const ANALYTICS_TABLES = ['analytics_events', 'analytics_daily'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildSellerMarketWorld();
        $this->buildAnalyticsTables();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        foreach (self::ANALYTICS_TABLES as $table) {
            Schema::dropIfExists($table);
        }

        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    // ---- the seller of one currency, which is every seller today -----------------------------------------------------

    /** One currency: the figure the screen has always printed, and no refusal keys at all, so the answer's shape does not move. */
    public function test_a_seller_trading_in_one_currency_is_given_the_figure_as_before(): void
    {
        $this->aSale(amount: 100.50, currency: 'SAR');
        $this->aSale(amount: 49.50, currency: 'SAR');

        $summary = $this->theAnalytics()->json('summary');

        $this->assertSame(150.0, (float) $summary['revenue']);
        $this->assertSame(2, $summary['orders']);
        $this->assertArrayNotHasKey('revenue_by_currency', $summary, 'a seller of one currency is answered the keys of before');
        $this->assertArrayNotHasKey('revenue_refused_because', $summary);
    }

    /**
     * A row that records NO currency is read as the store's own money, the same reading `SellerReportService` takes of an order placed
     * before the storefront snapshot: rows that never recorded a currency must not become a currency of their own and withhold a figure
     * that was always right.
     */
    public function test_sales_that_recorded_no_currency_are_the_stores_own_money_and_withhold_nothing(): void
    {
        $this->aSale(amount: 70.0, currency: null);
        $this->aSale(amount: 30.0, currency: 'SAR');

        $summary = $this->theAnalytics()->json('summary');

        $this->assertSame(100.0, (float) $summary['revenue']);
        $this->assertArrayNotHasKey('revenue_refused_because', $summary);
    }

    /**
     * And nor does a row whose currency is not a currency at all. `Analytics::currency()` answers
     * `config('currency_code') ?? getWebConfig(name: 'currency_model')`, and `currency_model` is `single_currency` or `multi_currency`:
     * the currency MODEL and not a code. Every event of an installation that sets no `currency_code` carries that word, so reading it as
     * a currency of its own would withhold the figure of every such store on the day this shipped.
     */
    public function test_a_stored_value_that_is_no_currency_code_is_read_as_the_stores_own_money(): void
    {
        $this->aSale(amount: 60.0, currency: 'multi_currency');
        $this->aSale(amount: 40.0, currency: 'SAR');

        $summary = $this->theAnalytics()->json('summary');

        $this->assertSame(100.0, (float) $summary['revenue'], 'the word that is no currency is the store\'s own money, not a second one');
        $this->assertArrayNotHasKey('revenue_refused_because', $summary);
    }

    /** A shop that sells only in Kuwait: the third decimal of its sales is money, and two orders of 12.831 and 0.335 came to "13.17" (d:146). */
    public function test_a_seller_trading_in_dinars_alone_is_given_the_figure_to_the_fils(): void
    {
        $this->aSale(amount: 12.831, currency: 'KWD');
        $this->aSale(amount: 0.335, currency: 'KWD');

        $summary = $this->theAnalytics()->json('summary');

        $this->assertSame(13.166, $summary['revenue']);
        $this->assertArrayNotHasKey('revenue_refused_because', $summary);
    }

    // ---- two currencies: the sum is refused and each currency keeps its own figure -----------------------------------

    public function test_a_seller_trading_in_two_currencies_is_given_no_single_revenue_figure(): void
    {
        $this->aSale(amount: 100.0, currency: 'SAR');
        $this->aSale(amount: 40.0, currency: 'AED');

        $summary = $this->theAnalytics()->json('summary');

        $this->assertNull($summary['revenue'], '140 would be a hundred riyals plus forty dirhams read as money');
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $summary['revenue_refused_because']);
    }

    /** The refusal is not a blank: each currency's own real figure is given, so the seller is told more and not less. */
    public function test_each_currency_keeps_its_own_real_figure(): void
    {
        $this->aSale(amount: 100.0, currency: 'SAR');
        $this->aSale(amount: 25.5, currency: 'AED');
        $this->aSale(amount: 14.5, currency: 'AED');

        $this->assertSame(
            [
                ['currency_code' => 'AED', 'revenue' => 40.0],
                ['currency_code' => 'SAR', 'revenue' => 100.0],
            ],
            array_map(
                static fn (array $row): array => ['currency_code' => $row['currency_code'], 'revenue' => (float) $row['revenue']],
                (array) $this->theAnalytics()->json('summary.revenue_by_currency'),
            ),
        );
    }

    /** And its own decimals: a cent in riyals, a fils in dinars. */
    public function test_each_currency_keeps_its_own_decimals(): void
    {
        $this->aSale(amount: 100.555, currency: 'SAR');
        $this->aSale(amount: 12.831, currency: 'KWD');
        $this->aSale(amount: 0.335, currency: 'KWD');

        $this->assertSame(
            [['currency_code' => 'KWD', 'revenue' => 13.166], ['currency_code' => 'SAR', 'revenue' => 100.56]],
            $this->theAnalytics()->json('summary.revenue_by_currency'),
        );
    }

    /** The wrong sum appears nowhere in the whole answer, not only not under `revenue`. */
    public function test_the_mixed_sum_appears_nowhere_in_the_answer(): void
    {
        $this->aSale(amount: 100.0, currency: 'SAR');
        $this->aSale(amount: 40.0, currency: 'AED');

        $this->assertStringNotContainsString('140', $this->theAnalytics()->content());
    }

    /**
     * The counts are NOT refused. A sale in Riyadh and a sale in Dubai are two sales, which is the distinction
     * `SellerMarketTotals::counts()` draws: only money is withheld, and withholding a count would hide a figure that is correct.
     */
    public function test_the_counts_are_still_answered_when_the_money_is_refused(): void
    {
        $this->aSale(amount: 100.0, currency: 'SAR');
        $this->aSale(amount: 40.0, currency: 'AED');

        $summary = $this->theAnalytics()->json('summary');

        $this->assertSame(2, $summary['orders']);
        $this->assertSame(2, $summary['sessions']);
        $this->assertNull($summary['revenue']);
    }

    /** Six markets' money in one window is still one refusal and six figures, not a partial sum of the ones that happen to agree. */
    public function test_six_currencies_give_six_figures_and_one_refusal(): void
    {
        foreach (['SAR' => 10.0, 'AED' => 20.0, 'KWD' => 30.0, 'QAR' => 40.0, 'BHD' => 50.0, 'OMR' => 60.0] as $currency => $amount) {
            $this->aSale(amount: $amount, currency: $currency);
        }

        $summary = $this->theAnalytics()->json('summary');

        $this->assertNull($summary['revenue']);
        $this->assertSame(
            ['AED', 'BHD', 'KWD', 'OMR', 'QAR', 'SAR'],
            array_column($summary['revenue_by_currency'], 'currency_code'),
        );
        $this->assertSame(6, $summary['orders']);
    }

    /** An event that is not a sale carries no money here, so a product view in another currency does not withhold the revenue. */
    public function test_a_second_currency_that_sold_nothing_does_not_withhold_the_figure(): void
    {
        $this->aSale(amount: 100.0, currency: 'SAR');
        $this->anEvent(name: AnalyticsEvent::PRODUCT_VIEWED, amount: null, currency: 'AED');

        $summary = $this->theAnalytics()->json('summary');

        $this->assertSame(100.0, (float) $summary['revenue']);
        $this->assertSame(1, $summary['product_views']);
    }

    /** Another seller's sale in another currency is not this seller's: the vendor scope comes first, as it does for every figure here. */
    public function test_another_sellers_currency_does_not_withhold_this_sellers_figure(): void
    {
        $this->aSale(amount: 100.0, currency: 'SAR');
        $this->aSale(amount: 40.0, currency: 'AED', vendorId: self::OTHER_SELLER);

        $summary = $this->theAnalytics()->json('summary');

        $this->assertSame(100.0, (float) $summary['revenue']);
        $this->assertSame(1, $summary['orders']);
    }

    // ---- the same figures on the vendor panel's own page -------------------------------------------------------------

    /**
     * The page read `summary.revenue` alone, so a window of two currencies was a zero on it, in the store's own money, where the app says why there is no
     * figure and gives each. It prints the figure of each now on a line of its own, with the code of its currency.
     *
     * @return iterable<string, array{array<string, float>, list<string>}>
     */
    public static function windowsOfTheVendorPanel(): iterable
    {
        yield 'riyals' => [['SAR' => 1100.555], ['1,100.56 SAR']];
        yield 'dinars' => [['KWD' => 12.831], ['12.831 KWD']];
        yield 'both' => [['SAR' => 1100.555, 'KWD' => 12.831], ['12.831 KWD', '1,100.56 SAR']];
    }

    /**
     * @param array<string, float> $sales
     * @param list<string> $printed one line for each currency, with its code
     */
    #[DataProvider('windowsOfTheVendorPanel')]
    public function test_the_vendor_panel_prints_the_figure_of_each_currency(array $sales, array $printed): void
    {
        foreach ($sales as $currency => $amount) {
            $this->aSale(amount: $amount, currency: $currency);
        }
        config(['analytics.enabled' => false]);
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->actingAs(Seller::findOrFail(self::SELLER), 'seller');

        $page = app(AnalyticsController::class)->index(request())->render();

        $this->assertStringContainsString('<div><b>' . implode('</b><b>', $printed) . '</b><span>' . translate('revenue') . '</span></div>', $page);
    }

    // ---- what the tests build and read -----------------------------------------------------------------------------

    private function theAnalytics(): TestResponse
    {
        $this->flushHeaders();

        return $this->withHeaders(['Authorization' => 'Bearer ' . self::SELLER_TOKEN, 'Accept' => 'application/json'])
            ->json('GET', self::ADDRESS);
    }

    private function aSale(float $amount, ?string $currency, int $vendorId = self::SELLER): void
    {
        $this->anEvent(name: AnalyticsEvent::ORDER_PLACED, amount: $amount, currency: $currency, vendorId: $vendorId);
    }

    private function anEvent(string $name, ?float $amount, ?string $currency, int $vendorId = self::SELLER): void
    {
        $sequence = (int) DB::table('analytics_events')->count() + 1;

        DB::table('analytics_events')->insert([
            'name' => $name,
            'category' => 'commerce',
            'visitor_id' => 'visitor-' . $sequence,
            'session_id' => 'session-' . $sequence,
            'vendor_id' => $vendorId,
            'entity_type' => $name === AnalyticsEvent::ORDER_PLACED ? 'order' : 'product',
            'entity_id' => (string) $sequence,
            'value' => $amount,
            'currency' => $currency,
            'is_bot' => 0,
            'is_internal' => 0,
            'occurred_at' => now()->subDay()->toDateTimeString(),
        ]);
    }

    /**
     * The two analytics tables the report asks for, with the columns it reads. The installation dump owns the real ones and is not in the
     * repository, so this proves the reading and not the live schema -- the same bargain `BuildsSellerMarketWorld` makes for the store.
     */
    private function buildAnalyticsTables(): void
    {
        foreach (self::ANALYTICS_TABLES as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('analytics_events', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 48);
            $table->string('category', 32)->nullable();
            $table->string('visitor_id', 64)->nullable();
            $table->string('session_id', 64)->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->string('entity_type', 24)->nullable();
            $table->string('entity_id', 64)->nullable();
            $table->decimal('value', 24, 4)->nullable();
            $table->string('currency', 16)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->boolean('is_internal')->default(false);
            $table->timestamp('occurred_at')->nullable();
        });

        Schema::create('analytics_daily', static function (Blueprint $table): void {
            $table->id();
            $table->date('date')->nullable();
        });
    }
}
