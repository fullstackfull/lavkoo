<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\RestAPI\v3\seller\ClearanceSaleController;
use App\Http\Requests\Admin\ClearanceSaleSetupRequest;
use App\Models\Product;
use App\Models\StockClearanceProduct;
use App\Models\StockClearanceSetup;
use App\Services\ProductService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A clearance setup's type is one of the two words its own form offers.
 *
 * `stock_clearance_setups.discount_type` decides which branch every reader of a clearance row takes, and all three of them ask a
 * DIFFERENT question of it: `StockClearanceProductService` asks `!= 'flat'` for "an amount is required per product", the add path asks
 * `== 'flat'` to decide whether a per-product row is stored verbatim or overwritten with the setup's own percentage, and
 * `ProductService::validateStockClearanceProductDiscount()` asked `== 'product_wise'` before refusing to activate a stored flat amount
 * that is now above the product's price.
 *
 * Two of those three treat a third word as product-wise; the activation guard treated it as flat and skipped. Both panels' own form is a
 * closed pair of radios and the seller app sends the same two words, but `ClearanceSaleSetupRequest` asked only `required` and the seller
 * API's `updateConfigData()` asked for nothing at all -- so a plain POST wrote a third word, and then a flat per-product amount could be
 * activated above the product's price. That is the negative selling price
 * `AClearanceDiscountIsJudgedWhateverTheSetupTypeTest` closed on the write side, reachable again through the read side.
 *
 * Two things close it: the word is bounded at all three writers by `StockClearanceSetup::DISCOUNT_TYPES`, and the activation guard asks
 * `!= 'flat'`, which is how its own write side asks the same question -- so the two agree whatever the column holds.
 */
