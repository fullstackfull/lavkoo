<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Both panels' tills add a line to the cart with the same 130-line method, and this is what the two of them answer for it.
 *
 * `Admin\POS\CartController::addToCart` and `Vendor\POS\CartController::addToCart` are the same method twice. Diffed in sequence,
 * every difference between them is one of four kinds:
 *
 *   - the PRODUCT READ. The admin copy reads any product by id; the vendor copy reads the signed-in seller's own
 *     (`added_by` and `user_id`) and answers 404 `product_not_found` when there is none. That is the role, and
 *     `Security\VendorPosOwnershipTest` is what drives it at this route.
 *   - the VIEW. Each renders its own panel's `pos.partials._cart`, which is the right difference and the reason this test
 *     looks for the panel's own place-order form in the rendered half of each answer rather than comparing HTML.
 *   - the ORDER of two keys in one JSON literal (`inCartData` and `productCounts`), and one missing space.
 *   - ONE real line. The admin copy starts `$variations = []` and writes `$variations['color']` only `if (isset($colorName))`;
 *     the vendor copy writes it unconditionally, so a vendor line for a product with no colour carried `'color' => null`
 *     into the session and, through `OrderDetailsService`, into the sold line's `variation` JSON as `{"color":null}`.
 *     Measured on this branch before the collapse: the admin till recorded `[]` and the vendor till `['color' => null]` for
 *     the same colourless product. The admin rule is the one the rest of the code keeps -- `OrderManager` rebuilds a
 *     re-ordered line's variations as `json_encode([])` when there is neither colour nor choice -- so the collapse keeps the
 *     admin rule for both panels and `test_a_line_for_a_product_with_no_colour_records_no_colour_at_all` is the statement of
 *     it, red on the vendor side before this pass.
 *
 * Written as the characterization that lets the two copies become one: it drives each panel's OWN route, as the panel's
 * JavaScript posts to it, and pins the session line, the counts and the branch each answer comes from.
 */
