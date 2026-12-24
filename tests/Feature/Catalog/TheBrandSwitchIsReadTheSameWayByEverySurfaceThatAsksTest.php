<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\RestAPI\v2\seller\ProductController as SellerProductController;
use App\Http\Controllers\Web\WebController;
use App\Models\BusinessSetting;
use ErrorException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\TestCase;
use Throwable;

/**
 * Whether this platform sells by brand is one switch, and the four surfaces that ask were a 500 for a platform that never set it.
 *
 * `product_brand` is written by the admin panel's business-setup screen and by nothing else -- no migration and no seeder creates the row.
 * Four reads asked for it the short way, `BusinessSetting::where('type', 'product_brand')->first()->value`, and `first()` answers null for
 * a row that is not there: reading `->value` on null raises E_WARNING, which `HandleExceptions::handleError` turns into an
 * `ErrorException`. MEASURED before the change, by driving all four: four methods, four
 * `ErrorException: Attempt to read property "value" on null`.
 *
 *   - `Web/WebController::viewWishlist`  -- the wishlist page, where the flag decides whether a line shows its brand;
 *   - `Web/WebController::deleteWishlist` -- the same flag, read again after the row is removed;
 *   - `RestAPI/v2/seller/ProductController::add_new` and `::update` -- where the flag is a REFUSAL: with the switch on, a product posted
 *     with no `brand_id` is refused `Brand is required!`.
 *
 * The remedy is `getWebConfig(name: 'product_brand')`, the reading `WebController` ALREADY uses for this very setting, 1,084 lines above
 * the first of the two it did not: `getAllBrandsView()` reads it through the accessor and puts the answer in the session. So this is the
 * one file disagreeing with itself, and a seller API agreeing with the half of it that was wrong.
 *
 * WHY THE ACCESSOR AND NOT A NULL-SAFE QUERY, which is the answer a money gate takes two commits earlier: `getWebConfig()` answers from a
 * three-hour whole-table cache. A gate on MONEY must not read a snapshot. A DISPLAY FLAG and a FORM REFUSAL both tolerate it -- an
 * operator who turns brands on and waits three hours for a seller's form to ask for one is not losing money -- and the accessor is what
 * every other reader of this setting in the application already uses.
 *
 * THE TRUTHINESS IS UNCHANGED, measured rather than assumed, because all four sites compare the answer loosely. `shapeWebConfigValue()`
 * json_decodes: `'1'` becomes int 1 and `'0'` becomes int 0, both of which are exactly as truthy as the raw strings were. A row that is
 * not there becomes null, which is falsy -- so a platform that never set the switch now REQUIRES NO BRAND, where it used to answer 500.
 * That is the correct reading of an unset switch and the one `getAllBrandsView` has always taken.
 *
 * `product_brand` is NOT in `StorefrontBrand::FIELDS`, so unlike the report footers of f198d49d there is no per-market identity to
 * restore here. The gain is the crash and the one reading.
 */
class TheBrandSwitchIsReadTheSameWayByEverySurfaceThatAsksTest extends TestCase
{
    use BuildsFulfillmentSchema;

    private const TOKEN = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private const SELLER = 7;

    private const THE_PRODUCT_BEING_EDITED = 5;

    /** The reading every surface that asks for this switch now takes. */
    private const THE_READING = "getWebConfig(name: 'product_brand')";

