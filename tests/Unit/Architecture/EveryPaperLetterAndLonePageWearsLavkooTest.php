<?php

namespace Tests\Unit\Architecture;

use App\Services\Documents\Paper;
use App\Services\Notification\LetterLook;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ReflectionClassConstant;
use Tests\TestCase;

/** What leaves the site's own pages (letters, printed papers, the lone pages of a payment or an error) is drawn from one look and none of the old ones. */
class EveryPaperLetterAndLonePageWearsLavkooTest extends TestCase
{
    private const OLD_COLOURS = ['#0177cd', '#1455ac', '#006161', '#334257', '#377dff', '#2563eb', '#0d6efd', '#673ab7'];

    private const PRINTED = ['views/admin-views', 'views/vendor-views'];

    private const INVOICES = ['views/admin-views/order/invoice', 'views/vendor-views/order/invoice', 'themes/default/web-views/order/invoice'];

    private const LONE_PAGES = [
        'payment/myfatoorah-pending', 'payment/layouts/master', 'payment-methods/mtn-cash/payment',
    ];

    public function test_every_letter_is_written_in_the_lavkoo_frame(): void
    {
        $letters = collect(File::allFiles(resource_path('views/email-templates')))
            ->reject(fn ($file) => str_contains($file->getRelativePathname(), 'partials'));

        $this->assertGreaterThan(15, $letters->count());

        foreach ($letters as $letter) {
            $this->assertMatchesRegularExpression('/<x-letter|components\.letter|email-templates\./', $letter->getContents(), $letter->getRelativePathname());
            $this->assertNoOldColour($letter->getContents(), $letter->getRelativePathname());
        }
    }

    /** Several mail programs drop a style sheet, and all of them drop one that stands in the body: a letter carries its dress on each part, and the sheet in its head is for phones and dark screens. */
    public function test_a_letter_wears_its_dress_on_each_of_its_parts(): void
    {
        $views = collect(['views/email-templates', 'views/components/letter', 'views/admin-views/business-settings/email-template'])
            ->flatMap(fn (string $folder) => File::allFiles(resource_path($folder)));
        $asked = $views->flatMap(function ($view) {
            if (!str_ends_with($view->getPathname(), 'email-templates/partials/style.blade.php')) {
                $this->assertStringNotContainsString('<style', Str::after($view->getContents(), '<body'), $view->getRelativePathname());
            }
            preg_match_all("/LetterLook::(?:of|style)\(part: '([a-z-]+)'/", $view->getContents(), $parts);

            return $parts[1];
        })->unique();

        $this->assertGreaterThan(30, $asked->count());
        $this->assertSame([], $asked->diff(array_keys((new ReflectionClassConstant(LetterLook::class, 'STYLES'))->getValue()))->values()->all());
    }

    public function test_the_three_letters_of_an_order_take_their_figures_from_the_one_partial_that_reads_every_discount(): void
    {
        $templates = 'views/admin-views/business-settings/email-template/';

        foreach (['customer-mail-template/order-place', 'admin-mail-template/order-received', 'vendor-mail-template/order-received'] as $letter) {
            $this->assertStringContainsString('partials-design.order-figures', File::get(resource_path($templates . $letter . '.blade.php')), $letter);
        }

        $figures = File::get(resource_path($templates . 'partials-design/order-figures.blade.php'));
        foreach (['referral_discount', 'extra_discount', 'coupon_discount'] as $discount) {
            $this->assertStringContainsString("translate('{$discount}')", $figures);
        }
    }

    public function test_every_printed_report_is_on_the_lavkoo_paper(): void
    {
        $reports = collect(self::PRINTED)->flatMap(fn (string $folder) => File::allFiles(resource_path($folder)))
            ->filter(fn ($file) => str_ends_with($file->getFilename(), 'pdf.blade.php') && $file->getFilename() !== 'barcode-pdf.blade.php');

        $this->assertCount(12, $reports);

        foreach ($reports as $report) {
            $this->assertStringContainsString('<x-paper ', $report->getContents(), $report->getRelativePathname());
        }

        foreach (self::INVOICES as $invoice) {
            $words = File::get(resource_path($invoice . '.blade.php'));
            $this->assertStringContainsString('<x-paper.invoice', $words, $invoice);
            $this->assertStringNotContainsString('<style>', $words, $invoice);
        }
    }

