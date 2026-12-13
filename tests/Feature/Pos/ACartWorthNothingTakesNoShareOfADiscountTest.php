<?php

namespace Tests\Feature\Pos;

use App\Http\Controllers\RestAPI\v3\seller\POSCartController;
use App\Models\Seller;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A line's share of a cart-level discount, and the divisor nobody checked.
 *
 * The formula was written four times -- twice in `CartService::getCartSubtotalCalculation()`, which the panel tills and the sale writer
 * read their figures from, and twice in `RestAPI/v3/seller/POSCartController::getTaxAmountCart()`, the endpoint the seller app's till
 * calls to show a cashier the tax on a cart. All four were
 *
 *     ($cartLevelAmount * $lineSubtotal) / $cartDiscountedTotal
 *
 * and all four divided by that total with nothing checking it. A cart whose discounted total is zero is not exotic: one free line, a
 * clearance discount that takes a line's price to nothing, or -- on the seller app's till, where the quantity is posted -- a quantity of
 * zero. In PHP 8 that is a `DivisionByZeroError`, an `Error` and not an `Exception`, so no `catch (Exception)` on either path saw it.
 *
 * On the API path the numerator was unchecked too. `coupon_discount_amount` and `extra_discount` came straight off the request, and
 * `string * float` is a `TypeError`: a word in either was a 500 out of the same endpoint, and a negative figure in either was apportioned
 * across the lines without a word -- a discount that ADDS to what the tax is charged on.
 *
 * Both are closed in the places that own them. `CartService::aLinesShareOfACartDiscount()` is the one owner of the apportionment and
 * answers zero when there is nothing to take a share of, because a cart worth nothing takes no share of a discount. The endpoint also
 * refuses a figure that is not a figure at the door, in the shape this seller API family already refuses in
 * (`Helpers::validationErrorProcessor`, 403), so the cashier is told what is wrong rather than reading a 500 -- and `extra_discount_type`
 * is bounded to the closed pair the seller app's own radio sends, `amount` and `percent`
 * (`lib/features/pos/controllers/coupon_discount_controller.dart`), which is the pair `CartService` itself defaults to.
 *
 * The percentage branch keeps its own formula. It is per-line where the panel's is per-cart, and the two are equal by algebra: the panel
 * takes `p%` of `(total - coupon)` and apportions it by `lineSubtotal / total`, while the API takes `p%` of
 * `(lineSubtotal - lineCoupon)`, and `lineCoupon` is `coupon * lineSubtotal / total`. Both come to
 * `(p/100) * lineSubtotal * (total - coupon) / total`. It takes its coupon share from the owner, so the zero divisor is closed there too.
 */
final class ACartWorthNothingTakesNoShareOfADiscountTest extends PosTillTestCase
{
    public function test_a_cart_whose_discounted_total_is_zero_takes_no_share_rather_than_dividing_by_it(): void
    {
        $share = app(CartService::class)->aLinesShareOfACartDiscount(cartLevelAmount: 25, lineSubtotal: 0, cartSubtotal: 0);

        $this->assertSame(0.0, $share);
    }

    public function test_a_figure_that_is_not_a_figure_takes_no_share_rather_than_being_multiplied(): void
    {
        $share = app(CartService::class)->aLinesShareOfACartDiscount(cartLevelAmount: 'abc', lineSubtotal: 40, cartSubtotal: 100);

        $this->assertSame(0.0, $share);
    }

    public function test_a_line_takes_its_own_share_of_the_cart_when_there_is_one(): void
    {
        $service = app(CartService::class);

        $this->assertSame(10.0, $service->aLinesShareOfACartDiscount(cartLevelAmount: 25, lineSubtotal: 40, cartSubtotal: 100));
        $this->assertSame(15.0, $service->aLinesShareOfACartDiscount(cartLevelAmount: 25, lineSubtotal: 60, cartSubtotal: 100));
        $this->assertSame(25.0, $service->aLinesShareOfACartDiscount(cartLevelAmount: '25', lineSubtotal: 100, cartSubtotal: 100));
    }

    /** The shares of a whole cart add up to the discount the cart was given, which is the only thing apportioning has to do. */
    public function test_the_shares_of_a_cart_add_up_to_the_discount_it_was_given(): void
    {
        $service = app(CartService::class);
        $lines = [40, 35, 25];

        $shares = array_map(
            static fn (int $line): float => $service->aLinesShareOfACartDiscount(cartLevelAmount: 30, lineSubtotal: $line, cartSubtotal: 100),
            $lines,
        );

        $this->assertEqualsWithDelta(30.0, array_sum($shares), 0.000001);
    }

    /** @return array<string, array{string, mixed}> */
    public static function figuresTheTillMayNotPost(): array
    {
        return [
            'a word as the coupon amount'      => ['coupon_discount_amount', 'abc'],
            'a negative coupon amount'         => ['coupon_discount_amount', '-25'],
            'a word as the extra discount'     => ['extra_discount', 'abc'],
            'a negative extra discount'        => ['extra_discount', '-25'],
            'a discount type of its own'       => ['extra_discount_type', 'flat'],
        ];
    }