class AClearanceSetupTypeIsOneOfTheTwoTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    private const PLAIN_PRODUCT = 1;

    private const PRODUCT_WITH_VARIATIONS = 2;

    private const PRICE = 100;

    private const LOWEST_VARIATION_PRICE = 40;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->seedCatalog();
        Product::query()->whereKey(self::PLAIN_PRODUCT)->update(['unit_price' => self::PRICE, 'variation' => '[]']);
        Product::query()->whereKey(self::PRODUCT_WITH_VARIATIONS)->update([
            'unit_price' => self::PRICE,
            'variation' => json_encode([
                ['type' => 'small', 'price' => 60],
                ['type' => 'large', 'price' => self::LOWEST_VARIATION_PRICE],
            ]),
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public static function wordsThatAreNotASetupType(): iterable
    {
        yield 'a word from nowhere' => ['banana'];
        yield 'the right word in the wrong case' => ['Flat'];
        yield 'the right word with a trailing space' => ['flat '];
        yield 'the per-product vocabulary, which is a different column' => ['percentage'];
        yield 'the right word spelled with a hyphen' => ['product-wise'];
    }

    #[DataProvider('wordsThatAreNotASetupType')]
    public function test_both_panels_refuse_a_word_their_own_radios_do_not_offer(string $word): void
    {
        $refusal = $this->refusalOfTheSetupForm(['discount_type' => $word]);

        $this->assertArrayHasKey('discount_type', $refusal, 'the setup form accepted ' . var_export($word, true));
    }

    public function test_both_panels_still_accept_the_two_words_their_radios_offer(): void
    {
        foreach (StockClearanceSetup::DISCOUNT_TYPES as $word) {
            $this->assertArrayNotHasKey(
                'discount_type',
                $this->refusalOfTheSetupForm(['discount_type' => $word]),
                'the setup form refused ' . $word . ', which its own radios offer',
            );
        }
    }

    public function test_the_setup_form_still_asks_for_the_word_at_all(): void
    {
        $this->assertArrayHasKey('discount_type', $this->refusalOfTheSetupForm([]));
    }

    /** The form of a clearance never set up stands empty, so an empty discount is missing for all goods at once and not read where each has its own. */
    public function test_an_empty_discount_is_missing_for_one_discount_and_not_read_where_each_good_has_its_own(): void
    {
        $form = ['setup_by' => 'vendor', 'discount_amount' => null, 'offer_active_time' => 'always', 'clearance_sale_duration' => '12/01/2026 01:00:00 AM - 12/30/2026 01:00:00 AM'];

        $this->assertSame(['discount_amount'], array_keys($this->refusalOfTheWholeForm(['discount_type' => 'flat', ...$form])));
        $this->assertSame([], $this->refusalOfTheWholeForm(['discount_type' => 'product_wise', ...$form]));
    }

    #[DataProvider('wordsThatAreNotASetupType')]
    public function test_the_seller_api_refuses_a_word_the_app_never_sends(string $word): void
    {
        $this->expectException(ValidationException::class);

        app(ClearanceSaleController::class)->updateConfigData(
            Request::create('/api/v3/seller/clearance-sale/update-config', 'PUT', ['discount_type' => $word]),
        );
    }

    public function test_the_activation_guard_refuses_a_flat_amount_above_the_price_for_every_setup_that_is_not_flat(): void
    {
        foreach (['product_wise', 'banana'] as $setupType) {
            $this->assertFalse(
                $this->activationIsAllowed(setupType: $setupType, perProductType: 'flat', amount: self::PRICE + 50),
                'a setup of ' . $setupType . ' activated an amount above the product price',
            );
        }
    }

    public function test_the_activation_guard_reads_the_lowest_variation_price(): void
    {
        $this->assertFalse($this->activationIsAllowed(
            setupType: 'banana',
            perProductType: 'flat',
            amount: self::LOWEST_VARIATION_PRICE + 1,
            product: self::PRODUCT_WITH_VARIATIONS,
        ));
    }

    public function test_the_activation_guard_still_allows_an_amount_within_the_price(): void
    {
        $this->assertTrue($this->activationIsAllowed(setupType: 'product_wise', perProductType: 'flat', amount: self::PRICE - 50));
    }

    public function test_the_activation_guard_still_allows_a_flat_setup_whose_rows_carry_a_percentage(): void
    {
        $this->assertTrue($this->activationIsAllowed(setupType: 'flat', perProductType: 'percentage', amount: 20));
    }

    public function test_the_two_readers_of_the_column_now_ask_the_same_question(): void
    {
        $guard = file_get_contents(base_path('app/Services/ProductService.php'));
        $writeSide = file_get_contents(base_path('app/Services/StockClearanceProductService.php'));

        $this->assertStringContainsString("setup->discount_type != 'flat'", $guard);
        $this->assertStringNotContainsString("setup->discount_type == 'product_wise'", $guard);
        $this->assertStringContainsString("\$config->discount_type != 'flat'", $writeSide);
    }

    public function test_the_vocabulary_is_exactly_what_the_form_offers(): void
    {
        $this->assertSame(['flat', 'product_wise'], StockClearanceSetup::DISCOUNT_TYPES);

        foreach (['admin-views/deal', 'vendor-views/promotion'] as $panel) {
            $form = file_get_contents(base_path(
                'resources/views/' . $panel . '/clearance-sale/partials/_clearance-sale-offer-setup.blade.php',
            ));
            foreach (StockClearanceSetup::DISCOUNT_TYPES as $word) {
                $this->assertStringContainsString('value="' . $word . '" name="discount_type"', $form);
            }
            $this->assertSame(
                count(StockClearanceSetup::DISCOUNT_TYPES),
                substr_count($form, 'name="discount_type"'),
                $panel . ' offers a discount_type control this vocabulary does not cover',
            );
        }
    }

    public function test_the_three_writers_all_name_the_one_vocabulary(): void
    {
        foreach ([
            'app/Http/Requests/Admin/ClearanceSaleSetupRequest.php',
            'app/Http/Controllers/RestAPI/v3/seller/ClearanceSaleController.php',
        ] as $writer) {
            $this->assertStringContainsString(
                'Rule::in(StockClearanceSetup::DISCOUNT_TYPES)',
                file_get_contents(base_path($writer)),
                $writer . ' does not bound the word by the vocabulary',
            );
        }
    }

    private function refusalOfTheWholeForm(array $posted): array
    {
        $request = ClearanceSaleSetupRequest::create('/clearance-sale/update-config', 'POST', $posted);
        $request->setContainer(app())->setRedirector(app('redirect'));

        try {
            $request->validateResolved();
        } catch (ValidationException $refusal) {
            return $refusal->errors();
        }

        return [];
    }

    private function refusalOfTheSetupForm(array $posted): array
    {
        $validator = app('validator')->make($posted, (new ClearanceSaleSetupRequest())->rules());

        return $validator->errors()->toArray();
    }

    private function activationIsAllowed(
        string $setupType,
        string $perProductType,
        float $amount,
        int $product = self::PLAIN_PRODUCT,
    ): bool {
        $row = new StockClearanceProduct(['discount_type' => $perProductType, 'discount_amount' => $amount]);
        $row->setRelation('setup', new StockClearanceSetup(['discount_type' => $setupType]));
        $row->setRelation('product', Product::query()->findOrFail($product));

        return app(ProductService::class)->validateStockClearanceProductDiscount($row);
    }
}