    /** The goods of an order are the sum of each line's own price times its own quantity, never the sum of the prices times the sum of the quantities. */
    public function test_a_printed_order_adds_its_lines_one_by_one(): void
    {
        foreach (self::PRINTED as $folder) {
            $words = File::get(resource_path($folder . '/transaction/order_wise_pdf.blade.php'));
            $this->assertDoesNotMatchRegularExpression("/sum\\('price'\\)|sum\\('qty'\\)/", $words, $folder);
        }
    }

    public function test_a_lone_page_takes_its_look_from_the_one_partial(): void
    {
        foreach (self::LONE_PAGES as $page) {
            $words = File::get(resource_path("views/{$page}.blade.php"));
            $this->assertStringContainsString("@include('partials.plain-page.look')", $words, $page);
            $this->assertNoOldColour($words, $page);
        }
    }

    /** The field of the page that is not found is round in every theme, and a theme of straight corners put a straight button into it. */
    public function test_the_button_in_that_field_is_as_round_as_the_field(): void
    {
        $sheet = (string) file_get_contents(public_path('assets/lavkoo/css/areas/lone.css'));

        $this->assertMatchesRegularExpression('/\.lk-lone__search\{[^}]*border-radius:999px/', $sheet);
        $this->assertMatchesRegularExpression('/\.lk-lone__search \.lk-btn\{[^}]*border-radius:inherit/', $sheet);
    }

    public function test_only_the_paper_service_opens_a_sheet(): void
    {
        $opened = collect(File::allFiles(app_path()))
            ->filter(fn ($file) => preg_match('/new\s+\\\\?(Mpdf\\\\)?Mpdf\s*\(/', $file->getContents()) === 1)
            ->map(fn ($file) => $file->getRelativePathname())->values()->all();

        $this->assertSame(['Services/Documents/Paper.php'], $opened);
    }

    public function test_the_tills_receipt_has_a_logo_that_can_be_read_and_keeps_numbers_from_left_to_right(): void
    {
        $receipt = (string) file_get_contents(resource_path('views/partials/till/_receipt.blade.php'));

        $this->assertStringContainsString("getWebConfig(name: 'company_web_logo')", $receipt);
        foreach (['company_phone', "customer['phone']", 'strtotime(', "['couponDiscount']"] as $figure) {
            $this->assertMatchesRegularExpression('/<span dir="ltr">-?\{\{[^}]*' . preg_quote($figure, '/') . '/', $receipt, $figure);
        }
        $this->assertStringContainsString("@include('partials.till._receipt')", (string) file_get_contents(resource_path('views/admin-views/pos/order/invoice.blade.php')), 'the till of the platform prints the one receipt');
        $this->assertStringContainsString("@include('partials.till._receipt', ['shopOfTheSale' => \$shop ?? null])", (string) file_get_contents(resource_path('views/vendor-views/pos/order/invoice.blade.php')), 'the till of a shop prints the same receipt');
    }

    public function test_an_arabic_paper_carries_the_shops_own_typeface(): void
    {
        $sheet = Paper::sheet();
        $sheet->SetCompression(false);
        $sheet->WriteHTML('<p dir="rtl">الفاتورة LAVKOO</p>');
        preg_match_all('/\/BaseFont \/\w+\+([\w-]+)/', $sheet->Output('', 'S'), $typefaces);

        $this->assertSame(['Tajawal-Regular'], array_values(array_unique($typefaces[1])));
    }

    /** The rule that keeps the rows clear of the foot has to name the foot as well, or mPDF prints it on the first page alone. */
    public function test_the_foot_of_a_paper_stands_on_each_of_its_pages(): void
    {
        $sheet = Paper::sheet();
        $sheet->WriteHTML('<html><head>' . view('components.paper.style')->render() . '</head><body><htmlpagefooter name="paper">foot</htmlpagefooter><sethtmlpagefooter name="paper" value="on" show-this-page="1"/>'
            . str_repeat('<p>row</p>', 150) . '</body></html>');
        $sheet->Close();
        $feet = array_map(static fn (array $sides): string => trim($sides['O']['html'] ?? ''), $sheet->saveHTMLFooter);

        $this->assertGreaterThan(1, $sheet->page);
        $this->assertSame(array_fill(1, $sheet->page, 'foot'), $feet);
    }

    private function assertNoOldColour(string $words, string $where): void
    {
        foreach (self::OLD_COLOURS as $colour) {
            $this->assertStringNotContainsString($colour, strtolower($words), $where);
        }
    }
}
