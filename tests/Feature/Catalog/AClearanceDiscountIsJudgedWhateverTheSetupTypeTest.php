<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Services\StockClearanceProductService;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A clearance discount is judged by its size whatever the shop's clearance setup is.
 *
 * `StockClearanceProductService::checkConditions()` and `checkAddConditions()` wrapped EVERY rule in
 * `if ($config->discount_type != 'flat')`, so with the shop's setup on `flat` neither of them judged anything. The price the shopper is
 * charged does not care about the setup: `getProductPriceByType(type: 'discounted_unit_price')` is `unit_price - discount_amount` read from
 * the per-product `stock_clearance_products` row, and there is no clamp in `app/Utils/currency.php` or in
 * `Helpers::getProductDiscount()`. So under a flat setup an amount above the product's price gave the product a negative selling price, and
 * a percentage above 100 did the same.
 *
 * The setup's type says where the discount COMES from -- one figure for the whole clearance, or one per product -- which is a reason to
 * require an amount per product, not a reason to accept any amount that is sent. So the "an amount is required" rule still belongs to a
 * `product_wise` setup, and every rule about the SIZE of an amount now applies whenever an amount was sent.
 *
 * The add path also refused nothing at zero: it read `< 0` while its message said
 * `Discount_amount_can_not_be_less_than_or_equal_to_zero`. It now refuses what it said it refused.
 *
 * ## A figure that is not a figure (added later, with the two ladders collapsed into one)
 *
 * Neither judge asked whether the amount WAS a number, and both then did arithmetic on it. `$amount <= 0` is false for `'abc'`, because
 * PHP 8 compares a non-numeric string with an integer by casting the INTEGER to a string and `'a'` sorts after `'0'`, so a word walked past
 * the zero refusal into whichever branch the discount type chose:
 *
 *   flat, no variations      `currencyConverter(amount: $amount) > $product->unit_price` -- and `currencyConverter(float|null $amount = 0)`
 *                            is typed, so this is `TypeError: Unsupported operand types`, an `Error` and not an `Exception`, which no
 *                            `catch (Exception)` sees: a 500 out of the judge that exists to refuse the figure.
 *   flat, with variations    `$amount > $lowestPrice` compared as TEXT, so the answer depends on the first character of the price.
 *   percentage               `$amount < 1 || $amount > 100` compared as text, which refused the word by accident and said it was outside
 *                            one and a hundred.
 *
 * Three screens reach both judges -- the admin panel's clearance screen, the vendor panel's, and the seller app's `API/v3` twin -- and only
 * the admin's had a guard of its own (`<= 0`, which a word passes). So one refusal in the judge closes all three, and each path keeps the
 * sentence it has always shown for a figure it will not take: the update path's `Discount_amount_can_not_be_less_than_zero` and the add
 * path's `Discount_amount_can_not_be_less_than_or_equal_to_zero`. No wording is invented, in any locale.
 *
 * The two ladders were the same twenty lines twice, differing only in how the amount is reached -- a scalar for one product, an array keyed
 * by product id for a page of them -- and in that one message key. They are one private method now, and the duplicate read of the discount
 * type is gone with them: the update path asked `isset($request->discount_type)`, PROPERTY access on a parameter declared `object|array`,
 * so an array request -- which the signature invites -- would have raised. Both now read it as an offset, which works for either.
 */