    #[DataProvider('figuresTheTillMayNotPost')]
    public function test_the_tax_endpoint_refuses_a_cart_level_figure_that_is_not_one(string $field, mixed $value): void
    {
        $answer = $this->askForTheTaxOnACart([$field => $value]);

        $this->assertSame(403, $answer->getStatusCode(), "the till took `{$value}` as a {$field}");
        $this->assertStringContainsString($field, json_encode($answer->getData(true), JSON_THROW_ON_ERROR));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function figuresTheTillMayPost(): array
    {
        return [
            'nothing at all'            => [[]],
            'a coupon and no extra'     => [['coupon_discount_amount' => 25]],
            'an extra discount by value' => [['extra_discount' => 10, 'extra_discount_type' => 'amount']],
            'an extra discount by share' => [['extra_discount' => 10, 'extra_discount_type' => 'percent']],
            'zero for both'             => [['coupon_discount_amount' => 0, 'extra_discount' => 0]],
        ];
    }

    #[DataProvider('figuresTheTillMayPost')]
    public function test_the_tax_endpoint_takes_the_figures_the_till_really_sends(array $posted): void
    {
        $answer = $this->askForTheTaxOnACart($posted);

        $this->assertSame(200, $answer->getStatusCode(), 'a figure the seller app sends was refused');
    }

    /**
     * The defect itself, over the endpoint's own cart branch: a cart worth nothing, with a discount to apportion across it.
     *
     * A line can be worth nothing without anything odd happening -- a free gift on the shelf at zero, a clearance discount that takes a
     * line's price to its whole value, or a quantity of zero, which this endpoint takes from the request and multiplies by. The cart's
     * discounted total is then zero, and that total was the divisor of both apportionments.
     */
    public function test_a_cart_of_free_lines_is_priced_rather_than_dividing_by_what_it_is_worth(): void
    {
        $this->shelfProduct(id: 31, stock: 5, till: self::VENDOR_TILL, price: 0.0);

        $answer = $this->askForTheTaxOnACart([
            'cart' => [$this->aTillLine(productId: 31)],
            'coupon_discount_amount' => 25,
            'extra_discount' => 10,
            'extra_discount_type' => 'amount',
        ]);

        $this->assertSame(200, $answer->getStatusCode());
    }

    /** The same cart, priced by the share branch, because the percentage branch takes its coupon share from the same owner. */
    public function test_a_cart_of_free_lines_is_priced_by_the_share_branch_too(): void
    {
        $this->shelfProduct(id: 32, stock: 5, till: self::VENDOR_TILL, price: 0.0);

        $answer = $this->askForTheTaxOnACart([
            'cart' => [$this->aTillLine(productId: 32)],
            'coupon_discount_amount' => 25,
            'extra_discount' => 10,
            'extra_discount_type' => 'percent',
        ]);

        $this->assertSame(200, $answer->getStatusCode());
    }

    /** A cart that IS worth something is still apportioned, so the guard above did not answer zero for every cart. */
    public function test_a_cart_worth_something_still_carries_the_discount_it_was_given(): void
    {
        $this->shelfProduct(id: 33, stock: 5, till: self::VENDOR_TILL, price: 100.0);

        $answer = $this->askForTheTaxOnACart([
            'cart' => [$this->aTillLine(productId: 33)],
            'coupon_discount_amount' => 25,
            'extra_discount' => 0,
        ]);

        $this->assertSame(200, $answer->getStatusCode());
        $this->assertSame(
            25.0,
            (float) ($answer->getData(true)['modified_cart'][0]['coupon_discount'] ?? 0),
            'the only line of a cart worth a hundred did not take the whole of its twenty-five discount',
        );
    }

    /** The line the seller app's till posts, with every key the endpoint reads off it. */
    private function aTillLine(int $productId, int $quantity = 1): array
    {
        return [
            'id' => $productId,
            'quantity' => $quantity,
            'variant' => null,
            'variant_key' => null,
            'digital_variation_price' => 0,
            'variation' => [],
        ];
    }

    /** One owner for the apportionment, so a fifth copy of the formula cannot arrive without this failing. */
    public function test_the_formula_is_written_once(): void
    {
        foreach (['app/Services/CartService.php', 'app/Http/Controllers/RestAPI/v3/seller/POSCartController.php'] as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\)\s*\/\s*\$totalDiscountedPrice/',
                (string) file_get_contents(base_path($file)),
                "{$file} divides by the cart's own total by hand, which is the DivisionByZeroError this class is about",
            );
        }

        $this->assertSame(
            1,
            preg_match_all(
                '/function aLinesShareOfACartDiscount/',
                (string) file_get_contents(base_path('app/Services/CartService.php')),
            ),
            'the apportionment has more than one owner',
        );
    }

    /**
     * The endpoint with no cart: everything after the refusal is skipped, which is what lets the refusals above be driven without a world.
     *
     * @param array<string, mixed> $posted
     */
    private function askForTheTaxOnACart(array $posted): JsonResponse
    {
        $request = Request::create('/api/v3/seller/pos/tax-amount-cart', 'POST', $posted);
        $request['seller'] = (new Seller())->forceFill(['id' => self::SELLER_ID]);
        $this->app->instance('request', $request);

        return app(POSCartController::class)->getTaxAmountCart($request);
    }
}