    /** Every file that asks whether this platform sells by brand. */
    private const THE_SURFACES = [
        'app/Http/Controllers/Web/WebController.php',
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();

        // The seller API's product halves read the vendor tax system out of the cache before they reach anything this case is about.
        foreach (['with_vat', 'no_vat'] as $kind) {
            Cache::put('tax_system_type_vendor_' . $kind, ['SystemTaxVat' => null, 'SystemTaxVatType' => 'order_wise', 'is_included' => 0, 'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect()], 60);
        }

        $this->theSellerOfTheToken();
        $this->theWishlistTable();
        $this->theTwoProductColumnsTheSharedSchemaDoesNotDeclare();

        // The whole point of every case here: the switch has NO ROW. Nothing in this world writes one.
        DB::table('business_settings')->where('type', 'product_brand')->delete();
        Cache::flush();
    }

    /**
     * Each surface that asks for the switch, by the method that asks.
     *
     * @return array<string, array{0: class-string, 1: string, 2: bool}> controller, method, whether it takes a product id
     */
    public static function theSurfacesThatAsk(): array
    {
        return [
            'the wishlist page' => [WebController::class, 'viewWishlist', false],
            'removing a line from the wishlist' => [WebController::class, 'deleteWishlist', false],
            "the seller app's product add" => [SellerProductController::class, 'add_new', false],
            "the seller app's product update" => [SellerProductController::class, 'update', true],
        ];
    }

    /**
     * The crash, driven on a platform that never saved the switch.
     *
     * Two of the four go on to want tables or fields this world does not build, so each may still raise -- what is asserted is that WHAT
     * IT RAISES IS NO LONGER THE SWITCH. Before the change all four raised the switch's own
     * `Attempt to read property "value" on null`, and {@see test_the_shape_these_surfaces_used_still_raises_on_the_same_table} is why
     * that assertion is not vacuous.
     */
    #[DataProvider('theSurfacesThatAsk')]
    public function test_a_surface_that_asks_for_the_switch_before_it_was_ever_set_does_not_stop_on_it(
        string $controller,
        string $method,
        bool $takesAProductId,
    ): void {
        if ($takesAProductId) {
            $this->theProductBeingEdited();
        }

        $raised = null;

        try {
            $takesAProductId
                ? app($controller)->{$method}($this->aPostedProduct(), self::THE_PRODUCT_BEING_EDITED)
                : app($controller)->{$method}($this->aPostedProduct());
        } catch (Throwable $e) {
            $raised = $e;
        }

        if ($raised instanceof Throwable) {
            self::assertStringNotContainsString(
                'Attempt to read property "value" on null',
                $raised->getMessage(),
                $controller . '::' . $method . ' still reads the brand switch off a row that is not there, so it is a 500 for a platform that never set it',
            );
        }

        self::assertNull(
            getWebConfig(name: 'product_brand'),
            'the accessor these surfaces now use answers null for a switch with no row, rather than raising',
        );
    }

    /** Anti-vacuity for the four cases above: the shape they used raises on the very table those cases build. */
    public function test_the_shape_these_surfaces_used_still_raises_on_the_same_table(): void
    {
        self::assertSame(0, DB::table('business_settings')->where('type', 'product_brand')->count(), 'this world has no such row');

        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Attempt to read property "value" on null');

        /** @phpstan-ignore-next-line the point of this case is that this line raises */
        BusinessSetting::where('type', 'product_brand')->first()->value;
    }

    /** An unset switch asks for no brand, which is the reading `getAllBrandsView()` has always taken and the other three now take. */
    public function test_a_platform_that_never_set_the_switch_requires_no_brand(): void
    {
        $response = app(SellerProductController::class)->add_new($this->aPostedProduct(['brand_id' => null]));

        self::assertStringNotContainsString('Brand is required!', (string) $response->getContent(), 'an unset switch asked for a brand');
    }

    /** The other half, so the change cannot be read as the refusal having been dropped: with the switch on, the form still asks. */
    public function test_with_the_switch_on_a_product_posted_with_no_brand_is_still_refused(): void
    {
        DB::table('business_settings')->insert(['type' => 'product_brand', 'value' => '1']);
        Cache::flush();

        $response = app(SellerProductController::class)->add_new($this->aPostedProduct(['brand_id' => null]));

        self::assertStringContainsString('Brand is required!', (string) $response->getContent(), 'the switch is on and the form did not ask');
    }

    /** The source census, so a fifth surface written in these files does not reach for the switch the short way. */
    public function test_no_surface_reads_the_brand_switch_off_a_row_that_may_not_be_there(): void
    {
        $found = [];

        foreach (self::THE_SURFACES as $file) {
            foreach (explode("\n", $this->sourceOf($file)) as $index => $line) {
                if (preg_match("/BusinessSetting::[^;]*'product_brand'[^;]*->first\(\)\s*->/", $line) === 1) {
                    $found[] = $file . ':' . ($index + 1) . ' ' . trim($line);
                }
            }
        }

        self::assertSame([], $found, "A surface reads the brand switch off BusinessSetting::...->first(), which is null when the row is absent, so the page or the form is a 500 on that line. Read it with getWebConfig(name: 'product_brand'), as getAllBrandsView() in this same application already does:\n" . implode("\n", $found));
    }

    /** Anti-vacuity for the census: the files it reads are still the ones that ask, and they still ask through the accessor. */
    public function test_the_files_scanned_still_ask_for_the_switch(): void
    {
        foreach (self::THE_SURFACES as $file) {
            self::assertStringContainsString(
                self::THE_READING,
                $this->sourceOf($file),
                $file . ' no longer reads the brand switch through the accessor, so the census above guards nothing',
            );
        }
    }

    /** @param array<string, mixed> $overrides */
    private function aPostedProduct(array $overrides = []): Request
    {
        $request = Request::create('/api/v2/seller/products/add', 'POST', $overrides + [
            'name' => ['Guide'], 'description' => ['A guide'], 'lang' => ['en'],
            'category_id' => 1, 'product_type' => 'physical', 'unit' => 'pc',
            'images' => '[]', 'thumbnail' => 'a.webp', 'tax' => 0,
            'discount_type' => 'percent', 'unit_price' => 10, 'purchase_price' => 5, 'discount' => 0,
            'shipping_cost' => 0, 'code' => '123456789', 'minimum_order_qty' => 1,
        ]);
        $request->headers->set('authorization', 'Bearer ' . self::TOKEN);

        return $request;
    }

    private function theSellerOfTheToken(): void
    {
        if (!Schema::hasTable('sellers')) {
            Schema::create('sellers', function (Blueprint $table): void {
                $table->id();
                // `text`, which is what `2021_05_12_155401_add_auth_token_seller.php` declares. `string` first, and
                // `InlineTablesDoNotDivergeFurtherFromProductionTest` named the one divergence -- "the census is a ceiling, never a
                // target" is its own wording, so the remedy is production's type and not a census row.
                $table->text('auth_token')->nullable();
                $table->string('status')->nullable();
                $table->softDeletes();
            });
        }

        DB::table('sellers')->insert(['id' => self::SELLER, 'auth_token' => self::TOKEN, 'status' => 'approved']);
    }

    /**
     * `BuildsFulfillmentSchema` declares `meta_title` but neither `meta_description` nor `meta_image`, and the seller API's add writes
     * all three. Added here rather than in the shared helper, which forty-odd other cases build their worlds from: what is under test is
     * which READING the switch takes, and a case that cannot reach the insert cannot say the refusal did not fire.
     *
     * `string` for both, which is what `2021_08_07_190655_add_seo_columns_to_products.php` declares.
     */
    private function theTwoProductColumnsTheSharedSchemaDoesNotDeclare(): void
    {
        foreach (['meta_description', 'meta_image'] as $column) {
            if (!Schema::hasColumn('products', $column)) {
                Schema::table('products', function (Blueprint $table) use ($column): void {
                    $table->string($column)->nullable();
                });
            }
        }
    }

    private function theWishlistTable(): void
    {
        if (Schema::hasTable('wishlists')) {
            return;
        }

        Schema::create('wishlists', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->timestamps();
        });
    }

    private function theProductBeingEdited(): void
    {
        foreach (['digital_product_variations', 'product_seos'] as $related) {
            if (!Schema::hasTable($related)) {
                Schema::create($related, function (Blueprint $table): void {
                    $table->id();
                    $table->unsignedBigInteger('product_id')->nullable();
                });
            }
        }

        DB::table('products')->insert([
            'id' => self::THE_PRODUCT_BEING_EDITED, 'user_id' => self::SELLER, 'added_by' => 'seller',
            'code' => '123456789', 'name' => 'Guide', 'thumbnail' => 'a.webp', 'images' => '[]',
        ]);
    }

    private function sourceOf(string $file): string
    {
        $path = base_path($file);
        self::assertFileExists($path, $file . ' is not in the tree, so the census above reads nothing');

        return (string) file_get_contents($path);
    }
}
