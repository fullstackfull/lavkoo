<?php

namespace Tests\Feature\Storefront;

use App\Events\AddFundToWalletEvent;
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
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Storefront\LedgerOrigin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsLedgerWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;
use Tests\TestCase;

/**
 * The sheet an operator downloads of the customers' wallets and points (`admin/customer/wallet/export`, `admin/customer/loyalty/export`), opened as the operator
 * opens it.
 *
 * A wallet movement records the currency it was made in (E-05), and the sheet printed every one of them in the platform's: five dinars and a half were `SAR5.50`.
 * Each line is now printed in the money its own row names, and a row that names none prints what it printed. The two totals above the table are a total like any
 * other: one figure while owner-register decision §3.7 is off, and one per currency once it is on. Points are never money, and the points of two markets are not
 * one balance either.
 */
class ACustomersSheetPrintsEachMovementInItsOwnMoneyTest extends TestCase
{
    use BuildsLedgerWorld;
    use RestoresLanguageFiles;
    use TeachesSqliteTheStringFunctionsOfMysql;

    private const WALLET_SHEET = 'admin.customer.wallet.export';

    private const POINTS_SHEET = 'admin.customer.loyalty.export';

    private const FIRST_ROW_OF_THE_TABLE = 5;

    private const SAUDI_CUSTOMER = 1;

