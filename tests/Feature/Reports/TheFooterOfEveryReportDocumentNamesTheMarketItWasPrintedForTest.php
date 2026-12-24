<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\ExpenseTransactionReportController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\TransactionReportController as AdminTransactionReportController;
use App\Http\Controllers\Vendor\TransactionReportController as VendorTransactionReportController;
use App\Models\BusinessSetting;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\StorefrontBrand;
use ErrorException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Throwable;

/**
 * The shop's name, telephone and e-mail in the footer band of every report document, read the way the logo beside them was already read.
 *
 * Nine methods across four report controllers opened with the same four lines, and three of the four read the setting the short way:
 * `BusinessSetting::where('type', 'company_phone')->first()->value`. `first()` answers null for a row that is not there, reading `->value`
 * on null raises `E_WARNING`, and `HandleExceptions::handleError` turns that into an `ErrorException` -- so every one of the nine was a 500
 * on the FIRST LINE of the method, before a single figure was fetched, on any installation whose operator has not saved the website-setup
 * screen. Measured here before the change: nine methods, nine `ErrorException: Attempt to read property "value" on null`.
 *
 * The fourth line of each block already read `getWebConfig('company_web_logo')`, so the inconsistency was inside one block of four lines.
 *
 * WHY `getWebConfig()` AND NOT A NULL-SAFE QUERY, which is the opposite of the answer {@see \App\Services\Customer\CustomerWalletWriter}
 * needed one round earlier. The accessor answers from `Cache::remember(CACHE_BUSINESS_SETTINGS_TABLE, CACHE_FOR_3_HOURS, ...)`, so its
 * answer can be three hours old. A GATE ON MONEY must not be: an operator switching the wallet off would be ignored for up to three hours,
 * so that one reads `->value('value')`. A FOOTER BAND is a display. Three hours is nothing to it, and the accessor carries the thing a
 * direct query cannot: the per-market marketing identity of F-13.
 *
 * WHAT THAT BUYS, exactly, and it is not the same for the three fields. `company_name` is in {@see StorefrontBrand::FIELDS}; `company_phone`
 * and `company_email` are not. So a market that has overridden its brand was printing its own LOGO -- the view reads that through the
 * accessor itself -- above the PLATFORM's name in the copyright line of the very same page. That is the half-applied brand
 * `StorefrontBrand`'s own docblock names as "the kind of half-applied brand that reads as a mistake", and it was on nine documents. The
 * telephone and the e-mail are the platform's on purpose: F-13 gives a market its marketing name and its logos, and nothing else.
 *
 * AND ONE DEAD VARIABLE AT ALL NINE SITES. Every block computed `$company_web_logo` and handed it to its view, and NOT ONE of the nine
 * views reads it: each one calls `getWebConfig(name: 'company_web_logo')` for itself, or prints `company_web_logo_png` through
 * `getStorageImages()`, and the two expense summaries never had a `$companyLogo` at all. Nothing anywhere in `resources/`, `app/` or
 * `Modules/` reads the variable or `$data['company_web_logo']`, and none of the nine views `@include`s or `@extends` anything that could.
 * So the handover is gone with it, and with it nine `storageLink()` calls -- each of which stats the disk through `fileCheck()` -- made
 * once per document for a value nobody read.
 */
class TheFooterOfEveryReportDocumentNamesTheMarketItWasPrintedForTest extends TestCase
{
    private const PLATFORM_NAME = 'LAVKOO';

    private const PLATFORM_PHONE = '+966500000000';

    private const PLATFORM_EMAIL = 'support@lavkoo.test';

    private const KUWAITI_NAME = 'لافكو الكويت';

    /** The three fields the footer band of a report document prints, and that every one of the nine methods reads. */
    private const THE_FOOTERS_FIELDS = ['company_phone', 'company_email', 'company_name'];

    /** Every controller that prints a report document, so one written later in these files is scanned too. */
    private const THE_REPORT_CONTROLLERS = [
        'app/Http/Controllers/Vendor/TransactionReportController.php',
        'app/Http/Controllers/Admin/TransactionReportController.php',
        'app/Http/Controllers/Admin/ExpenseTransactionReportController.php',
        'app/Http/Controllers/Admin/ReportController.php',
    ];

