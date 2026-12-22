<?php

namespace Tests\Feature\Money;

use App\Services\Money\TheStoresExchangeRate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A seller's typed figure converted with `Convert::usd()` is refused where the store holds no rate, as its sibling converter's
 * callers already are.
 *
 * **The defect.** `Convert::usd()` turns a figure a seller typed into the base money every amount is stored in. Under the
 * multi-currency model the factor is `default_rate / usd_rate`, and the method carries `?? 1` on the USD rate but reads the
 * default currency's rate as a BARE array offset -- `Currency::find(getWebConfig(name: 'system_default_currency'))['exchange_rate']`.
 * A store whose `system_default_currency` names a currency with no row is therefore an offset taken on null, which PHP raises
 * through `HandleExceptions::handleError`, and then a division by a rate of zero. A 500 on the seller's form. The `?? 1` means a
 * missing USD row does NOT break this converter, where it does break its sibling -- see `aStoreWithNoUsableRate()` below.
 *
 * **The refusal is the one already settled.** Round 25 gave the OTHER converter of a typed figure,
 * `BackEndHelper::currency_to_usd()`, the question {@see TheStoresExchangeRate::isUsable()} and the refusal
 * `no_exchange_rate_is_recorded_for_this_store`, placed after the validator and before the write
 * ({@see AStoreWithNoUsableRateRefusesRatherThanConvertTest}). Its census reads a roster of four files and its anti-vacuity
 * asserts each still contains `BackEndHelper::currency_to_usd(`. `Convert::usd()`'s callers were outside that roster and asked
 * nothing, so the same store met the same 500 by the other door. They now ask the same question, in the same words, and this
 * file carries the SECOND roster, with its own anti-vacuity, rather than widening the first -- whose anti-vacuity is about a
 * different converter and would fail on every file added to it.
 *
 * **What is driven here and what is not, said plainly.** The four product halves -- seller API v2 and v3, add and update -- are
 * driven through their controllers in a store with no usable rate, and each is asserted to refuse and to write no row. The two
 * `shippingController::set_category_cost` halves and the two v3 coupon halves carry the identical guard in the identical place;
 * they are held by the census below rather than driven, because each needs a world of its own and the refusal is the same three
 * lines. That is a weaker proof for those four and is recorded as such.
 *
 * **Two call sites deliberately left alone**, both already recorded: `WithdrawRequestService` is where the question was born and
 * asks it already, and `WalletPosting` records on purpose that `currencyConverter()` and `Convert::usd()` answer differently on a
 * zero rate.
 */