class AClearanceDiscountIsJudgedWhateverTheSetupTypeTest extends TestCase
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

    private function shopClearanceSetup(string $type): object
    {
        return (object) ['discount_type' => $type];
    }

    private function product(int $id): Product
    {
        return Product::query()->findOrFail($id);
    }

    private function answerOfTheUpdatePath(string $setupType, array $posted, int $product = self::PLAIN_PRODUCT): array
    {
        return app(StockClearanceProductService::class)->checkConditions(
            request: Request::create('/admin/clearance-sale/discount', 'POST', $posted),
            product: $this->product($product),
            config: $this->shopClearanceSetup($setupType),
        );
    }

    private function answerOfTheAddPath(string $setupType, array $posted, int $product = self::PLAIN_PRODUCT): array
    {
        return app(StockClearanceProductService::class)->checkAddConditions(
            request: Request::create('/admin/clearance-sale/add', 'POST', $posted),
            product: $this->product($product),
            config: $this->shopClearanceSetup($setupType),
        );
    }

    public function test_a_flat_setup_refuses_an_amount_above_the_products_price(): void
    {
        $answer = $this->answerOfTheUpdatePath('flat', ['discount_amount' => self::PRICE + 1, 'discount_type' => 'flat']);

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_can_not_be_greater_than_unit_price'), $answer['message']);
    }

    public function test_a_flat_setup_refuses_a_percentage_above_a_hundred(): void
    {
        $answer = $this->answerOfTheUpdatePath('flat', ['discount_amount' => 150, 'discount_type' => 'percentage']);

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_for_percentage_type_must_be_between_1_and_100'), $answer['message']);
    }

    public function test_a_flat_setup_refuses_an_amount_above_the_lowest_variation_price(): void
    {
        $answer = $this->answerOfTheUpdatePath(
            'flat',
            ['discount_amount' => self::LOWEST_VARIATION_PRICE + 1, 'discount_type' => 'flat'],
            self::PRODUCT_WITH_VARIATIONS,
        );

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_can_not_be_greater_than_any_variation_product_unit_price'), $answer['message']);
    }

    public function test_a_flat_setup_accepts_an_amount_the_product_can_carry(): void
    {
        $answer = $this->answerOfTheUpdatePath('flat', ['discount_amount' => self::PRICE - 1, 'discount_type' => 'flat']);

        $this->assertTrue($answer['status']);
    }

    public function test_a_flat_setup_asks_for_no_amount_per_product(): void
    {
        $answer = $this->answerOfTheUpdatePath('flat', ['discount_type' => 'flat']);

        $this->assertTrue($answer['status'], 'a flat setup carries the discount itself, so a missing per-product amount is not a refusal');
    }

    public function test_a_product_wise_setup_still_asks_for_an_amount(): void
    {
        $answer = $this->answerOfTheUpdatePath('product_wise', ['discount_type' => 'flat']);

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_can_not_be_empty'), $answer['message']);
    }

    public function test_a_product_wise_setup_still_judges_what_it_judged(): void
    {
        $this->assertFalse($this->answerOfTheUpdatePath('product_wise', ['discount_amount' => 0, 'discount_type' => 'flat'])['status']);
        $this->assertFalse($this->answerOfTheUpdatePath('product_wise', ['discount_amount' => self::PRICE + 1, 'discount_type' => 'flat'])['status']);
        $this->assertTrue($this->answerOfTheUpdatePath('product_wise', ['discount_amount' => 10, 'discount_type' => 'flat'])['status']);
    }

    public function test_the_add_path_refuses_zero_as_its_message_always_said_it_did(): void
    {
        $answer = $this->answerOfTheAddPath('product_wise', [
            'discount_amount' => [self::PLAIN_PRODUCT => 0],
            'discount_type' => [self::PLAIN_PRODUCT => 'flat'],
        ]);

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_can_not_be_less_than_or_equal_to_zero'), $answer['message']);
    }

    public function test_the_add_path_refuses_an_amount_above_the_price_under_a_flat_setup(): void
    {
        $answer = $this->answerOfTheAddPath('flat', [
            'discount_amount' => [self::PLAIN_PRODUCT => self::PRICE + 1],
            'discount_type' => [self::PLAIN_PRODUCT => 'flat'],
        ]);

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_can_not_be_greater_than_unit_price'), $answer['message']);
    }

    public function test_the_add_path_under_a_flat_setup_still_needs_no_amount(): void
    {
        $answer = $this->answerOfTheAddPath('flat', ['discount_type' => [self::PLAIN_PRODUCT => 'flat']]);

        $this->assertTrue($answer['status']);
    }

    public function test_the_add_path_under_a_product_wise_setup_still_asks_for_one(): void
    {
        $answer = $this->answerOfTheAddPath('product_wise', ['discount_type' => [self::PLAIN_PRODUCT => 'flat']]);

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_can_not_be_empty'), $answer['message']);
    }

    /** @return array<string, array{string, string}> the posted amount, and the discount type that chooses the branch it reaches */
    public static function amountsThatAreNotAFigure(): array
    {
        return [
            'a word, flat'                => ['abc', 'flat'],
            'a word, percentage'          => ['abc', 'percentage'],
            'a word with digits, flat'    => ['12abc', 'flat'],
            'a date, flat'                => ['2026-12-12', 'flat'],
            'a negative figure, flat'     => ['-7', 'flat'],
            'a negative figure, percent'  => ['-7', 'percentage'],
        ];
    }

    #[DataProvider('amountsThatAreNotAFigure')]
    public function test_the_update_path_refuses_an_amount_that_is_not_a_positive_figure(string $amount, string $type): void
    {
        $answer = $this->answerOfTheUpdatePath('product_wise', ['discount_amount' => $amount, 'discount_type' => $type]);

        $this->assertFalse($answer['status'], "`{$amount}` was taken as a {$type} discount");
        $this->assertSame(translate('Discount_amount_can_not_be_less_than_zero'), $answer['message']);
    }

    #[DataProvider('amountsThatAreNotAFigure')]
    public function test_the_add_path_refuses_an_amount_that_is_not_a_positive_figure(string $amount, string $type): void
    {
        $answer = $this->answerOfTheAddPath('product_wise', [
            'discount_amount' => [self::PLAIN_PRODUCT => $amount],
            'discount_type' => [self::PLAIN_PRODUCT => $type],
        ]);

        $this->assertFalse($answer['status'], "`{$amount}` was taken as a {$type} discount");
        $this->assertSame(translate('Discount_amount_can_not_be_less_than_or_equal_to_zero'), $answer['message']);
    }

    /** The word reached `currencyConverter(float|null)` through the branch a flat discount on a plain product chooses. */
    public function test_a_word_on_a_product_with_variations_is_refused_rather_than_compared_as_text(): void
    {
        $answer = $this->answerOfTheUpdatePath(
            'product_wise',
            ['discount_amount' => 'abc', 'discount_type' => 'flat'],
            self::PRODUCT_WITH_VARIATIONS,
        );

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_can_not_be_less_than_zero'), $answer['message']);
    }

    /** An ARRAY request is what both signatures declare, and the update path read the discount type as a property. */
    public function test_the_update_path_judges_an_array_request_as_it_judges_a_posted_one(): void
    {
        $answer = app(StockClearanceProductService::class)->checkConditions(
            request: ['discount_amount' => 150, 'discount_type' => 'percentage'],
            product: $this->product(self::PLAIN_PRODUCT),
            config: $this->shopClearanceSetup('product_wise'),
        );

        $this->assertFalse($answer['status']);
        $this->assertSame(translate('Discount_amount_for_percentage_type_must_be_between_1_and_100'), $answer['message']);
    }

    /** One judge for both paths, so a rule cannot be added to one and forgotten in the other. */
    public function test_one_method_judges_a_posted_clearance_discount(): void
    {
        $source = file_get_contents(base_path('app/Services/StockClearanceProductService.php'));

        $this->assertSame(
            1,
            preg_match_all('/Discount_amount_for_percentage_type_must_be_between_1_and_100/', $source),
            'the percentage window is written twice, so the two clearance paths can drift apart again',
        );
        $this->assertSame(
            1,
            preg_match_all('/currencyConverter\(amount:/', $source),
            'the typed converter is CALLED from two places, so one of them can be left unguarded',
        );
    }
}
