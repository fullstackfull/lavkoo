<?php

namespace Tests\Feature\Pos;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Both panels re-price a line the same two ways -- the quantity in the cart, and the variant in the quick view -- and this is
 * what each answers.
 *
 * `CartController::updateQuantity` and `CartController::getVariantPrice` are the same methods twice, and the differences are
 * the panel's product scope, the panel's cart partial, and TWO things that are not style:
 *
 *   - **a product that is not there.** The admin copies read the product with no scope and hand it straight on;
 *     `CartService::getQuantityAndUpdateTime()` and `getVariantData()` both take a NON-nullable `object $product`, so an id
 *     that matches no row is a TypeError -- a 500 -- at the admin till. The vendor copies ask `sellerProduct()` and refuse
 *     with `product_not_found` and a 404. The 404 is what both answer now, as it is at the add-to-cart since `4067d62c`.
 *   - **the cart's subtotal.** The admin copies answer with `productSubtotal` beside the rest; the vendor copies do not.
 *     Only `admin/pos-script.js` reads `data.productSubtotal` (it writes it into the quick view's chosen-price figure), and
 *     `vendor/pos-script.js` does not read the key at all, so the vendor till showed nothing different for the lack of it.
 *     Both panels send it now, which is additive and makes the two servers answer alike; it is not a message the vendor's
 *     cashier was missing.
 *
 * The vendor's scope at these two routes is driven by `Security\VendorPosOwnershipTest`; what is driven here is the rest of
 * the answer, from both panels' own routes, and it was written before the collapse.
 */
class TheTwoTillsRePriceALineAlikeTest extends PosTillTestCase
{
    private const PRODUCT = 901;

    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL]];
    }

    private function quantityUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/quantity-update' : '/vendor/pos/quantity-update';
    }

    private function variantPriceUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/get-variant-price' : '/vendor/pos/get-variant-price';
    }

    /** A counter with one line on it: 2 units at 100, out of a shelf of 10. */
    private function counterOf(string $till): string
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);

        return $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => 2, 'price' => 100.0]]);
    }

    private function linesOf(string $cartId): array
    {
        return array_values(array_filter((array) session($cartId), 'is_array'));
    }

    #[DataProvider('tills')]
    public function test_a_quantity_the_shelf_can_cover_is_written_to_the_line_and_answered_with_the_subtotal(string $till): void
    {
        $cartId = $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->quantityUrl($till), ['key' => self::PRODUCT, 'quantity' => 4]);

        $response->assertOk();
        $this->assertSame(1, (int) $response->json('quantityUpdate'));
        $this->assertNotNull($response->json('productSubtotal'), 'the cart subtotal the quick view prints');
        $this->assertSame(4, (int) $this->linesOf($cartId)[0]['quantity']);
        $this->assertStringContainsString(
            $till === self::ADMIN_TILL ? 'admin/pos' : 'vendor/pos',
            (string) $response->json('view'),
            'the panel renders its own cart partial',
        );
    }

    #[DataProvider('tills')]
    public function test_a_quantity_of_zero_is_refused_and_the_line_is_left_alone(string $till): void
    {
        $cartId = $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->quantityUrl($till), ['key' => self::PRODUCT, 'quantity' => 0]);

        $response->assertOk();
        $this->assertSame('zeroNegative', $response->json('upQty'));
        $this->assertSame(2, (int) $this->linesOf($cartId)[0]['quantity'], 'the line keeps the quantity it had');
    }

    /** @return array<string, array{0: mixed}> */
    public static function quantitiesThatAreNotAQuantity(): array
    {
        return [
            'a word'            => ['abc'],
            'a word after digits' => ['12abc'],
            'a date'            => ['2026-12-12'],
            'nothing at all'    => [''],
            'a fraction'        => [2.5],
            'a negative'        => [-4],
        ];
    }

    /**
     * A quantity that is not a whole number of units is refused, where a word was a 500 and a fraction was truncated.
     *
     * `!($request['quantity'] > 0)` caught a negative and a zero, and nothing else. PHP 8 compares a non-numeric string with an
     * integer as TEXT, so `'abc' > '0'` is TRUE and the word was treated as a quantity above zero -- straight into
     * `CartService::getQuantityAndUpdateTime()`, whose `$productQuantity - $request['quantity']` is `int - string`: a TypeError,
     * which is an `Error` and not an `Exception`, so nothing caught it. The raw posted value was also written into the line, so
     * a leading-numeric string such as `'12abc'` was stored as a string for the till calculator to multiply.
     */
    #[DataProvider('quantitiesThatAreNotAQuantity')]
    public function test_a_quantity_that_is_not_a_whole_number_of_units_is_refused(mixed $quantity): void
    {
        $cartId = $this->counterOf(self::VENDOR_TILL);

        $response = $this->actingAtTill(self::VENDOR_TILL)
            ->postJson($this->quantityUrl(self::VENDOR_TILL), ['key' => self::PRODUCT, 'quantity' => $quantity]);

        $response->assertOk();
        $this->assertSame('zeroNegative', $response->json('upQty'), "the till took `{$quantity}` as a quantity");
        $this->assertSame(
            2,
            (int) $this->linesOf($cartId)[0]['quantity'],
            'the line was changed by a quantity the till should have refused',
        );
    }

    #[DataProvider('tills')]
    public function test_a_quantity_the_shelf_cannot_cover_is_answered_as_a_shortfall(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->quantityUrl($till), ['key' => self::PRODUCT, 'quantity' => 40]);

        $response->assertOk();
        $this->assertLessThan(0, (int) $response->json('qty'), 'what the shelf is short by');
        $this->assertSame('physical', $response->json('productType'));
        $this->assertNotNull($response->json('productSubtotal'));
    }

    #[DataProvider('tills')]
    public function test_a_quantity_for_a_product_that_is_not_there_is_refused(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->quantityUrl($till), ['key' => 404404, 'quantity' => 2]);

        $response->assertNotFound()->assertJsonStructure(['message']);
    }

    #[DataProvider('tills')]
    public function test_the_variant_price_is_answered_with_the_subtotal(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->variantPriceUrl($till), ['id' => self::PRODUCT, 'quantity' => 1]);

        $response->assertOk();
        $this->assertSame(10, (int) $response->json('quantity'), 'the shelf');
        $this->assertNotNull($response->json('price'));
        $this->assertNotNull($response->json('productSubtotal'), 'the cart subtotal the quick view prints');
    }

    #[DataProvider('tills')]
    public function test_the_variant_price_of_a_product_that_is_not_there_is_refused(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->variantPriceUrl($till), ['id' => 404404, 'quantity' => 1]);

        $response->assertNotFound()->assertJsonStructure(['message']);
    }

    /** The server knows the shelf of every line and refuses with a message; the script holds no line to the shelf of another product and turns no number into one. */
    public function test_a_typed_quantity_reaches_the_server_as_it_was_typed(): void
    {
        $script = (string) file_get_contents(public_path('assets/back-end/js/pos-script.js'));

        $this->assertStringNotContainsString("input[name=\"product-qty\"]').attr('max'", $script);
        $this->assertStringContainsString('inputElement.value = val < min ? min : max;', $script);
        $this->assertDoesNotMatchRegularExpression('/"max"\)\) \|\| \d/', $script);
        $this->assertDoesNotMatchRegularExpression('/name="product-qty"[^>]* max=/', (string) file_get_contents(resource_path('views/partials/till/_bill.blade.php')));
    }
}
