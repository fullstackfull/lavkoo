<?php

namespace Tests\Feature\Reports;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use App\Models\PaymentRequest;
use App\Services\Reports\WalletBonusReport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsLedgerWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * `admin/transaction/wallet-bonus` stood in the menu of the reports with five rows somebody had typed into the page -- $ 687.93 on 15 May 2020 -- and
 * filters nobody read. It lists what the ledger says the platform added to its customers' top-ups, and says so when that is nothing.
 */
final class TheReportOfWalletBonusesListsWhatWasGivenTest extends TestCase
{
    use BuildsLedgerWorld;
    use RestoresLanguageFiles;
    use TeachesSqliteTheStringFunctionsOfMysql;
    use ProvesMarketAccounts;

    private const SAUDI_CUSTOMER = 1;

    private const KUWAITI_CUSTOMER = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->teachSqliteTheStringFunctionsOfMysql();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->ledgerWorldTables[] = 'storages';
        $this->buildLedgerWorld();
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('l_name')->nullable();
            $table->string('phone')->nullable();
        });
        (require database_path('migrations/2024_05_30_101603_create_storages_table.php'))->up();
        foreach (['decimal_point_settings' => 2, 'currency_symbol_position' => 'left', 'pagination_limit' => 25] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => json_encode($value)]);
        }
        Cache::flush();
        $this->ledgerCustomer(id: self::SAUDI_CUSTOMER, wallet: 0.0);
        $this->ledgerCustomer(id: self::KUWAITI_CUSTOMER, wallet: 0.0);
        DB::table('users')->where('id', self::SAUDI_CUSTOMER)->update(['f_name' => 'Sara', 'l_name' => 'Amer']);
        DB::table('users')->where('id', self::KUWAITI_CUSTOMER)->update(['f_name' => 'Badr', 'l_name' => 'Nasser']);
        $this->switchMarketsOn(currency: true);
        Event::fake(['App\Events\*']);
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin');
    }

    protected function tearDown(): void
    {
        $this->dropLedgerWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_shop_that_gave_no_bonus_is_told_so_and_shown_no_figure(): void
    {
        $page = $this->get(route('admin.transaction.wallet-bonus'))->assertOk();

        $page->assertSee(translate('no_wallet_bonus_was_given_in_this_period'));
        $page->assertDontSee('687.93');
        $this->assertSame(0, $page->viewData('bonuses')->total());
    }

    /** Through the hook every gateway calls once the money is taken, under a rule that adds a tenth. */
    public function test_the_bonus_a_rule_gave_with_a_top_up_is_the_figure_of_the_report(): void
    {
        DB::table('add_fund_bonus_categories')->insert([
            'title' => 'Tenth', 'bonus_type' => 'percentage', 'bonus_amount' => 10, 'min_add_money_amount' => 50, 'max_bonus_amount' => 1000,
            'start_date_time' => now()->subDay(), 'end_date_time' => now()->addDay(), 'is_active' => 1,
        ]);
        $this->ledgerPayment(id: '5b1c1c9a-0000-4000-8000-000000000001', additionalData: ['payment_mode' => 'web', 'storefront' => 'SA']);
        DB::table('payment_requests')->update(['payment_amount' => 200, 'payment_method' => 'my_fatoorah']);
        add_fund_to_wallet_success(PaymentRequest::query()->sole());

        $page = $this->get(route('admin.transaction.wallet-bonus'))->assertOk();

        $page->assertSee("SAR\u{00A0}20.00")->assertSee("SAR\u{00A0}200.00")->assertSee('Sara Amer');
        $this->assertSame([20.0], array_column($page->viewData('totals'), 'bonus'));
    }

    public function test_a_movement_that_carries_no_bonus_is_not_in_it(): void
    {
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 0);

        $this->assertSame([], $this->listed());
    }

    /** @param list<string> $expected */
    #[DataProvider('whatIsAskedFor')]
    public function test_each_filter_leaves_the_rows_it_names(array $asked, array $expected): void
    {
        $this->travelTo('2026-06-17 12:00:00');
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 10, name: 'today in riyals');
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 11, name: 'in January', at: '2026-01-05 10:00:00', method: 'moyasar');
        $this->aTopUp(customer: self::KUWAITI_CUSTOMER, bonus: 1.25, name: 'in Kuwait', at: '2026-06-02 23:59:00', country: 'KW', currency: 'KWD');
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 9, name: 'last year', at: '2025-12-31 23:00:00');

        $this->assertSame($expected, $this->listed($asked));
    }

    /** @return array<string, array{array<string, mixed>, list<string>}> */
    public static function whatIsAskedFor(): array
    {
        return [
            'nothing: this year' => [[], ['today in riyals', 'in Kuwait', 'in January']],
            'today' => [['date_type' => 'today'], ['today in riyals']],
            'this month' => [['date_type' => 'this_month'], ['today in riyals', 'in Kuwait']],
            'two days' => [['date_type' => 'custom_date', 'from' => '2026-01-05', 'to' => '2026-06-02'], ['in Kuwait', 'in January']],
            'from a day on' => [['date_type' => 'custom_date', 'from' => '2026-06-03'], ['today in riyals']],
            'a day nobody can read' => [['date_type' => 'custom_date', 'from' => 'soon', 'to' => ['x']], ['today in riyals', 'in Kuwait', 'in January', 'last year']],
            'Kuwait' => [['country' => 'KW'], ['in Kuwait']],
            'Saudi Arabia, whose rows also name none' => [['country' => 'SA'], ['today in riyals', 'in January']],
            'a customer' => [['customer_id' => '2'], ['in Kuwait']],
            'a payment method' => [['payment_method' => 'moyasar'], ['in January']],
            'a name' => [['search' => 'Badr N'], ['in Kuwait']],
            'a transaction' => [['search' => 'January'], ['in January']],
            'two of them together' => [['search' => 'Sara', 'date_type' => 'today'], ['today in riyals']],
        ];
    }

    public function test_the_list_stands_in_the_order_of_the_pressed_column(): void
    {
        $this->travelTo('2026-06-17 12:00:00');
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 10, name: 'today');
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 11, name: 'in January', at: '2026-01-05 10:00:00');
        $this->aTopUp(customer: self::KUWAITI_CUSTOMER, bonus: 1.25, name: 'in Kuwait', at: '2026-06-02 23:59:00', country: 'KW', currency: 'KWD');
        $listed = fn (array $asked): array => $this->get(route('admin.transaction.wallet-bonus', $asked))->assertOk()->viewData('bonuses')->pluck('transaction_id')->all();

        $this->assertSame(['in January', 'in Kuwait', 'today'], $listed(['sorted' => 'date']));
        $this->assertSame(['in January', 'today'], $listed(['country' => 'SA', 'sorted' => '-bonus']));
        $this->assertSame(['today', 'in Kuwait', 'in January'], $listed(['sorted' => 'bonus']), 'a dinar is not above or below a riyal: the list keeps its own order');
    }

    /** Dinars and riyals are never one sum, where a market keeps a balance of its own and its bonus is in its own money. */
    public function test_a_total_is_never_dinars_added_to_riyals(): void
    {
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 10);
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 5);
        $this->aTopUp(customer: self::KUWAITI_CUSTOMER, bonus: 1.255, country: 'KW', currency: 'KWD');
        $report = app(WalletBonusReport::class);
        $all = $report->bonuses(filters: $report->filtersOf(request()));

        $this->assertSame([[null, 16.255, 3]], $this->figuresOf($report->totalsPerCurrency($all)), 'one balance over every market is in the money of the platform');

        config([
            'gcc.storefronts.market_accounts.enabled' => true,
            'gcc.storefronts.market_accounts.answers_for' => ['KW'],
            'gcc.storefronts.market_accounts.writes_for' => ['KW'],
        ]);
        array_push($this->ledgerWorldTables, 'customer_market_wallet_accounts', 'customer_market_loyalty_accounts');
        (require database_path('migrations/2026_12_05_120000_create_customer_market_balance_accounts.php'))->up();
        $this->theAccountsAreProvenFor('KW');

        $totals = $report->totalsPerCurrency($all);
        $this->assertSame([['KWD', 1.255, 1], [null, 15.0, 2]], $this->figuresOf($totals));
        $this->assertSame(['KWD1.255', 'SAR15.00'], array_map(static fn (array $total): string => orderMoney(order: $total, amount: $total['bonus']), $totals));
    }

    public function test_the_sheet_holds_the_rows_the_page_was_filtered_to(): void
    {
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 10, name: 'of Sara');
        $this->aTopUp(customer: self::KUWAITI_CUSTOMER, bonus: 4, name: 'of Badr');

        $file = $this->get(route('admin.transaction.wallet-bonus-export-excel', ['customer_id' => self::KUWAITI_CUSTOMER]))->assertOk()->baseResponse->getFile();
        $rows = IOFactory::load($file->getPathname())->getActiveSheet()->toArray();

        $this->assertSame(['of Badr', 'Badr Nasser', 'SAR 4.00'], [$rows[4][1], $rows[4][3], $rows[4][7]]);
        $this->assertCount(5, $rows);
        $this->assertStringContainsString('Badr Nasser', (string) $rows[1][2]);
        $this->assertSame('SAR 4.00', $rows[2][2]);
    }

    public function test_a_shop_of_one_country_is_asked_for_no_storefront_and_told_of_none(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 10, name: 'of Sara', country: 'SA');

        $this->get(route('admin.transaction.wallet-bonus'))->assertOk()->assertDontSee('name="country"', escape: false);
        $file = $this->get(route('admin.transaction.wallet-bonus-export-excel'))->assertOk()->baseResponse->getFile();
        $rows = IOFactory::load($file->getPathname())->getActiveSheet()->toArray();

        $this->assertSame(['of Sara', 'Sara Amer', 'SAR 10.00'], [$rows[4][1], $rows[4][3], $rows[4][6]]);
        $this->assertStringNotContainsString(translate('storefront'), json_encode($rows));
    }

    public function test_the_paper_prints_the_same_rows(): void
    {
        $this->aTopUp(customer: self::SAUDI_CUSTOMER, bonus: 10);
        $report = app(WalletBonusReport::class);
        $filters = $report->filtersOf(request());
        $all = $report->bonuses(filters: $filters);

        $paper = view('admin-views.transaction.wallet_bonus_report_pdf', [
            'filters' => $filters, 'customer' => null, 'totals' => $report->totalsPerCurrency($all), 'bonuses' => $all->with('user')->get(),
        ])->render();

        $this->assertStringContainsString('Sara Amer', $paper);
        $this->assertSame(3, substr_count($paper, 'SAR10.00'), 'the answer at the head, the row and the total');
    }

    /** @return list<string> the transactions of the page, in its order */
    private function listed(array $asked = []): array
    {
        $report = app(WalletBonusReport::class);

        return $report->bonuses(filters: $report->filtersOf(request()->duplicate(query: $asked)))->latest('created_at')->pluck('transaction_id')->all();
    }

    /** @param list<array<string, mixed>> $totals */
    private function figuresOf(array $totals): array
    {
        return array_map(static fn (array $total): array => [$total['currency_code'], $total['bonus'], $total['count']], $totals);
    }

    private function aTopUp(int $customer, float $bonus, ?string $name = null, ?string $at = null, ?string $country = null, ?string $currency = null, string $method = 'my_fatoorah'): void
    {
        DB::table('wallet_transactions')->insert([
            'user_id' => $customer, 'transaction_id' => $name ?? 'top-up ' . DB::table('wallet_transactions')->count(), 'credit' => 100, 'debit' => 0,
            'admin_bonus' => $bonus, 'balance' => 100 + $bonus, 'transaction_type' => 'add_fund', 'payment_method' => $method, 'reference' => 'add_funds_to_wallet',
            'storefront_country' => $country, 'currency_code' => $currency, 'created_at' => $at ?? now(), 'updated_at' => $at ?? now(),
        ]);
    }
}