    /**
     * Each document, by the method that prints it.
     *
     * @return array<string, array{0: class-string, 1: string}>
     */
    public static function theNineDocuments(): array
    {
        return [
            "the vendor's order transaction summary" => [VendorTransactionReportController::class, 'order_transaction_summary_pdf'],
            "the vendor's order-wise transaction" => [VendorTransactionReportController::class, 'pdf_order_wise_transaction'],
            "the vendor's order-wise expense" => [VendorTransactionReportController::class, 'pdf_order_wise_expense_transaction'],
            "the vendor's expense summary" => [VendorTransactionReportController::class, 'expense_transaction_summary_pdf'],
            "the operator's order transaction summary" => [AdminTransactionReportController::class, 'order_transaction_summary_pdf'],
            "the operator's order-wise transaction" => [AdminTransactionReportController::class, 'pdf_order_wise_transaction'],
            "the operator's order-wise expense" => [ExpenseTransactionReportController::class, 'generateOrderWiseExpenseTransactionPdf'],
            "the operator's expense summary" => [ExpenseTransactionReportController::class, 'generateExpenseTransactionSummaryPDF'],
            "the operator's earning report" => [ReportController::class, 'admin_earning_duration_download_pdf'],
        ];
    }

    /**
     * The crash itself, driven: a document asked for on an installation that has saved no contact details.
     *
     * Each of these methods goes on to want tables and a signed-in seller this case does not build, so each still raises -- what is
     * asserted is that WHAT IT RAISES IS NO LONGER THE FOOTER. Before the change all nine raised the footer's own
     * `Attempt to read property "value" on null` and reached nothing else at all;
     * {@see test_the_shape_these_methods_used_still_raises_on_the_same_table} is why that assertion is not vacuous.
     */
    #[DataProvider('theNineDocuments')]
    public function test_a_document_asked_for_before_the_shop_has_saved_its_contact_details_does_not_stop_at_the_footer(
        string $controller,
        string $method,
    ): void {
        $this->theSettingsTableWithNoContactDetails();

        $raised = null;

        try {
            app($controller)->{$method}(new Request());
        } catch (Throwable $e) {
            $raised = $e;
        }

        if ($raised instanceof Throwable) {
            self::assertStringNotContainsString(
                'Attempt to read property "value" on null',
                $raised->getMessage(),
                $controller . '::' . $method . ' still reads the footer off a row that is not there, so it is a 500 on its own first line',
            );
        }

        self::assertNull(
            getWebConfig(name: 'company_phone'),
            'the accessor these methods now use answers null for a setting with no row, rather than raising',
        );
    }

    /**
     * Anti-vacuity for the nine cases above: the shape they used raises on the very table those cases build.
     *
     * Written out rather than cited, because the whole family's cost is that this one line is a 500 and reads like a plain query.
     */
    public function test_the_shape_these_methods_used_still_raises_on_the_same_table(): void
    {
        $this->theSettingsTableWithNoContactDetails();

        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Attempt to read property "value" on null');

        /** @phpstan-ignore-next-line the point of this case is that this line raises */
        BusinessSetting::where('type', 'company_phone')->first()->value;
    }

    /** A market that shows its own brand prints its own name in the copyright line, which is the half F-13 gives it. */
    public function test_a_market_with_its_own_brand_has_its_own_name_in_the_footer(): void
    {
        $this->theSettingsTableWithTheShopsContactDetails();
        $this->giveKuwaitItsOwnBrand();

        $this->servingMarket('KW', function (): void {
            self::assertSame(self::KUWAITI_NAME, getWebConfig(name: 'company_name'), "Kuwait's own name, which the footer prints");
        });
        $this->servingMarket('SA', function (): void {
            self::assertSame(self::PLATFORM_NAME, getWebConfig(name: 'company_name'), 'and the default market is unchanged');
        });
    }

    /**
     * The other half of that, so the change cannot be read as "a market may override anything in the band".
     *
     * F-13 gives a market its marketing NAME and its LOGOS. The telephone and the e-mail a document prints stay the platform's, whatever
     * the market, because they are not fields a market may override -- and a reader who adds one to `StorefrontBrand::FIELDS` later will
     * find this case.
     */
    public function test_the_telephone_and_the_email_stay_the_platforms_in_every_market(): void
    {
        $this->theSettingsTableWithTheShopsContactDetails();
        $this->giveKuwaitItsOwnBrand(['company_name' => self::KUWAITI_NAME, 'company_phone' => '+96500000000']);

        $this->servingMarket('KW', function (): void {
            self::assertSame(self::PLATFORM_PHONE, getWebConfig(name: 'company_phone'), 'the telephone is not a field a market overrides');
            self::assertSame(self::PLATFORM_EMAIL, getWebConfig(name: 'company_email'), 'and neither is the e-mail');
        });

        self::assertNotContains('company_phone', StorefrontBrand::FIELDS, 'the telephone is not among the overridable fields');
        self::assertNotContains('company_email', StorefrontBrand::FIELDS, 'and neither is the e-mail');
        self::assertContains('company_name', StorefrontBrand::FIELDS, 'while the name is, which is what the case above prints');
    }

