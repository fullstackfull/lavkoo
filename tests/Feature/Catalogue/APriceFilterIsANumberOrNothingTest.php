<?php

namespace Tests\Feature\Catalogue;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Catalogue\PriceFilter;
use App\Utils\Convert;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A price a customer browses between is a number or it is nothing at all, and the one range the screens refuse is actually refused.
 *
 * Eight lines of `which_posted_figures_no_rule_set_names.php` were one shape copied five times: two `when()` clauses that read
 * `min_price` and `max_price` straight off the request, in `ProductManager::getProductListData`,
 * `v3/seller/ProductController::theShopsOwnCatalogue`, and the three browsing screens' min-above-max check. Two things were wrong with
 * them, and neither throws, which is why nothing ever pointed at either.
 *
 * FIRST, a word was applied as zero rather than ignored. `'banana' != null` is true, and the converter the clause hands it to takes
 * `float|int|string|null` and answers `floatval('banana')`, which is 0.0. So `?max_price=banana` filtered on `unit_price <= 0` and showed
 * an empty catalogue on a shop full of products. In the other direction `'banana' > '5'` is TRUE -- a string comparison, 'b' against '5'
 * -- so a word in `min_price` made the three screens tell the customer that their minimum exceeded their maximum.
 *
 * SECOND, the refusal those screens state was discarded. All three ended it with a bare `redirect()->back();`, no `return`, so the toast
 * was queued and the method carried straight on to render the very range it had just refused. Same shape as the two code refusals the
 * panel's edit form declared and never applied.
 *
 * `App\Services\Catalogue\PriceFilter` is the one reader now. What a NUMBER means is unchanged on purpose: a `min_price` of 0 is still
 * ignored by each caller's own `> 0`, a `max_price` of 0 is still applied, and a negative figure still filters, because a storefront that
 * has behaved that way since the first commit is not something a bound-tightening commit should quietly redefine. Only the non-numeric
 * case moves, from zero to absent.
 *
 * Two of the five sites answer JSON and nothing else -- `getFlashDealsProducts` and `filterProductsAjaxResponse`, both declared
 * `: JsonResponse` -- so returning the redirect there would have been a TypeError, and a toast on a response nobody renders is invisible.
 * Their refusal is JSON unconditionally. Only `default_theme`, which really does render a page, returns the redirect.
 *
 * What is driven end to end here is the refusal: the AJAX endpoint's first statement, which needs no catalogue. What is measured rather
 * than driven is the word-as-zero half, because `getProductListData` builds publishing houses, authors and digital-product lists before
 * it reaches the clause, and standing that world up to watch a `where` clause not be added would cost more than it proves. So the reader
 * is driven exhaustively, the two PHP facts the defect rests on are measured rather than recalled, and a source census holds all five
 * sites to reading through the one reader, so a sixth copy cannot appear unbounded.
 */
class APriceFilterIsANumberOrNothingTest extends TestCase
{
    use RestoresLanguageFiles;

    private const AJAX_FILTER = '/ajax-filter-products';