class TheConvertUsdWritersAskWhetherTheStoreHoldsARateTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    private const REFUSAL = 'No exchange rate is recorded for this store';

    /** The seller `CallsSellerProductApi::sellerRequest()` signs every request as. */
    private const SELLER = 5;

    private const THE_SHOPS_RATE = '3.75';

    /** The product this seller owns, so an update case has one of its own to be refused about. */
    private int $sellersProduct;


    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createSellerTables();
        $this->theCurrenciesTable();
        DB::table('business_settings')->insert(['type' => 'currency_model', 'value' => 'multi_currency']);
        Cache::flush();
        $this->useTaxIncludedPrices();

        $this->sellersProduct = $this->insertCodedProduct(code: 'RATEHELD', extra: ['user_id' => self::SELLER, 'added_by' => 'seller']);
    }

    /**
     * Declared exactly as {@see \Tests\Support\BuildsFulfillmentSchema} declares it, which is the shape the fixture-fidelity guards
     * already read: the code-scope catalogue this file builds on has no `currencies`, and these cases are about nothing else.
     */
    private function theCurrenciesTable(): void
    {
        Schema::dropIfExists('currencies');
        Schema::create('currencies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('symbol', 20)->nullable();
            $t->string('code', 20)->nullable();
            $t->string('exchange_rate')->default(1);
            $t->boolean('status')->default(1);
            $t->timestamps();
        });
    }

    public function test_the_store_this_file_builds_is_one_that_cannot_convert(): void
    {
        $this->aStoreWithNoUsableRate();

        self::assertFalse(TheStoresExchangeRate::isUsable(), 'the world is not the one these cases are about');
    }

    public function test_the_v2_product_add_refuses_and_writes_no_row(): void
    {
        $this->aStoreWithNoUsableRate();
        $before = $this->howManyProducts();

        $this->assertRefused($this->v2AddAnswer('RATE100', $this->theFiguresTheValidatorWants()));

        self::assertSame($before, $this->howManyProducts(), 'a product was written at a rate the store does not hold');
    }

    public function test_the_v2_product_update_refuses_and_changes_no_row(): void
    {
        $this->aStoreWithNoUsableRate();

        $before = $this->theStoredPrice();

        $this->assertRefused($this->v2UpdateAnswer($this->sellersProduct, 'RATE200', $this->theFiguresTheValidatorWants()));

        self::assertSame($before, $this->theStoredPrice(), 'the stored price was changed at a rate the store does not hold');
    }

    public function test_the_v3_product_add_refuses_and_writes_no_row(): void
    {
        $this->aStoreWithNoUsableRate();
        $before = $this->howManyProducts();

        $this->assertRefused($this->v3AddAnswer('RATE300', [], $this->theFiguresTheValidatorWants()));

        self::assertSame($before, $this->howManyProducts(), 'a product was written at a rate the store does not hold');
    }

    public function test_the_v3_product_update_refuses_and_changes_no_row(): void
    {
        $this->aStoreWithNoUsableRate();

        $before = $this->theStoredPrice();

        $this->assertRefused($this->v3UpdateAnswer($this->sellersProduct, 'RATE400', [], $this->theFiguresTheValidatorWants()));

        self::assertSame($before, $this->theStoredPrice(), 'the stored price was changed at a rate the store does not hold');
    }

    public function test_with_both_rows_in_place_the_price_is_written_and_converted(): void
    {
        $this->aStoreThatCanConvert();

        $response = $this->v2AddAnswer('RATE500', $this->theFiguresTheValidatorWants());

        self::assertStringNotContainsString(self::REFUSAL, (string) $response->getContent(), 'a store that holds a rate was refused');
        self::assertSame(
            100.0,
            (float) DB::table('products')->where('code', 'RATE500')->value('unit_price'),
            'the typed 375 was not converted at the rate the store holds',
        );
    }

    public function test_under_a_single_currency_nothing_is_refused(): void
    {
        DB::table('business_settings')->where('type', 'currency_model')->update(['value' => 'single_currency']);
        Cache::flush();

        $response = $this->v2AddAnswer('RATE600', $this->theFiguresTheValidatorWants());

        self::assertStringNotContainsString(self::REFUSAL, (string) $response->getContent(), 'a store that never opted in was refused');
    }

    /**
     * The census: a file that converts a seller's typed figure with `Convert::usd()`, or by its present name `Convert::toStoredUnits()`, asks
     * whether the store holds a rate.
     */
    public function test_every_convert_usd_writer_asks_whether_the_store_can_convert(): void
    {
        $missing = [];

        foreach (self::THE_WRITERS_THROUGH_CONVERT_USD as $file) {
            if (!str_contains((string) file_get_contents(base_path($file)), 'TheStoresExchangeRate::isUsable()')) {
                $missing[] = $file;
            }
        }

        self::assertSame([], $missing, "A file writes a seller's typed money through Convert::usd() without asking whether the store holds a rate to convert at. Ask TheStoresExchangeRate::isUsable() after the validator and before the write, and refuse with no_exchange_rate_is_recorded_for_this_store, as its siblings do:\n" . implode("\n", $missing));
    }

    /** Anti-vacuity: the files the census reads still convert through this converter, so a pass means something. */
    public function test_the_files_the_census_reads_still_convert_through_convert_usd(): void
    {
        foreach (self::THE_WRITERS_THROUGH_CONVERT_USD as $file) {
            self::assertTrue(
                $this->convertsATypedFigure(path: base_path($file)),
                $file . ' no longer converts a typed figure this way, so the census above guards nothing',
            );
        }
    }

    /**
     * Anti-vacuity on the roster itself: every file under the seller APIs that converts with `Convert::usd()` or
     * `Convert::toStoredUnits()` is on it, so a writer added later cannot escape the census by not being listed.
     */
    public function test_the_roster_names_every_seller_api_file_that_converts_this_way(): void
    {
        $found = [];

        foreach (glob(base_path('app/Http/Controllers/RestAPI/v*/seller/*.php')) ?: [] as $path) {
            if ($this->convertsATypedFigure(path: $path)) {
                $found[] = str_replace(base_path() . '/', '', $path);
            }
        }

        sort($found);
        $roster = array_values(array_filter(self::THE_WRITERS_THROUGH_CONVERT_USD, static fn (string $f): bool => str_contains($f, 'RestAPI/')));
        sort($roster);

        self::assertSame($roster, $found, 'a seller API file converts a typed figure with Convert::usd() and is not on the roster the census reads');
    }

    /** By either name of the one conversion. */
    private function convertsATypedFigure(string $path): bool
    {
        $source = (string) file_get_contents($path);

        return str_contains($source, 'Convert::usd(') || str_contains($source, 'Convert::toStoredUnits(');
    }

    /** Every file that turns a seller's typed figure into base money with `Convert::usd()` and writes it. */
    private const THE_WRITERS_THROUGH_CONVERT_USD = [
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
        'app/Http/Controllers/RestAPI/v2/seller/shippingController.php',
        'app/Http/Controllers/RestAPI/v3/seller/CouponController.php',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
        'app/Http/Controllers/RestAPI/v3/seller/shippingController.php',
    ];

    private function assertRefused(JsonResponse $response): void
    {
        self::assertSame(403, $response->getStatusCode(), 'the request was not refused');
        self::assertStringContainsString(self::REFUSAL, (string) $response->getContent(), 'it was refused for some other reason');
    }

    /** The figures each validator asks for, so that the only thing left to refuse is the rate. */
    private function theFiguresTheValidatorWants(): array
    {
        return ['unit_price' => 375, 'current_stock' => 5, 'brand_id' => 1, 'purchase_price' => 0];
    }

    /** The price of the seller's own product, as the engine holds it. */
    private function theStoredPrice(): string
    {
        return (string) DB::table('products')->where('id', $this->sellersProduct)->value('unit_price');
    }

    private function howManyProducts(): int
    {
        return (int) DB::table('products')->count();
    }

    /**
     * The store these cases are about: its `system_default_currency` names a currency row that is not there.
     *
     * NOT the same store as `BackEndHelper::currency_to_usd()`'s, and that difference is the whole reason this is a second file.
     * `currency_to_usd()` reads the USD rate as a bare `->first()->exchange_rate`, so a MISSING USD ROW breaks it. `Convert::usd()`
     * reads the same rate as `->first()->exchange_rate ?? 1`, and `??` suppresses the property-on-null, so a missing USD row leaves it
     * converting happily at 1. What it has no guard for is the OTHER read, `Currency::find(...)['exchange_rate']`, taken as a bare array
     * offset. Driving the first world measured 200s and a written row, which corrected this file's own first reading of the defect.
     *
     * {@see TheStoresExchangeRate::isUsable()} answers false for BOTH stores, which is why one question serves both converters: it reads
     * each rate with `->value('exchange_rate')` and requires both to be above zero.
     */
    private function aStoreWithNoUsableRate(): void
    {
        DB::table('currencies')->insert(['id' => 1, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => '1', 'status' => 1]);
        DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => '9']);
        Cache::flush();
    }

    private function aStoreThatCanConvert(): void
    {
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => '1', 'status' => 1],
            ['id' => 2, 'name' => 'Saudi Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => self::THE_SHOPS_RATE, 'status' => 1],
        ]);
        DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => '2']);
        Cache::flush();
    }
}
