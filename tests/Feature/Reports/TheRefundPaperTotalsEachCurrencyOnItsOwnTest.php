<?php

namespace Tests\Feature\Reports;

use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;

/**
 * The refund summary an operator downloads (`admin/report/transaction/refund-transaction-summary-pdf`) totals refunds, and a refund is in the currency its order was
 * sold in (D1-06).
 *
 * The paper is the third of the panel's summary documents and the last that added riyals to dinars into the one figure it prints. It follows owner-register decision
 * §3.7 now, like the two before it: one figure, printed as it always was, while the decision is off, and one per currency once it is on.
 */
class TheRefundPaperTotalsEachCurrencyOnItsOwnTest extends ApiAddressTestCase
{
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;

    private const PAPER = 'admin-views.refund-transaction.refund_transaction_summary_report_pdf';

    private const RECORDS_NOTHING = [null, null];

    private const RIYALS = ['SAR', 1];

    private const DINARS = ['KWD', 1];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildOrderCurrencySurfaceWorld();
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
        $this->theSettings([
            'currency_model' => 'single_currency', 'pagination_limit' => '25', 'company_phone' => '+966500000000', 'company_email' => 'shop@example.test',
            'company_name' => 'The shop', 'company_web_logo' => 'logo.png',
        ]);
        $this->openTheAdminPanel();
    }

    /** Rounded, and not cut the way `orderMoney()` cuts: 155.855 has always been printed as 155.86. */
    #[DataProvider('currencyModels')]
    public function test_the_paper_prints_the_one_figure_it_always_printed_while_the_decision_is_off(string $currencyModel, string $printed): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);
        $this->theSettings(['currency_model' => $currencyModel]);
        $this->refundsOfTwoMarkets();

        $this->assertSame(['1 Total refund amount ' . $printed], $this->theTableOfThePaper());
    }

    /** @return array<string, array{currencyModel: string, printed: string}> */
    public static function currencyModels(): array
    {
        return [
            'one currency' => ['currencyModel' => 'single_currency', 'printed' => '155.86SAR'],
            'amounts kept in a base currency' => ['currencyModel' => 'multi_currency', 'printed' => '584.46SAR'],
        ];
    }

    public function test_the_paper_prints_a_total_per_currency_once_the_decision_is_on(): void
    {
        $this->refundsOfTwoMarkets();
        $this->theTotalsAreTakenApart();

        $this->assertSame([
            'Totals KWD', '1 Total refund amount 5.505KD',
            'Totals SAR', '1 Total refund amount 50.25SAR',
            'Totals SAR', '1 Total refund amount 100.10SAR',
        ], $this->theTableOfThePaper(), 'the recorded currencies by code, and what was recorded in none last');
    }

    /** A currency that was recorded is in its own amounts already, whatever the platform keeps the others in. */
    public function test_a_recorded_currency_is_not_converted_on_a_platform_that_converts(): void
    {
        $this->theSettings(['currency_model' => 'multi_currency']);
        $this->refundsOfTwoMarkets();
        $this->theTotalsAreTakenApart();

        $this->assertSame([
            'Totals KWD', '1 Total refund amount 5.505KD',
            'Totals SAR', '1 Total refund amount 50.25SAR',
            'Totals SAR', '1 Total refund amount 375.38SAR',
        ], $this->theTableOfThePaper());
    }

    /**
     * One currency is one figure and is named by it, so nothing is captioned.
     *
     * @param array{0: ?string, 1: ?int} $record
     */
    #[DataProvider('papersOfOneCurrency')]
    public function test_a_paper_of_one_currency_prints_one_figure_once_the_decision_is_on(array $record, float $amount, string $printed): void
    {
        $this->refundOf(amount: $amount, record: $record);
        $this->refundOf(amount: $amount, record: $record);
        $this->theTotalsAreTakenApart();

        $this->assertSame(['1 Total refund amount ' . $printed], $this->theTableOfThePaper());
    }

    /** @return array<string, array{record: array{0: ?string, 1: ?int}, amount: float, printed: string}> */
    public static function papersOfOneCurrency(): array
    {
        return [
            'orders that record nothing' => ['record' => self::RECORDS_NOTHING, 'amount' => 100.1, 'printed' => '200.20SAR'],
            'riyals' => ['record' => self::RIYALS, 'amount' => 50.25, 'printed' => '100.50SAR'],
            'dinars' => ['record' => self::DINARS, 'amount' => 5.505, 'printed' => '11.010KD'],
        ];
    }

    #[DataProvider('decisions')]
    public function test_a_paper_with_no_refund_prints_a_zero(bool $decided): void
    {
        if ($decided) {
            $this->theTotalsAreTakenApart();
        }

        $this->assertSame(['1 Total refund amount 0.00SAR'], $this->theTableOfThePaper());
    }

    /** @return array<string, array{bool}> */
    public static function decisions(): array
    {
        return ['decided' => [true], 'not decided' => [false]];
    }

    /** The screen shows twenty-five to a page, and the paper is the sum of them all. */
    public function test_the_paper_adds_every_refund_and_not_the_first_page_of_them(): void
    {
        foreach (range(1, 30) as $ignored) {
            $this->refundOf(amount: 10, record: self::RIYALS);
        }

        $this->assertSame(['1 Total refund amount 300.00SAR'], $this->theTableOfThePaper());
    }

    /** The list is searched and not dated, so the paper names the days its own refunds stand between, and none when it has none. */
    public function test_the_paper_names_the_days_of_its_own_refunds(): void
    {
        $this->assertStringNotContainsString('this year', $this->thePaper());

        foreach (['2025-12-30 10:00:00', '2026-02-01 10:00:00', '2026-01-05 10:00:00'] as $day) {
            $this->refundOf(amount: 10, record: self::RIYALS);
            DB::table('refund_transactions')->latest('id')->limit(1)->update(['created_at' => $day]);
        }

        $this->assertStringContainsString('2025-12-30 - 2026-02-01', $this->thePaper(['date_type' => 'custom_date', 'from' => '2020-01-01', 'to' => '2020-01-31']));
    }

    private function refundsOfTwoMarkets(): void
    {
        $this->refundOf(amount: 100.1, record: self::RECORDS_NOTHING);
        $this->refundOf(amount: 5.505, record: self::DINARS);
        $this->refundOf(amount: 50.25, record: self::RIYALS);
    }

    /** @param array{0: ?string, 1: ?int} $record the currency and the rate of the order, as `RefundOrderMoney` writes them on the refund */
    private function refundOf(float $amount, array $record): void
    {
        DB::table('refund_transactions')->insert([
            'payment_for' => 'Refund Request', 'paid_by' => 'seller', 'paid_to' => 'customer', 'payment_method' => 'cash', 'payment_status' => 'paid',
            'amount' => $amount, 'transaction_type' => 'Refund', 'currency_code' => $record[0], 'currency_rate' => $record[1],
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, string> $settings */
    private function theSettings(array $settings): void
    {
        foreach ($settings as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }

        Cache::flush();
    }

    private function theTotalsAreTakenApart(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY]);
    }

    /** @return list<string> the text of each row of the paper's tables, one table for a currency, below their headings */
    private function theTableOfThePaper(): array
    {
        $paper = $this->thePaper();
        $this->assertGreaterThan(0, preg_match_all('/<table class="paper-rows".*?<tbody>(.*?)<\/tbody>/s', $paper, $tables), 'the paper has a table');
        preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/s', implode($tables[1]), $rows);

        return array_map(static fn (string $row): string => trim((string) preg_replace('/[\s—]+/u', ' ', html_entity_decode(strip_tags($row)))), $rows[1]);
    }

    /** @param array<string, string> $query */
    private function thePaper(array $query = []): string
    {
        return $this->captureRender(self::PAPER, fn () => $this->get(route('admin.report.transaction.refund-transaction-summary-pdf', $query))->assertOk());
    }
}