    /** Every site that reads a price filter from a caller, and how many times it must name the one reader. */
    private const CALL_SITES = [
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => 4,
        'app/Http/Controllers/Web/ProductListController.php' => 2,
        'app/Http/Controllers/Web/ShopViewController.php' => 1,
        'app/Http/Controllers/Web/WebController.php' => 2,
        'app/Utils/ProductManager.php' => 4,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildTheSettingsEveryPriceReadAsks();
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, RecordHttpTelemetry::class,
            MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * The two tables a price read touches before it reaches any catalogue: `getWebConfig(name: 'currency_model')` is the first thing
     * both converters ask, and it reads `business_settings`. A single-currency store is the plain case and the one the measurements
     * in this class describe.
     */
    private function buildTheSettingsEveryPriceReadAsks(): void
    {
        foreach (['business_settings', 'currencies', 'guest_users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code');
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        // The storefront's own middleware files a guest against every anonymous visit, which the one driven route here goes through.
        Schema::create('guest_users', static function (Blueprint $table): void {
            $table->id();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });

        DB::table('business_settings')->insert([
            ['type' => 'currency_model', 'value' => 'single_currency', 'created_at' => now(), 'updated_at' => now()],
            ['type' => 'system_default_currency', 'value' => '1', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'US Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    /**
     * @return array<string, array{mixed, float|int|null}> what a caller sent, and the figure the reader answers
     */
    public static function theFiguresACallerCanSend(): array
    {
        return [
            'a word' => ['banana', null],
            'a figure with a word stuck to it' => ['5abc', null],
            'nothing at all' => ['', null],
            'absent' => [null, null],
            'an array' => [['5'], null],
            'a whole number as a string' => ['25', 25],
            'a whole number' => [25, 25],
            'a decimal as a string' => ['12.5', 12.5],
            'zero' => ['0', 0],
            'below zero' => ['-5', -5],
        ];
    }

    #[DataProvider('theFiguresACallerCanSend')]
    public function test_the_reader_answers_the_number_or_nothing(mixed $sent, float|int|null $expected): void
    {
        $this->assertSame($expected, PriceFilter::askedFor($sent));
    }

    /**
     * @return array<string, array{mixed, mixed, bool}> the two ends, and whether the screens refuse the pair
     */
    public static function theRangesACallerCanAskFor(): array
    {
        return [
            'the wrong way round' => [500, 10, true],
            'the wrong way round as strings' => ['500', '10', true],
            'the right way round' => [10, 500, false],
            'the same figure twice' => [100, 100, false],
            'a word as the minimum' => ['banana', 5, false],
            'a word as the maximum' => [5, 'banana', false],
            'two words' => ['banana', 'apple', false],
            'neither asked for' => [null, null, false],
            'only a minimum' => [100, null, false],
            'only a maximum' => [null, 100, false],
            'empty strings, which a form sends for an untouched box' => ['', '', false],
        ];
    }

    #[DataProvider('theRangesACallerCanAskFor')]
    public function test_only_two_numbers_the_wrong_way_round_are_refused(mixed $from, mixed $to, bool $refused): void
    {
        $this->assertSame($refused, PriceFilter::isTheWrongWayRound($from, $to));
    }

    /**
     * The two facts the first half of the defect rests on, measured here rather than recalled, because both read as surprising and a
     * reader of the register should not have to take either on trust.
     */
    public function test_a_word_was_a_price_of_zero_and_also_greater_than_a_price(): void
    {
        $this->assertTrue('banana' != null, 'the clause guarded on != null, which a word passes');
        $this->assertSame(0.0, (float) Convert::usdPaymentModule('banana', null), 'the converter answered zero for a word, so the filter became unit_price <= 0');
        $this->assertTrue('banana' > '5', "PHP compares a word to a figure as strings, so a word was 'greater' than the maximum");
        $this->assertFalse('5' > 'banana', 'and the same comparison the other way round was false, which is why a word in max_price was never refused');
    }

    public function test_the_ajax_endpoint_refuses_a_range_the_wrong_way_round(): void
    {
        $response = $this->postJson(self::AJAX_FILTER, ['min_price' => 500, 'max_price' => 10]);

        $response->assertOk();
        $this->assertSame(0, $response->json('success'));
        $this->assertNotEmpty($response->json('message'));
    }

    /**
     * The same endpoint, asked with a word: the pair is no longer "the wrong way round", because a word is not a price. Before the one
     * reader it answered the min-above-max refusal, which told the customer something that was not true about what they had typed.
     */
    public function test_the_ajax_endpoint_does_not_tell_a_customer_a_word_exceeds_their_maximum(): void
    {
        $response = $this->postJson(self::AJAX_FILTER, ['min_price' => 'banana', 'max_price' => 10]);

        $this->assertNotSame(
            0,
            $response->json('success'),
            'a word in the minimum box was still answered with "minimum should be less than maximum"',
        );
    }

    #[DataProvider('theCallSites')]
    public function test_every_site_reads_its_price_filter_through_the_one_reader(string $file, int $times): void
    {
        $source = (string) file_get_contents(base_path($file));

        $this->assertSame(
            $times,
            substr_count($source, 'PriceFilter::'),
            "{$file} does not read every price filter through App\\Services\\Catalogue\\PriceFilter",
        );
        $this->assertStringContainsString('use App\Services\Catalogue\PriceFilter;', $source, "{$file} uses the reader without importing it");
    }

    /** @return array<string, array{string, int}> */
    public static function theCallSites(): array
    {
        $sites = [];
        foreach (self::CALL_SITES as $file => $times) {
            $sites[$file] = [$file, $times];
        }

        return $sites;
    }

    /**
     * The census that keeps the family from re-growing: no site anywhere may compare or convert a posted `min_price` or `max_price`
     * without the reader standing between. A sixth copy pasted from one of the five goes red here on the day it is written.
     */
    public function test_no_site_compares_or_converts_a_posted_price_filter_without_the_reader(): void
    {
        $raw = [];
        $theReaderItself = base_path('app/Services/Catalogue/PriceFilter.php');
        foreach ($this->phpFilesOfTheApplication() as $file) {
            if ($file === $theReaderItself) {
                // Its own docblock quotes the clauses it replaced, which is the point of the docblock.
                continue;
            }
            $source = (string) file_get_contents($file);
            foreach (['min_price', 'max_price'] as $field) {
                $pattern = '/\$request\s*(?:->\s*' . $field . '\b|\[\s*[\'"]' . $field . '[\'"]\s*\])\s*(?:[<>]=?|[-+*\/]|!=|==)|'
                    . 'Convert::\w+\(\s*\$request\s*\[\s*[\'"]' . $field . '[\'"]/';
                if (preg_match($pattern, $source) === 1) {
                    $raw[] = str_replace(base_path() . '/', '', $file) . ' reads ' . $field . ' raw';
                }
            }
        }

        $this->assertSame([], $raw, implode("\n", [
            'A price filter a caller sent is compared or converted without going through PriceFilter:',
            ...$raw,
            'A word is not a price: read it with PriceFilter::askedFor(), or the pair with PriceFilter::isTheWrongWayRound().',
        ]));
    }

    /**
     * The second half of the defect, held shut: the screen that renders a page must RETURN its redirect, and the two that answer JSON
     * must not try to, because their signatures say `JsonResponse` and a redirect from one of them is a TypeError.
     */
    public function test_the_page_returns_its_refusal_and_the_json_endpoints_answer_json(): void
    {
        $productList = (string) file_get_contents(base_path('app/Http/Controllers/Web/ProductListController.php'));
        $shopView = (string) file_get_contents(base_path('app/Http/Controllers/Web/ShopViewController.php'));

        $this->assertSame(0, substr_count($productList, "            redirect()->back();\n"), 'a refusal in ProductListController builds a redirect and throws it away');
        $this->assertSame(0, substr_count($shopView, "            redirect()->back();\n"), 'a refusal in ShopViewController builds a redirect and throws it away');

        $this->assertStringContainsString('return redirect()->back();', $productList, 'default_theme no longer returns the refusal it states');
        $this->assertSame(1, substr_count($productList, 'return redirect()->back();'), 'only default_theme renders a page, so only it may answer with a redirect');
        $this->assertStringNotContainsString('return redirect()->back();', $shopView, 'filterProductsAjaxResponse is declared JsonResponse, so a redirect from it is a TypeError');
    }

    /** @return list<string> every PHP file of the application's own code, modules included */
    private function phpFilesOfTheApplication(): array
    {
        $files = [];
        foreach (['app', 'Modules'] as $root) {
            $directory = base_path($root);
            if (!is_dir($directory)) {
                continue;
            }
            /** @var \SplFileInfo $entry */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $entry) {
                if ($entry->isFile() && $entry->getExtension() === 'php') {
                    $files[] = $entry->getPathname();
                }
            }
        }

        return $files;
    }
}