    private const KUWAITI_CUSTOMER = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildLedgerWorld();
        $this->thePlatformShows(['decimal_point_settings' => 2, 'currency_symbol_position' => 'left', 'pagination_limit' => 25]);
        $this->ledgerCustomer(id: self::SAUDI_CUSTOMER, wallet: 1000.0, points: 500.0);
        $this->ledgerCustomer(id: self::KUWAITI_CUSTOMER, wallet: 0.0, points: 0.0);
        Event::fake([AddFundToWalletEvent::class]);
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->actingAs((new Admin())->forceFill(['id' => 4]), 'admin');
    }

    protected function tearDown(): void
    {
        $this->dropLedgerWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_each_movement_is_printed_in_the_money_it_was_made_in(): void
    {
        [$unrecorded, $recorded, $kuwaiti] = $this->movementsOfTwoMarkets();

        $printed = $this->linesOf($this->sheet(self::WALLET_SHEET));

        $this->assertSame(['SAR0.00', 'SAR100.50', 'SAR899.50'], $printed[$unrecorded], 'a sale that records no currency prints what it always printed');
        $this->assertSame(['SAR0.00', 'SAR50.25', 'SAR849.25'], $printed[$recorded], 'a recorded riyal is the riyal the sheet has always printed');
        $this->assertSame(['KWD5.505', 'KWD0.000', 'KWD5.505'], $printed[$kuwaiti], 'a dinar is printed as a dinar, with its three decimals');
    }

    /** The other half of the platform's configurations: amounts are kept in a base currency and shown at the rate of the default one. */
    public function test_on_a_platform_that_converts_a_recorded_dinar_is_not_converted_again(): void
    {
        $this->thePlatformConvertsFromTheDollar();
        $unrecorded = $this->walletMovement(customer: self::SAUDI_CUSTOMER, type: 'add_fund_by_admin', amount: 375.0);
        $kuwaiti = $this->theLedgerHolds(customer: self::KUWAITI_CUSTOMER, columns: [
            'credit' => 5.505, 'balance' => 5.505, 'source_type' => LedgerOrigin::REFUND, 'storefront_country' => 'KW', 'currency_code' => 'KWD',
        ]);

        $printed = $this->linesOf($this->sheet(self::WALLET_SHEET));

        $this->assertSame('SAR375.00', $printed[$unrecorded][0]);
        $this->assertSame(['KWD5.505', 'KWD0.000', 'KWD5.505'], $printed[$kuwaiti]);
    }

    /**
     * A top-up names the currency the gateway took. Where nothing is converted on the way in, that is the money the wallet was credited in; where the payment is
     * divided by its rate, 100 riyals are kept as 26.67 of the base currency, and the riyal the row names is not what the 26.67 are.
     */
    #[DataProvider('topUps')]
    public function test_a_top_up_reads_as_what_was_paid(bool $converts, string $country, string $currency, float $paid, string $printed): void
    {
        $this->switchMarketsOn(currency: !$converts);

        if ($converts) {
            $this->thePlatformConvertsFromTheDollar();
        }

        $topUp = $this->topUp(customer: self::KUWAITI_CUSTOMER, country: $country, currency: $currency, paid: $paid);

        $this->assertSame(
            $currency,
            DB::table('wallet_transactions')->where('transaction_id', $topUp)->value('currency_code'),
            'the row names the currency the gateway took',
        );
        $this->assertSame($printed, $this->linesOf($this->sheet(self::WALLET_SHEET))[$topUp][0]);
    }

    /** @return array<string, array{converts: bool, country: string, currency: string, paid: float, printed: string}> */
    public static function topUps(): array
    {
        return [
            'dinars paid in Kuwait' => ['converts' => false, 'country' => 'KW', 'currency' => 'KWD', 'paid' => 25.125, 'printed' => 'KWD25.125'],
            'riyals paid in Saudi Arabia' => ['converts' => false, 'country' => 'SA', 'currency' => 'SAR', 'paid' => 100.0, 'printed' => 'SAR100.00'],
            'riyals paid on a platform that converts' => ['converts' => true, 'country' => 'SA', 'currency' => 'SAR', 'paid' => 100.0, 'printed' => 'SAR100.00'],
        ];
    }

    /** While the decision is off there is one figure, in no currency at all once two markets have sold, and it is the figure the sheet has always printed. */
    public function test_the_totals_are_the_one_figure_they_were_while_the_decision_is_off(): void
    {
        $this->movementsOfTwoMarkets();

        $sheet = $this->sheet(self::WALLET_SHEET);

        $this->assertSame(['Total Debit - 150.75', 'Total Credit - 5.5'], $this->totalsOf($sheet));
        $this->assertEquals(-1, $sheet->getRowDimension(3)->getRowHeight(), 'the row keeps the height every row of the sheet has');
    }

    public function test_the_totals_are_told_apart_by_currency_once_the_decision_is_on(): void
    {
        $this->movementsOfTwoMarkets();
        $this->theTotalsAreTakenApart();

        $sheet = $this->sheet(self::WALLET_SHEET);

        $this->assertSame([
            "Total Debit (KWD) - KWD0.000\nTotal Debit (SAR) - SAR50.25\nTotal Debit (SAR) - SAR100.50",
            "Total Credit (KWD) - KWD5.505\nTotal Credit (SAR) - SAR0.00\nTotal Credit (SAR) - SAR0.00",
        ], $this->totalsOf($sheet), 'the recorded currencies by code, and what was recorded in none last');
        $this->assertEquals(60, $sheet->getRowDimension(3)->getRowHeight(), 'three lines do not fit in the height of two');
    }

    /** One currency needs no caption, and it is printed with the decimals it was charged with. */
    public function test_a_sheet_of_one_currency_is_totalled_in_that_currency_once_the_decision_is_on(): void
    {
        $this->givenBackInDinars(amount: 5.505);
        $this->theTotalsAreTakenApart();

        $this->assertSame(['Total Debit - KWD0.000', 'Total Credit - KWD5.505'], $this->totalsOf($this->sheet(self::WALLET_SHEET)));
    }

    /** A platform whose rows name nothing prints the sheet it has always printed, whatever was decided. */
    #[DataProvider('decisions')]
    public function test_movements_that_name_no_currency_and_no_market_are_totalled_as_they_always_were(bool $decided): void
    {
        $this->paidFromTheWallet(amount: 100.5, orderId: $this->ledgerOrder(id: 1));
        $this->points(customer: self::SAUDI_CUSTOMER, columns: ['credit' => 40, 'balance' => 540]);

        if ($decided) {
            $this->theTotalsAreTakenApart();
        }

        $this->assertSame(['Total Debit - 100.5', 'Total Credit - 0'], $this->totalsOf($this->sheet(self::WALLET_SHEET)));
        $this->assertSame(['Total Debit - 0', 'Total Credit - 40'], $this->pointsOf($this->totalsOf($this->sheet(self::POINTS_SHEET))));
    }

    /** @return array<string, array{bool}> */
    public static function decisions(): array
    {
        return ['decided' => [true], 'not decided' => [false]];
    }

    /** Points are counted and never priced, on every line of the sheet and in both readings of its totals. */
    public function test_points_are_never_money_and_the_points_of_two_markets_are_not_one_balance(): void
    {
        $saudi = $this->points(customer: self::SAUDI_CUSTOMER, columns: ['credit' => 40, 'balance' => 540]);
        $recorded = $this->points(customer: self::SAUDI_CUSTOMER, columns: ['credit' => 5, 'balance' => 545, 'storefront_country' => 'SA']);
        $kuwaiti = $this->points(customer: self::KUWAITI_CUSTOMER, columns: ['debit' => 15, 'balance' => 85, 'storefront_country' => 'KW']);

        $sheet = $this->sheet(self::POINTS_SHEET);
        $this->assertSame([$saudi => ['40', '0', '540'], $recorded => ['5', '0', '545'], $kuwaiti => ['0', '15', '85']], $this->linesOf($sheet));
        $this->assertSame(['Total Debit - 15', 'Total Credit - 45'], $this->pointsOf($this->totalsOf($sheet)));

        $this->theTotalsAreTakenApart();

        $this->assertSame([
            "Total Debit (Kuwait) - 15\nTotal Debit (Saudi Arabia) - 0",
            "Total Credit (Kuwait) - 0\nTotal Credit (Saudi Arabia) - 45",
        ], $this->totalsOf($this->sheet(self::POINTS_SHEET)), 'points that name no market are the default storefront\'s');
    }

    /** The screen the sheet is downloaded from lists the same movements, and one movement is not in two currencies on the two of them. */
    public function test_the_screen_prints_each_movement_in_the_money_the_sheet_prints_it_in(): void
    {
        $this->movementsOfTwoMarkets();

        $screen = $this->screen();

        $this->assertSame($this->linesOf($this->sheet(self::WALLET_SHEET)), $screen['lines']);
        $this->assertContains(['KWD5.505', 'KWD0.000', 'KWD5.505'], $screen['lines']);
        $this->assertSame(['Credit', 'Debit', 'Balance'], $screen['headings'], 'no one sign is the sign of every line');
    }

    public function test_the_bonus_the_screen_prints_beside_a_top_up_is_in_the_money_of_the_top_up(): void
    {
        $topUp = $this->theLedgerHolds(customer: self::KUWAITI_CUSTOMER, columns: [
            'credit' => 25.125, 'admin_bonus' => 1.5, 'balance' => 26.625, 'transaction_type' => 'add_fund', 'currency_code' => 'KWD',
        ]);

        $this->assertSame([$topUp => ['KWD25.125 + KWD1.500 Admin bonus', 'KWD0.000', 'KWD26.625']], $this->screen()['lines']);
    }

    /** A page in one currency names it at the head of its columns, as it always has. */
    #[DataProvider('riyalPages')]
    public function test_a_screen_of_riyals_is_the_screen_it_was(array $record): void
    {
        $sale = $this->theLedgerHolds(customer: self::SAUDI_CUSTOMER, columns: ['debit' => 100.505, 'balance' => 899.495] + $record);

        $this->assertSame([
            'headings' => ['Credit (SAR)', 'Debit (SAR)', 'Balance (SAR)'],
            'lines' => [$sale => ['SAR0.00', 'SAR100.50', 'SAR899.49']],
        ], $this->screen());
    }

    /** @return array<string, array{array<string, string>}> */
    public static function riyalPages(): array
    {
        return ['that record nothing' => [[]], 'that record the riyal' => [['storefront_country' => 'SA', 'currency_code' => 'SAR']]];
    }

    /** @return array{0: string, 1: string, 2: string} a sale that recorded no currency, one that recorded the riyal, and dinars given back */
    private function movementsOfTwoMarkets(): array
    {
        return [
            $this->paidFromTheWallet(amount: 100.5, orderId: $this->ledgerOrder(id: 1)),
            $this->paidFromTheWallet(amount: 50.25, orderId: $this->ledgerOrder(id: 2, country: 'SA', currency: 'SAR')),
            $this->givenBackInDinars(amount: 5.505),
        ];
    }

    private function paidFromTheWallet(float $amount, int $orderId): string
    {
        return $this->walletMovement(customer: self::SAUDI_CUSTOMER, type: 'order_place', amount: $amount, origin: LedgerOrigin::order(id: $orderId));
    }

    private function givenBackInDinars(float $amount): string
    {
        $refund = $this->ledgerRefund(id: 1, orderId: $this->ledgerOrder(id: 3, country: 'KW', currency: 'KWD'));

        return $this->walletMovement(customer: self::KUWAITI_CUSTOMER, type: 'order_refund', amount: $amount, origin: LedgerOrigin::refund(id: $refund));
    }

    private function theTotalsAreTakenApart(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY]);
    }

    /** A movement through the one writer of the wallet. */
    private function walletMovement(int $customer, string $type, float $amount, ?LedgerOrigin $origin = null): string
    {
        $this->assertNotFalse(CustomerWalletWriter::record(customerId: $customer, amount: $amount, transactionType: $type, reference: $type, origin: $origin));

        return $this->newestMovement(ledger: 'wallet_transactions');
    }

    /** A top-up through the hook every gateway calls once the money is taken. */
    private function topUp(int $customer, string $country, string $currency, float $paid): string
    {
        DB::table('payment_requests')->insert([
            'id' => '5b1c1c9a-0000-4000-8000-000000000001', 'payer_id' => (string) $customer, 'payment_amount' => $paid, 'currency_code' => $currency,
            'payment_method' => 'my_fatoorah', 'additional_data' => json_encode(['payment_mode' => 'web', 'storefront' => $country]), 'is_paid' => true,
        ]);
        add_fund_to_wallet_success(PaymentRequest::query()->sole());

        return $this->newestMovement(ledger: 'wallet_transactions');
    }

    /** @param array<string, mixed> $columns */
    private function theLedgerHolds(int $customer, array $columns): string
    {
        return $this->aRowOf(ledger: 'wallet_transactions', customer: $customer, columns: $columns);
    }

    /** @param array<string, mixed> $columns */
    private function points(int $customer, array $columns): string
    {
        return $this->aRowOf(ledger: 'loyalty_point_transactions', customer: $customer, columns: $columns);
    }

    /** @param array<string, mixed> $columns */
    private function aRowOf(string $ledger, int $customer, array $columns): string
    {
        $id = sprintf('00000000-0000-4000-8000-%012d', DB::table($ledger)->count() + 1);
        DB::table($ledger)->insert($columns + [
            'user_id' => $customer, 'transaction_id' => $id, 'transaction_type' => 'order_place', 'reference' => 'order_place',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function newestMovement(string $ledger): string
    {
        return (string) DB::table($ledger)->orderByDesc('id')->value('transaction_id');
    }

    /** @param array<string, string|int> $settings */
    private function thePlatformShows(array $settings): void
    {
        foreach ($settings as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => json_encode($value)]);
        }

        Cache::flush();
    }

    private function thePlatformConvertsFromTheDollar(): void
    {
        DB::table('currencies')->insert(['id' => 7, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => 'USD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('currencies')->where('code', 'SAR')->update(['exchange_rate' => 3.75]);
        DB::table('currencies')->where('code', 'KWD')->update(['exchange_rate' => 0.307]);
        $this->thePlatformShows(['currency_model' => 'multi_currency']);
    }

    /** The file the route answers with, opened. */
    private function sheet(string $route): Worksheet
    {
        return IOFactory::load($this->get(route($route))->assertOk()->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    /** @return array{headings: list<string>, lines: array<string, list<string>>} credit, debit and balance of each line, by the id of its movement */
    private function screen(): array
    {
        $this->theScreenHasWhatItReadsBesideTheLedger();
        $table = Str::of((string) $this->get(route('admin.customer.wallet.report'))->assertOk()->getContent())->between('<table class="k-table">', '</table>');
        $lines = [];

        foreach ($table->after('<tbody>')->explode('</tr>')->filter(static fn (string $line): bool => str_contains($line, '<td')) as $line) {
            $lines[$this->textsOf($line, cell: '<td>')[1]] = $this->textsOf($line, cell: '<td class="k-table__num">');
        }

        ksort($lines);

        return ['headings' => $this->textsOf((string) $table, cell: '<th class="k-table__num">'), 'lines' => $lines];
    }

    private function theScreenHasWhatItReadsBesideTheLedger(): void
    {
        $this->teachSqliteTheStringFunctionsOfMysql();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('l_name')->nullable();
            $table->string('phone')->nullable();
        });
        (require database_path('migrations/2024_05_30_101603_create_storages_table.php'))->up();
    }

    /** @return list<string> the text of every cell that opens like this one */
    private function textsOf(string $html, string $cell): array
    {
        preg_match_all('/' . preg_quote($cell, '/') . '(.*?)<\/t[dh]>/s', $html, $cells);

        return array_map(static fn (string $text): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text)))), $cells[1]);
    }

    /** @return array{string, string} the debit and the credit above the table */
    private function totalsOf(Worksheet $sheet): array
    {
        return [(string) $sheet->getCell('C3')->getValue(), (string) $sheet->getCell('F3')->getValue()];
    }

    /**
     * The same totals with the digits a real engine prints of a sum of decimals taken off: MariaDB answers `45.00000000000000000000` and SQLite `45`.
     *
     * @param array{string, string} $totals
     *
     * @return list<string>
     */
    private function pointsOf(array $totals): array
    {
        return array_map(static fn (string $total): string => (string) preg_replace('/\.0+$/', '', $total), $totals);
    }

    /** @return array<string, array{string, string, string}> the credit, the debit and the balance of each line, by the id of its movement */
    private function linesOf(Worksheet $sheet): array
    {
        $lines = [];

        for ($row = self::FIRST_ROW_OF_THE_TABLE; $row <= $sheet->getHighestDataRow(); $row++) {
            $lines[(string) $sheet->getCell('B' . $row)->getValue()] = array_map(
                static fn (string $column): string => (string) $sheet->getCell($column . $row)->getValue(),
                ['D', 'E', 'F'],
            );
        }

        ksort($lines);

        return $lines;
    }
}