class TheTwoTillsAddALineAlikeTest extends PosTillTestCase
{
    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL]];
    }

    /** One product per panel, on the shelf of the shop whose till is being driven. */
    private function shelfOf(string $till, int $stock = 10, float $price = 100.0, ?string $variation = null): int
    {
        $id = $till === self::ADMIN_TILL ? 861 : 862;
        $this->shelfProduct(id: $id, stock: $stock, till: $till, price: $price, variation: $variation);

        return $id;
    }

    /**
     * The session a fresh till page has: a walk-in cart, named and empty.
     *
     * @return array<string, mixed>
     */
    private function sessionOfAFreshCart(string $cartId = 'walk-in-customer-1'): array
    {
        return [SessionKey::CURRENT_USER => $cartId, SessionKey::CART_NAME => [$cartId]];
    }

    /** The lines of the cart the till keeps in the session, without the `add_to_cart_time` key beside them. */
    private function linesOf(mixed $cart): array
    {
        return array_values(array_filter((array) $cart, 'is_array'));
    }

    #[DataProvider('tills')]
    public function test_a_first_line_is_added_with_the_figures_and_the_counts_both_panels_answer(string $till): void
    {
        $id = $this->shelfOf($till);

        $added = $this->addToCartAtTill($till, ['id' => $id, 'quantity' => 2]);
        $this->assertSame(200, $added['http']);

        $lines = $this->linesOf($added['cart']);
        $this->assertCount(1, $lines);
        $this->assertSame($id, (int) $lines[0]['id']);
        $this->assertSame(2, (int) $lines[0]['quantity']);
        $this->assertSame(100.0, (float) $lines[0]['price']);
        $this->assertSame(0.0, (float) $lines[0]['discount']);
        $this->assertSame('physical', $lines[0]['productType']);
        $this->assertSame('', $lines[0]['variant'], 'no colour and no choice was posted');
        $this->assertSame([], $lines[0]['variations']);
        $this->assertSame(0, (int) $lines[0]['customerId'], 'a walk-in customer');
        $this->assertFalse($lines[0]['customerOnHold']);
    }

    #[DataProvider('tills')]
    public function test_the_answer_carries_the_counts_and_the_panels_own_cart_partial(string $till): void
    {
        $id = $this->shelfOf($till);

        $response = $this->actingAtTill($till)->withSession($this->sessionOfAFreshCart())
            ->post($this->addToCartUrl($till), ['id' => $id, 'quantity' => 2]);

        $response->assertOk();
        $json = $response->json();

        $this->assertSame([$id => 2], array_map('intval', $json['productCounts']), 'the counts the till shows over the product tile');
        $this->assertArrayHasKey('data', $json);
        $this->assertStringContainsString(
            $till === self::ADMIN_TILL ? 'admin/pos' : 'vendor/pos',
            $json['view'],
            "the rendered cart is the panel's own partial",
        );
    }

    #[DataProvider('tills')]
    public function test_a_second_add_of_the_same_product_replaces_the_line_rather_than_adding_another(string $till): void
    {
        $id = $this->shelfOf($till);
        $this->addToCartAtTill($till, ['id' => $id, 'quantity' => 2]);

        $response = $this->actingAtTill($till)->post($this->addToCartUrl($till), [
            'id' => $id, 'quantity' => 2, 'quantity_in_cart' => 5,
        ]);

        $response->assertOk();
        $response->assertJson(['data' => 1, 'inCartData' => 1, 'requestQuantity' => 5]);

        $lines = $this->linesOf(session('walk-in-customer-1'));
        $this->assertCount(1, $lines, 'the line was replaced, not doubled');
        $this->assertSame(5, (int) $lines[0]['quantity']);
    }

    #[DataProvider('tills')]
    public function test_a_quantity_of_zero_on_a_line_already_in_the_cart_is_refused_alike(string $till): void
    {
        $id = $this->shelfOf($till);
        $this->addToCartAtTill($till, ['id' => $id, 'quantity' => 2]);

        $response = $this->actingAtTill($till)->post($this->addToCartUrl($till), [
            'id' => $id, 'quantity' => 2, 'quantity_in_cart' => 0,
        ]);

        $response->assertOk();
        $response->assertJson(['data' => 'custom-error']);
        $this->assertSame(2, (int) $this->linesOf(session('walk-in-customer-1'))[0]['quantity'], 'the line is as it was');
    }

    /** @return array<string, array{0: mixed}> */
    public static function quantitiesThatAreNotAQuantity(): array
    {
        return [
            'a word'              => ['abc'],
            'a word after digits' => ['12abc'],
            'a date'              => ['2026-12-12'],
            'nothing at all'      => [''],
            'a fraction'          => [2.5],
            'a negative'          => [-4],
        ];
    }

    /**
     * The FIRST add of a quantity that is not a whole number of units, which had no check on it at all.
     *
     * The branch that updates a line already on the counter asked `$request['quantity'] <= 0`; the branch that adds a line the
     * counter does not hold asked nothing. So a negative first add was accepted and sat on the counter as a line worth negative
     * money, and a word reached `CartService::checkCurrentStock(..., int $quantity)`, which is a TypeError on a word and
     * therefore a 500 out of the till. `PosTillStockTest::test_a_line_of_fewer_than_one_unit_is_refused_and_never_adds_stock`
     * measured the negative half of that and refuses it at the SALE; this is the same thing refused at the door.
     */
    #[DataProvider('quantitiesThatAreNotAQuantity')]
    public function test_the_first_add_of_a_quantity_that_is_not_a_whole_number_of_units_is_refused(mixed $quantity): void
    {
        $id = $this->shelfOf(self::VENDOR_TILL);

        $response = $this->actingAtTill(self::VENDOR_TILL)->withSession($this->sessionOfAFreshCart())
            ->post($this->addToCartUrl(self::VENDOR_TILL), ['id' => $id, 'quantity' => $quantity]);

        $response->assertOk();
        $response->assertJson(['data' => 'custom-error']);
        $this->assertSame([], $this->linesOf(session('walk-in-customer-1')), "the till put `{$quantity}` units on the counter");
    }

    /** The same figures on the branch that updates a line the counter already holds, which caught the negative but not the word. */
    #[DataProvider('quantitiesThatAreNotAQuantity')]
    public function test_a_second_add_of_a_quantity_that_is_not_a_whole_number_of_units_is_refused(mixed $quantity): void
    {
        $id = $this->shelfOf(self::VENDOR_TILL);
        $this->addToCartAtTill(self::VENDOR_TILL, ['id' => $id, 'quantity' => 2]);

        $response = $this->actingAtTill(self::VENDOR_TILL)->post($this->addToCartUrl(self::VENDOR_TILL), [
            'id' => $id, 'quantity' => 2, 'quantity_in_cart' => $quantity,
        ]);

        $response->assertOk();
        $response->assertJson(['data' => 'custom-error']);
        $this->assertSame(2, (int) $this->linesOf(session('walk-in-customer-1'))[0]['quantity'], 'the line is as it was');
    }

    /**
     * A file sold in variations is worth what its variation is worth. A page older than the shelf named one that was gone, or none, and the file
     * went onto the counter at the product's own price.
     */
    #[DataProvider('tills')]
    public function test_a_file_is_added_only_with_a_variation_the_shelf_holds(string $till): void
    {
        $this->shelfProduct(id: 863, stock: 0, till: $till, price: 10.0, productType: 'digital');
        DB::table('digital_product_variations')->insert(['product_id' => 863, 'variant_key' => 'Full', 'price' => 900]);

        foreach ([['variant_key' => 'Trial'], ['variant_key' => ''], []] as $named) {
            $refused = $this->actingAtTill($till)->withSession($this->sessionOfAFreshCart())
                ->post($this->addToCartUrl($till), ['id' => 863, 'quantity' => 1] + $named);

            $refused->assertOk()->assertJson(['data' => 'custom-error']);
            $this->assertSame([], $this->linesOf(session('walk-in-customer-1')));
        }

        $added = $this->linesOf($this->addToCartAtTill($till, ['id' => 863, 'quantity' => 1, 'variant_key' => 'Full'])['cart']);
        $this->assertSame([900.0], array_map('floatval', array_column($added, 'price')));
    }

    #[DataProvider('tills')]
    public function test_more_units_than_the_shelf_holds_is_refused_with_a_zero_alike(string $till): void
    {
        $id = $this->shelfOf($till, stock: 3);

        $response = $this->actingAtTill($till)->withSession($this->sessionOfAFreshCart())
            ->post($this->addToCartUrl($till), ['id' => $id, 'quantity' => 4]);

        $response->assertOk();
        $response->assertJson(['data' => 0]);
        $this->assertSame([], $this->linesOf(session('walk-in-customer-1')), 'nothing was added');
    }

    #[DataProvider('tills')]
    public function test_the_colour_a_cashier_picks_is_recorded_as_a_variation_and_priced_as_its_variant(string $till): void
    {
        $id = $this->shelfOf($till, variation: json_encode([['type' => 'Red', 'price' => 110, 'qty' => 5]]));
        DB::table('colors')->insert(['id' => 1, 'name' => 'Red', 'code' => '#ff0000', 'created_at' => now(), 'updated_at' => now()]);

        $added = $this->addToCartAtTill($till, ['id' => $id, 'quantity' => 2, 'color' => '#ff0000']);
        $this->assertSame(200, $added['http']);

        $lines = $this->linesOf($added['cart']);
        $this->assertSame('Red', $lines[0]['variant']);
        $this->assertSame(['color' => 'Red'], $lines[0]['variations']);
        $this->assertSame(110.0, (float) $lines[0]['price'], "the variant's own price, not the unit price");
    }

    /**
     * The collapse's other deliberate change, measured before it: the vendor till answered 404 `product_not_found` for an id
     * no row matches, and the admin till read `$product['product_type']` off null -- an `ErrorException`, which is a 500.
     *
     * `StaffScope\StaffPosAndRefundScreensTest` already asserts a 404 here, for a country-scoped employee, because the staff
     * middleware refuses before the controller is reached; this is the same answer for the master admin, from the action.
     */
    #[DataProvider('tills')]
    public function test_a_product_that_is_not_there_is_refused_rather_than_crashing(string $till): void
    {
        $this->shelfOf($till);

        $response = $this->actingAtTill($till)->withSession($this->sessionOfAFreshCart())
            ->post($this->addToCartUrl($till), ['id' => 9999, 'quantity' => 1]);

        $response->assertNotFound();
        $this->assertSame([], $this->linesOf(session('walk-in-customer-1')), 'the cart was not touched');
    }

    /**
     * The one deliberate change of the collapse: a line with no colour records no colour.
     *
     * Before it, the vendor till wrote `['color' => null]` here and the admin till wrote `[]`, and the vendor value reached
     * `order_details.variation` as `{"color":null}` on every colourless line a seller's till ever sold.
     */
    #[DataProvider('tills')]
    public function test_a_line_for_a_product_with_no_colour_records_no_colour_at_all(string $till): void
    {
        $id = $this->shelfOf($till);

        $added = $this->addToCartAtTill($till, ['id' => $id, 'quantity' => 1]);

        $this->assertSame([], $this->linesOf($added['cart'])[0]['variations']);
    }
}
