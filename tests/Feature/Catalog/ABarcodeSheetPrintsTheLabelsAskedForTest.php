<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\Vendor\Product\ProductController as VendorProductController;
use App\Models\Seller;
use App\Services\ProductBarcodeSheetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Both panels' barcode screens built their sheet with `range(1, $request->limit ?? 4)` behind one guard, `$request['limit'] > 270`, and that
 * guard let through every figure that is not a number of labels. Measured on this tree before the fix, by calling `range()` with what the
 * screens hand it:
 *
 *  - `limit=0` printed TWO labels counting DOWN, numbered 1 and 0, because `range(1, 0)` descends;
 *  - `limit=-5` printed SEVEN, numbered 1 down to -5;
 *  - `limit=` (the form's own box, cleared) printed two and raised `range(): Argument #2 ($end) must not be empty, casted to 0`;
 *  - `limit=0x10` printed two and raised two more warnings;
 *  - `limit=2.9` printed two labels numbered as FLOATS;
 *  - `limit=abc` was refused, but only by the accident of PHP 8 string comparison: `'abc' > '270'` is true.
 *
 * The two seller API routes that hand out a signed sheet never had this hole, because they ask `ProductBarcodeSheetService` instead:
 * `isAllowedQuantity()` is `filter_var(FILTER_VALIDATE_INT, min_range 1, max_range 270)`, which is the ceiling AND a floor AND a whole
 * number. The panels ask the same service now, through `labelsAsked()`, which adds the one thing a screen has that a route has not: the page
 * of four it has printed since the first commit when nobody said how many. So the rule is declared once for all four screens.
 *
 * The panels' refusal is worded for what it refuses now. `you_can_not_generate_more_than_270_barcode` was true of 500 and a lie about 0, and
 * it was in no language file in any spelling; the two screens say `please_enter_from_1_to_270`, which is the seller app's OWN key for this
 * refusal, with the Arabic that app already carries.
 *
 * The two API routes are deliberately left exactly as they were, body and all: `Tests\Feature\Security\SellerApiBarcodeSheetTest` pins
 * both, and the statement at the foot of this class says why and will go red if either is changed without that test being changed first.
 */
class ABarcodeSheetPrintsTheLabelsAskedForTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    private const ADMIN_PRODUCT = 1;

    private const SELLER = 9;

    private const SELLERS_PRODUCT = 5;

    private const PANELS = [
        'app/Http/Controllers/Admin/Product/ProductController.php',
        'app/Http/Controllers/Vendor/Product/ProductController.php',
    ];

    private const ROUTES_THAT_KEEP_THE_OLD_LIMIT_RULE = [
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
    ];

    /** Every figure measured above, and what a sheet may print for it. Null is a refusal. */
    private const FIGURES = [
        'nothing at all' => [null, 4],
        'an empty box' => ['', 4],
        'one label' => ['1', 1],
        'the default, asked for' => ['4', 4],
        'a full page' => ['21', 21],
        'one more than a page' => ['22', 22],
        'the most a sheet prints' => ['270', 270],
        'one more than the most' => ['271', null],
        'none' => ['0', null],
        'fewer than none' => ['-5', null],
        'part of a label' => ['2.9', null],
        'a word' => ['abc', null],
        'hexadecimal' => ['0x10', null],
        'scientific notation' => ['1e3', null],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->seedCatalog();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function refusal(): string
    {
        return translate('please_enter_from_1_to_270');
    }

    private int $toastsAlreadyShown = 0;

    /** The toasts the call that just ran left, which is not all of them: ToastMagic keeps every toast of the whole test. */
    private function toasts(): array
    {
        $messages = array_slice(session('laravel-toaster-magic::messages', []), $this->toastsAlreadyShown);
        $this->toastsAlreadyShown += count($messages);

        return array_map(
            static fn (array $message): array => ['type' => $message['type'], 'message' => $message['message']],
            $messages,
        );
    }

    /** @return array{0: mixed, 1: array} the screen's answer and the toasts it left */
    private function askTheAdminScreenFor(?string $limit): array
    {

        $answer = app(AdminProductController::class)->getBarcodeView(
            Request::create('/admin/products/barcode', 'GET', $limit === null ? [] : ['limit' => $limit]),
            self::ADMIN_PRODUCT,
            app(ProductBarcodeSheetService::class),
        );

        return [$answer, $this->toasts()];
    }

    /** @return array{0: mixed, 1: array} the screen's answer and the toasts it left */
    private function askTheVendorScreenFor(?string $limit): array
    {
        $this->actingAs(Seller::find(self::SELLER), 'seller');

        $answer = app(VendorProductController::class)->getBarcodeView(
            Request::create('/vendor/products/barcode', 'GET', $limit === null ? [] : ['limit' => $limit]),
            self::SELLERS_PRODUCT,
            app(ProductBarcodeSheetService::class),
        );

        return [$answer, $this->toasts()];
    }

    /** The numbers printed on the sheet, read out of the chunks of 21 the screen builds. */
    private function labelsOn(View $sheet): array
    {
        return array_merge(...$sheet->getData()['barcodes']);
    }

    public function test_the_admin_screen_prints_the_labels_a_sheet_may_print_and_refuses_the_rest(): void
    {
        foreach (self::FIGURES as $what => [$limit, $labels]) {
            [$answer, $toasts] = $this->askTheAdminScreenFor($limit);

            if ($labels === null) {
                $this->assertTrue($answer->isRedirect(), "the admin screen printed a sheet for {$what}");
                $this->assertSame([['type' => 'warning', 'message' => $this->refusal()]], $toasts, "the admin screen did not name why it refused {$what}");
                continue;
            }

            $this->assertInstanceOf(View::class, $answer, "the admin screen refused {$what}, which a sheet may print");
            $this->assertSame([], $toasts, "the admin screen warned about {$what}, which a sheet may print");
            $this->assertSame(range(1, $labels), $this->labelsOn($answer), "the admin sheet for {$what} is not {$labels} labels numbered from one");
        }
    }

    public function test_the_vendor_screen_prints_the_labels_a_sheet_may_print_and_refuses_the_rest(): void
    {
        foreach (self::FIGURES as $what => [$limit, $labels]) {
            [$answer, $toasts] = $this->askTheVendorScreenFor($limit);

            if ($labels === null) {
                $this->assertTrue($answer->isRedirect(), "the vendor screen printed a sheet for {$what}");
                $this->assertSame([['type' => 'warning', 'message' => $this->refusal()]], $toasts, "the vendor screen did not name why it refused {$what}");
                continue;
            }

            $this->assertInstanceOf(View::class, $answer, "the vendor screen refused {$what}, which a sheet may print");
            $this->assertSame([], $toasts, "the vendor screen warned about {$what}, which a sheet may print");
            $this->assertSame(range(1, $labels), $this->labelsOn($answer), "the vendor sheet for {$what} is not {$labels} labels numbered from one");
        }
    }

    public function test_a_full_page_is_twenty_one_labels_and_the_next_label_starts_a_second_page(): void
    {
        [$onePage] = $this->askTheAdminScreenFor('21');
        [$twoPages] = $this->askTheAdminScreenFor('22');

        $pages = $twoPages->getData()['barcodes'];

        $this->assertCount(1, $onePage->getData()['barcodes']);
        $this->assertCount(2, $pages);
        $this->assertSame([22], $pages[1], 'the twenty-second label is alone on the second page');
    }

    public function test_the_rule_the_panels_ask_is_the_rule_the_seller_api_routes_ask(): void
    {
        $sheet = app(ProductBarcodeSheetService::class);

        foreach (self::FIGURES as $what => [$quantity, $labels]) {
            $this->assertSame($labels, $sheet->labelsAsked(quantity: $quantity), "labelsAsked() disagrees with the screens about {$what}");

            if ($quantity === null || $quantity === '') {
                $this->assertFalse(
                    $sheet->isAllowedQuantity(quantity: $quantity),
                    "a route that is told nothing has no default to fall back on, so {$what} is not a quantity it may print",
                );
                continue;
            }

            $this->assertSame(
                $labels !== null,
                $sheet->isAllowedQuantity(quantity: $quantity),
                "the API routes and the panel screens would answer {$what} differently",
            );
        }
    }

    public function test_the_default_is_the_number_the_form_puts_in_its_own_box(): void
    {
        $this->assertSame(4, ProductBarcodeSheetService::DEFAULT_LABELS);

        foreach (['admin-views', 'vendor-views'] as $panel) {
            $form = file_get_contents(resource_path("views/{$panel}/product/barcode.blade.php"));

            $this->assertStringContainsString(
                "value=\"{{ request('limit') ?? " . ProductBarcodeSheetService::DEFAULT_LABELS . ' }}"',
                $form,
                "the {$panel} form pre-fills a figure that is not the one its own screen prints when the box is empty",
            );
            $this->assertStringContainsString('max="270"', $form, "the {$panel} form lets the browser offer a figure the screen will refuse");
        }
    }

    public function test_every_barcode_screen_asks_the_service_how_many_labels_it_may_print(): void
    {
        foreach (array_merge(self::PANELS, self::ROUTES_THAT_KEEP_THE_OLD_LIMIT_RULE) as $reader) {
            $this->assertMatchesRegularExpression(
                '/(isAllowedQuantity|labelsAsked)\(/',
                file_get_contents(base_path($reader)),
                "{$reader} hands out a barcode sheet without asking ProductBarcodeSheetService how many labels it may print",
            );
        }
    }

    public function test_a_panel_screen_does_not_spell_the_ceiling_for_itself(): void
    {
        foreach (self::PANELS as $panel) {
            $this->assertStringNotContainsString(
                '270',
                str_replace('please_enter_from_1_to_270', '', file_get_contents(base_path($panel))),
                "{$panel} spells the number of labels a sheet may print, which is ProductBarcodeSheetService's to say",
            );
        }
    }

    /**
     * The two seller API routes DO still spell 270, and on purpose: `Tests\Feature\Security\SellerApiBarcodeSheetTest` pins the older
     * `$request->limit > 270` clause and the exact body of its 403, because the app's error handler shows the message of a 403 while the 200
     * that clause used to answer with ends in a type error on the app's Download path. The clause reads a field the apps never send, so it
     * refuses nothing they ask -- but what an app that DID send one gets is characterised behaviour, not this pass's to change. This
     * statement is here so that the exception is a named one rather than a hole in the statement above it.
     */
    public function test_the_two_seller_api_routes_keep_the_old_limit_rule_that_their_own_test_pins(): void
    {
        foreach (self::ROUTES_THAT_KEEP_THE_OLD_LIMIT_RULE as $route) {
            $source = file_get_contents(base_path($route));

            $this->assertStringContainsString('limit', $source, "{$route} no longer reads the `limit` its own characterization test pins");
            $this->assertStringContainsString(
                'You can not generate more than 270 barcode',
                $source,
                "{$route} no longer answers the 403 body SellerApiBarcodeSheetTest pins; change that test first, with the apps in hand",
            );
        }
    }
}
