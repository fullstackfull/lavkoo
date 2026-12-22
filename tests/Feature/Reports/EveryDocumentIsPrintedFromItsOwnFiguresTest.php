<?php

namespace Tests\Feature\Reports;

use App\Services\RefundTransactionService;
use App\Traits\PdfGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ReadsPdfText;
use Tests\TestCase;

/**
 * The documents the panel generates, and the two ways the refund summary was never one.
 *
 * `admin/report/transaction/refund-transaction-summary-pdf` has been a hard error on EVERY request since the first commit, and nothing
 * drove it, so nothing said so. Its controller names the file with `data('Y')` -- a function PHP does not have, where `date` was meant --
 * and PHP evaluates arguments before the call, so the route dies before the document is begun. Behind that: `compact($PDFData)` hands
 * `compact()` an array of DATA where it takes an array of NAMES, which returns `[]` with a warning for each value, so the template was
 * handed nothing at all; and the template is an unadapted copy of the EXPENSE summary, reading `total_expense`, `free_delivery`,
 * `coupon_discount` and `duration`, four figures a refund report has no counterpart for and the refund service has never produced.
 *
 * The footer is the other half. `PdfGenerator::generatePdf()` and `storePdf()` both open with `if ($pdfType = 'invoice')` -- one `=`, an
 * assignment, so the condition is always true and every document gets the invoice footer whatever it was asked for. There is no `else`:
 * the alternative is no footer band, which is what a summary report is meant to have.
 */
class EveryDocumentIsPrintedFromItsOwnFiguresTest extends TestCase
{
    use PdfGenerator;
    use ReadsPdfText;

    private const COMPANY_PHONE = '+966500000000';

    /** Each document of the panel, beside the file that hands it its figures. */
    private const THE_DOCUMENT_AND_WHAT_HANDS_IT_ITS_FIGURES = [
        'resources/views/admin-views/transaction/expense_transaction_summary_report_pdf.blade.php'
            => 'app/Http/Controllers/Admin/ExpenseTransactionReportController.php',
        'resources/views/vendor-views/transaction/expense_transaction_summary_report_pdf.blade.php'
            => 'app/Http/Controllers/Vendor/TransactionReportController.php',
        'resources/views/admin-views/refund-transaction/refund_transaction_summary_report_pdf.blade.php'
            => 'app/Services/RefundTransactionService.php',
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function documents(): array
    {
        $sets = [];
        foreach (self::THE_DOCUMENT_AND_WHAT_HANDS_IT_ITS_FIGURES as $document => $source) {
            $sets[basename($document, '.blade.php')] = [$document, $source];
        }

        return $sets;
    }

    #[DataProvider('documents')]
    public function test_a_document_is_handed_every_figure_it_prints(string $document, string $source): void
    {
        preg_match_all('/\$data\[\'([a-zA-Z_]+)\'\]/', (string) file_get_contents(base_path($document)), $read);
        $handedOver = (string) file_get_contents(base_path($source));

        self::assertNotSame([], $read[1], $document . ' prints no figure at all, so this case is reading the wrong file');

        foreach (array_unique($read[1]) as $figure) {
            self::assertStringContainsString(
                "'" . $figure . "' =>",
                $handedOver,
                $document . ' prints ' . $figure . ', which ' . $source . ' never puts in its data',
            );
        }
    }

    /**
     * The whole of the refund summary's own figures, read off the service rather than off a rendered document, because what broke here
     * was the handover and not the template's markup.
     */
    public function test_the_refund_summary_names_its_own_total_and_the_period_it_covers(): void
    {
        $figures = (new RefundTransactionService())->getPDFData(
            companyPhone: self::COMPANY_PHONE,
            companyEmail: 'shop@example.com',
            companyName: 'The Shop',
            companyWebLogo: 'logo.png',
            duration: 'this year',
            refundTransactions: collect([['amount' => 40], ['amount' => 2]]),
        );

        self::assertSame([42], array_column($figures['total_refund_blocks'], 'total_refund'), 'the refund summary did not total the refunds it was handed');
        self::assertSame('this year', $figures['duration'], 'the refund summary does not say which period it covers');
    }

    /**
     * The file name of a document is not the place to discover that a function does not exist.
     *
     * `filePostfix:` is the one argument of the two PDF writers that a caller computes, and the refund report computed it with `data('Y')`.
     * A name PHP cannot resolve is a fatal before the writer is entered, which is why a route can be dead for a year and look fine.
     */
    public function test_every_document_is_named_by_a_function_that_exists(): void
    {
        $called = [];
        foreach (self::phpFilesOf('app') as $file) {
            preg_match_all('/filePostfix:\s*([a-zA-Z_][a-zA-Z0-9_]*)\(/', (string) file_get_contents($file), $names);
            foreach ($names[1] as $name) {
                $called[$name][] = $file;
            }
        }

        foreach ($called as $name => $files) {
            self::assertTrue(
                function_exists($name),
                $name . '() names a document in ' . implode(', ', $files) . ', and PHP has no such function',
            );
        }
    }

    /**
     * The footer, driven rather than read: `storePdf()` returns a path, so what it wrote can be opened and the band looked for, which is
     * the half of the pair that can be asserted at all -- `generatePdf()` writes straight to the response.
     */
    public function test_a_document_that_is_not_an_invoice_carries_no_invoice_footer(): void
    {
        $this->theShopsOwnContactDetails();

        $text = $this->textOfPdf((string) file_get_contents(
            self::storePdf(view: $this->aDocumentOf('A summary'), filePrefix: 'zz_summary_', filePostfix: 'one'),
        ));

        self::assertStringContainsString('A summary', $text, 'the document this case is about did not print');
        self::assertStringNotContainsString(
            self::COMPANY_PHONE,
            $text,
            'a document asked for with no type carries the invoice footer, so the condition is an assignment again',
        );
    }

    /** The other half of the same pair, so the fix cannot be read as the footer having been dropped from invoices. */
    public function test_an_invoice_carries_the_footer(): void
    {
        $this->theShopsOwnContactDetails();

        $text = $this->textOfPdf((string) file_get_contents(self::storePdf(
            view: $this->aDocumentOf('An invoice'),
            filePrefix: 'zz_invoice_',
            filePostfix: 'one',
            pdfType: 'invoice',
            requestFrom: 'web',
        )));

        self::assertStringContainsString(self::COMPANY_PHONE, $text, 'an invoice was printed without its footer');
    }

    /** `footerHtml()` asks getWebConfig() for the two lines it prints, and that reads the whole settings table through the cache. */
    private function theShopsOwnContactDetails(): void
    {
        if (!Schema::hasTable('business_settings')) {
            Schema::create('business_settings', static function (Blueprint $table): void {
                $table->id();
                $table->string('type')->nullable();
                $table->longText('value')->nullable();
                $table->timestamps();
            });
            $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists('business_settings'));
        }

        DB::table('business_settings')->insert([
            ['type' => 'company_phone', 'value' => self::COMPANY_PHONE],
            ['type' => 'company_email', 'value' => 'shop@example.com'],
        ]);
        Cache::flush();
    }

    /** The writers ask their view for nothing but `render()`, so a document is the shortest thing that answers it. */
    private function aDocumentOf(string $body): object
    {
        return new class ($body) {
            public function __construct(private readonly string $body)
            {
            }

            public function render(): string
            {
                return '<p>' . $this->body . '</p>';
            }
        };
    }

    /** @return array<int, string> */
    private static function phpFilesOf(string $directory): array
    {
        $files = [];
        $tree = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($directory)));
        foreach ($tree as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
