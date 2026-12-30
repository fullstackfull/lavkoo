<?php

namespace Tests\Feature\Reports;

use App\Enums\ExportFileNames\Admin\Report;
use App\Exports\HouseSheet;
use App\Http\Controllers\Admin\ReportController;
use App\Services\Reports\ReportWindow;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as PageView;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;

/**
 * The title of a statement, which a PDF reader writes over the paper and in the tab, ended in the word of the program for its period: "this_year" under an Arabic
 * name. Two chosen days stood as "From 2026-12-01 To 2026-12-09" on an Arabic paper, and a month of the earning report as "January-2026".
 */
final class AStatementNamesItsPeriodInTheLanguageOfItsReaderTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        $this->setSetting('currency_model', 'single_currency');
        $this->sell(orderId: 101, amount: 90.25, money: self::RIYALS);
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> whose panel, the route and the page of the paper */
    public static function statements(): array
    {
        return [
            'the orders, for the platform' => ['admin', 'admin.transaction.order-transaction-summary-pdf', 'admin-views.transaction.order_transaction_summary_report_pdf'],
            'the expenses, for the platform' => ['admin', 'admin.transaction.expense-transaction-summary-pdf', 'admin-views.transaction.expense_transaction_summary_report_pdf'],
            'the order report, for the platform' => ['admin', 'admin.report.order-report-pdf', 'admin-views.transaction.total_orders_report_pdf'],
            'the order report, for the seller' => ['vendor', 'vendor.report.order-report-pdf', 'admin-views.transaction.total_orders_report_pdf'],
            'the orders, for the seller' => ['vendor', 'vendor.transaction.order-transaction-summary-pdf', 'vendor-views.transaction.order_transaction_summary_report_pdf'],
            'the expenses, for the seller' => ['vendor', 'vendor.transaction.expense-transaction-summary-pdf', 'vendor-views.transaction.expense_transaction_summary_report_pdf'],
        ];
    }

    #[DataProvider('statements')]
    public function test_the_title_and_the_paper_name_a_period_of_the_list_in_the_words_of_the_reader(string $panel, string $route, string $page): void
    {
        $paper = $this->paperOf(panel: $panel, route: $route, page: $page, asked: ['date_type' => 'this_year']);

        $this->assertStringEndsWith(' - هذا العام', $this->titleOf($paper));
        $this->assertSame(2, substr_count($paper, 'هذا العام'));
        $this->assertDoesNotMatchRegularExpression('/this[_ ]year/', $paper);
    }

    #[DataProvider('statements')]
    public function test_two_chosen_days_are_named_in_the_words_of_the_reader(string $panel, string $route, string $page): void
    {
        $paper = $this->paperOf(panel: $panel, route: $route, page: $page, asked: ['date_type' => 'custom_date', 'from' => '2026-12-01', 'to' => '2026-12-09']);

        $this->assertDoesNotMatchRegularExpression('/From |custom/', $paper);
        $this->assertMatchesRegularExpression(
            '/ - من 1 \p{Arabic}+( \p{Arabic}+)? 2026 إلى 9 \p{Arabic}+( \p{Arabic}+)? 2026$/u',
            $this->titleOf($paper),
        );
    }

    /** A report covers three years at the most, from the earlier of the two days on. @see ReportWindow */
    #[DataProvider('daysThatAreNotTheOnesCounted')]
    public function test_the_order_report_of_a_seller_names_the_days_its_figures_are_of(string $from, string $to, string $first, string $last): void
    {
        $paper = $this->paperOf(
            panel: 'vendor', route: 'vendor.report.order-report-pdf', page: 'admin-views.transaction.total_orders_report_pdf',
            asked: ['date_type' => 'custom_date', 'from' => $from, 'to' => $to],
        );
        $days = strtr(translate('from_one_day_to_another'), [
            ':from' => dateForItsReaders(date: $first, format: 'j F Y'),
            ':to' => dateForItsReaders(date: $last, format: 'j F Y'),
        ]);

        $this->assertStringEndsWith(' - ' . $days, $this->titleOf($paper));
        $this->assertSame(2, substr_count($paper, $days));
    }

    #[DataProvider('daysThatAreNotTheOnesCounted')]
    public function test_the_sheets_of_a_seller_name_the_days_their_rows_are_of(string $from, string $to, string $first, string $last): void
    {
        Excel::fake();
        $this->openThePanel(of: 'vendor');
        $this->read();

        foreach (['vendor.report.order-report-excel' => Report::ORDER_REPORT_LIST, 'vendor.report.all-product-excel' => 'Product-Report-List.xlsx'] as $route => $file) {
            $this->get(route($route, ['date_type' => 'custom_date', 'from' => $from, 'to' => $to]))->assertOk();

            Excel::assertDownloaded($file, static function (HouseSheet $sheet) use ($first, $last): bool {
                $words = html_entity_decode(strip_tags($sheet->view()->render()));
                $firstStands = mb_strpos($words, dateForItsReaders(date: $first, format: 'j F Y'));

                return $firstStands !== false && mb_strpos($words, dateForItsReaders(date: $last, format: 'j F Y'), $firstStands + 1) !== false;
            });
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> the days asked for, and the days counted */
    public static function daysThatAreNotTheOnesCounted(): array
    {
        return [
            'more than three years' => ['2020-01-01', '2026-12-09', '2020-01-01', '2023-01-01'],
            'the later day first' => ['2026-12-09', '2026-01-01', '2026-01-01', '2026-12-09'],
        ];
    }

    public function test_a_month_of_the_earning_report_is_named_as_the_screen_names_it(): void
    {
        $this->openThePanel(of: 'admin');
        $this->read();
        $this->answerWith(page: 'admin-views.report.admin-earning-duration-wise-pdf');

        $paper = $this->post(route('admin.report.admin-earning-duration-download-pdf'), ['duration' => 'January-2026'] + array_fill_keys(ReportController::EARNING_DOCUMENT_FIGURES, '1'))
            ->assertOk()->getContent();

        $this->assertStringNotContainsString('January', $paper);
        $this->assertSame(2, substr_count($paper, dateForItsReaders(date: '2026-01-01', format: 'F Y')));
    }

    /** @param array<string, string> $asked */
    private function paperOf(string $panel, string $route, string $page, array $asked): string
    {
        $this->openThePanel(of: $panel);
        $this->read();
        $this->answerWith(page: $page);

        return (string) $this->get(route($route, $asked))->assertOk()->getContent();
    }

    private function read(): void
    {
        session(['local' => 'sa', 'direction' => 'rtl']);
        app()->setLocale('sa');
    }

    private function titleOf(string $paper): string
    {
        return preg_match('/<title>(.*?)<\/title>/s', $paper, $title) === 1 ? trim($title[1]) : '';
    }

    /** The page of the paper before it is made a file. */
    private function answerWith(string $page): void
    {
        $isRendering = false;
        View::composer($page, static function (PageView $document) use (&$isRendering): void {
            if (!$isRendering) {
                $isRendering = true;
                $html = $document->render();
                $isRendering = false;
                throw new HttpResponseException(response($html));
            }
        });
    }
}