    /**
     * The source census, so a tenth document written in these files next year does not reach for the setting the short way.
     *
     * It is narrower than the shape deserves on purpose: the same read is still at twenty-odd other sites in this application, each
     * wanting its own answer -- a display wants this accessor, a money gate wants `->value('value')`. Widening this to the whole tree
     * belongs with the last of those, not with the first.
     */
    public function test_no_report_controller_reads_the_shops_identity_off_a_row_that_may_not_be_there(): void
    {
        $found = [];

        foreach (self::THE_REPORT_CONTROLLERS as $file) {
            foreach (explode("\n", $this->sourceOf($file)) as $index => $line) {
                if (preg_match('/BusinessSetting::[^;]*->first\(\)\s*->/', $line) === 1) {
                    $found[] = $file . ':' . ($index + 1) . ' ' . trim($line);
                }
            }
        }

        self::assertSame([], $found, "A report controller reads a setting off BusinessSetting::...->first(), which is null when the row is absent, so the document is a 500 on that line. Read it with getWebConfig(name: ...), which answers null instead of raising and carries the market's own identity (F-13):\n" . implode("\n", $found));
    }

    /** Anti-vacuity for the census: the four files are still the ones that print a footer band, and they still read all three fields. */
    public function test_the_files_scanned_still_print_the_footer_band(): void
    {
        foreach (self::THE_REPORT_CONTROLLERS as $file) {
            $source = $this->sourceOf($file);

            foreach (self::THE_FOOTERS_FIELDS as $field) {
                self::assertStringContainsString(
                    "getWebConfig(name: '" . $field . "')",
                    $source,
                    $file . ' no longer reads ' . $field . ' through the accessor, so the census above guards nothing',
                );
            }
        }
    }

    /** The dead half: the logo nothing read is gone from the controllers, and no view was reading it. */
    public function test_no_report_document_is_handed_a_logo_nothing_reads(): void
    {
        foreach (self::THE_REPORT_CONTROLLERS as $file) {
            self::assertStringNotContainsString(
                'company_web_logo',
                $this->sourceOf($file),
                $file . ' hands its view a company_web_logo again; every one of these views reads the setting for itself',
            );
        }
    }

    private function theSettingsTableWithNoContactDetails(): void
    {
        $this->theSettingsTable();
        DB::table('business_settings')->delete();
        $this->forget();
    }

    private function theSettingsTableWithTheShopsContactDetails(): void
    {
        $this->theSettingsTable();
        DB::table('business_settings')->delete();

        foreach ([
            'company_name' => self::PLATFORM_NAME,
            'company_phone' => self::PLATFORM_PHONE,
            'company_email' => self::PLATFORM_EMAIL,
        ] as $type => $value) {
            DB::table('business_settings')->insert(['type' => $type, 'value' => $value]);
        }

        $this->forget();
    }

    private function theSettingsTable(): void
    {
        if (Schema::hasTable('business_settings')) {
            return;
        }

        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists('business_settings'));
    }

    /** @param array<string, string>|null $fields */
    private function giveKuwaitItsOwnBrand(?array $fields = null): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        DB::table('business_settings')->updateOrInsert(
            ['type' => StorefrontBrand::SETTING_PREFIX . 'KW'],
            ['value' => json_encode($fields ?? ['company_name' => self::KUWAITI_NAME])],
        );
        $this->forget();
    }

    private function servingMarket(string $country, callable $callback): void
    {
        $context = new StorefrontContext(
            country: $country,
            currency: 'SAR',
            storefrontsEnabled: (bool) config('gcc.storefronts.enabled', false),
        );
        $context->serve(function () use ($callback): void {
            app(StorefrontBrand::class)->flush();
            $callback();
        });
        app(StorefrontBrand::class)->flush();
    }

    private function forget(): void
    {
        Cache::flush();
        clearWebConfigCacheKeys();
        app(StorefrontBrand::class)->flush();
    }

    private function sourceOf(string $file): string
    {
        $path = base_path($file);
        self::assertFileExists($path, $file . ' is not in the tree, so the census above reads nothing');

        return (string) file_get_contents($path);
    }
}
