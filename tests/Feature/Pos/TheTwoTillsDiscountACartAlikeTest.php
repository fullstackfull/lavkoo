<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Both panels take the cashier's extra discount off the counter with the same method, and this is what they answer for it.
 *
 * `Admin\POS\POSController::updateDiscount` and `Vendor\POS\POSController::updateDiscount` are the same 61-line method twice.
 * Diffed in sequence, the differences are the view each renders (the literal `'admin-views.pos.partials._cart'` against the
 * vendor's `POS::CART[VIEW]`, which is `'vendor-views.pos.partials._cart'`), one blank line -- and ONE key: the admin copy's
 * empty-cart answer carries `'cart' => "empty"` beside `'extraDiscount' => "empty"`, and the vendor copy's does not.
 *
 * The key is kept for both panels, which is additive: nothing that read either answer loses anything. What it is NOT is a message
 * a vendor cashier was missing, which is what this docblock and the collapse's commit message (`0b5f3022`) first said. The two
 * panels load two different scripts -- `public/assets/back-end/js/admin/pos-script.js` and
 * `public/assets/back-end/js/vendor/pos-script.js` -- and only the admin one reads `data.cart`: it checks it FIRST and warns
 * "please add product in cart before applying discount". The vendor script never reads the key, so its own
 * `data.extraDiscount === "empty"` branch fires and warns "cart is empty". Both cashiers were warned, in different words. Sending
 * the key from both makes the two servers answer identically, which is what would let the vendor script gain that branch without
 * a server change; it fixes no message today. The commit message cannot be rewritten on this branch, so the correction lives here
 * and in `docs/gcc/EXECUTION_STATE.md`'s seventy-fifth pass.
 *
 * Written before the collapse, against each panel's own route.
 *
 * **The figure the cashier types is judged now, and the second half of this class is about what the old guard let through.** It was
 * `$request['discount'] < 0 || $request['discount'] > 100` on the percentage branch, and nothing at all on the money branch:
 *
 *  - `'0abc'` as a percentage passed it. PHP 8 compares a non-numeric string with an integer as TEXT, so `'0abc' < 0` is false
 *    (`'0'` is not below `'0'`) and `'0abc' > 100` is false (`'0'` sorts below `'1'`), and the arithmetic then ran on a word.
 *  - any word at all passed on the money branch, into `currencyConverter(float|null $amount)`.
 *
 *    Both are a `TypeError`, which is an `Error` and not an `Exception`, so neither was caught anywhere: a 500 out of the till.
 *  - a NEGATIVE money discount passed and was accepted. The `$total < 0` guard cannot catch it -- subtracting a negative figure
 *    makes the total larger -- so it was written to the session, and `CartService::getCartSubtotalCalculation()` then apportioned
 *    a negative share across the lines, raising what the tax is charged on. A discount that adds.
 *
 * The two refusal sentences were also the wrong way round: `$request['discount'] > 0 ? 'less_than_0_percent' :
 * 'more_than_100_percent'` tells a cashier who typed 150 that the discount cannot be less than zero, and one who typed -5 that it
 * cannot be more than a hundred. The message is asserted here, not only the answer key, because `amount_low` was already right.
 */
class TheTwoTillsDiscountACartAlikeTest extends PosTillTestCase
{
    private const PRODUCT = 871;

    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL]];
    }

    private function discountUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/update-discount' : '/vendor/pos/update-discount';
    }

    /** The sentence the cashier is shown, as ToastMagic flashes it. */
    private function theSentenceTheCashierWasShown(): string
    {
        $messages = session('laravel-toaster-magic::messages') ?? [];

        return implode(' | ', array_column($messages, 'message'));
    }

    /** A counter with one line on it: 2 units at 100, so the goods come to 200. */
    private function counterOf(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);
        $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => 2, 'price' => 100.0]]);
    }

    #[DataProvider('tills')]
    public function test_a_discount_the_goods_can_carry_is_taken_and_kept_on_the_cart(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'percent', 'discount' => 10]);

        $response->assertOk();
        $this->assertSame('success', $response->json('extraDiscount'));
        $this->assertSame(20.0, (float) $response->json('extraDiscountAmount'), '10 per cent of 200');

        $cart = session('walk-in-customer-1');
        $this->assertSame(10, (int) $cart['ext_discount']);
        $this->assertSame('percent', $cart['ext_discount_type']);
        $this->assertStringContainsString(
            $till === self::ADMIN_TILL ? 'admin/pos' : 'vendor/pos',
            $response->json('view'),
            "the rendered cart is the panel's own partial",
        );
    }

    #[DataProvider('tills')]
    public function test_a_percentage_outside_nought_to_a_hundred_is_refused_alike(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'percent', 'discount' => 150]);

        $response->assertOk();
        $this->assertSame('amount_low', $response->json('extraDiscount'));
        $this->assertArrayNotHasKey('ext_discount', (array) session('walk-in-customer-1'), 'nothing was written to the cart');
        $this->assertStringContainsString(
            'can not be more than 100 percent',
            $this->theSentenceTheCashierWasShown(),
            'a cashier who typed 150 was told the discount could not be less than zero',
        );
    }

    #[DataProvider('tills')]
    public function test_a_negative_percentage_is_told_what_is_wrong_with_it(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'percent', 'discount' => -5]);

        $response->assertOk();
        $this->assertSame('amount_low', $response->json('extraDiscount'));
        $this->assertArrayNotHasKey('ext_discount', (array) session('walk-in-customer-1'));
        $this->assertStringContainsString(
            'can not be less than 0 percent',
            $this->theSentenceTheCashierWasShown(),
            'a cashier who typed -5 was told the discount could not be more than a hundred',
        );
    }

    /** @return array<string, array{0: string, 1: mixed}> */
    public static function figuresThatAreNotAFigure(): array
    {
        $cases = [];
        foreach (['percent', 'amount'] as $type) {
            foreach (['abc', '0abc', '12abc', '2026-12-12', ''] as $figure) {
                $cases["{$type}: " . ($figure === '' ? 'nothing at all' : $figure)] = [$type, $figure];
            }
        }

        return $cases;
    }

    /**
     * A word is refused on both branches, where `'0abc'` as a percentage and any word as money were a 500.
     *
     * The till is driven for both panels through one of them, because the method under test is one method: the panel only decides
     * which partial comes back, and `test_a_discount_the_goods_can_carry_is_taken_and_kept_on_the_cart` pins that.
     */
    #[DataProvider('figuresThatAreNotAFigure')]
    public function test_a_figure_that_is_not_a_figure_is_refused_rather_than_multiplied(string $type, mixed $figure): void
    {
        $this->counterOf(self::VENDOR_TILL);

        $response = $this->actingAtTill(self::VENDOR_TILL)
            ->postJson($this->discountUrl(self::VENDOR_TILL), ['type' => $type, 'discount' => $figure]);

        $response->assertOk();
        $this->assertSame('amount_low', $response->json('extraDiscount'));
        $this->assertArrayNotHasKey('ext_discount', (array) session('walk-in-customer-1'));
        $this->assertStringContainsString(
            'valid amount',
            $this->theSentenceTheCashierWasShown(),
            'the cashier was shown nothing that names the figure',
        );
    }

    /**
     * A negative money discount is refused, where it was accepted and then ADDED to what the tax is charged on.
     *
     * Measured on the old code: `['type' => 'amount', 'discount' => -50]` answered `success` and left `ext_discount => -50.0` on
     * the cart, because `200 - (-50)` is 250 and the `$total < 0` guard has nothing to fire on.
     */
    #[DataProvider('tills')]
    public function test_a_negative_money_discount_is_refused_rather_than_added(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'amount', 'discount' => -50]);

        $response->assertOk();
        $this->assertSame('amount_low', $response->json('extraDiscount'));
        $this->assertArrayNotHasKey(
            'ext_discount',
            (array) session('walk-in-customer-1'),
            'a negative extra discount was written to the counter, where it raises the tax base',
        );
    }

    /**
     * The type stored on the counter is one of the two the form offers, whatever was posted.
     *
     * `pos/partials/modals/_add-discount.blade.php` offers `amount` and `percent`, and everything that is not `percent` has
     * always meant money here. The session's `ext_discount_type` is read back by `CartService`, by the sale writer and by that
     * same modal, which pre-selects the option it matches -- so a third word stored there left the modal showing neither.
     */
    public function test_the_counter_stores_one_of_the_two_types_the_form_offers(): void
    {
        $this->counterOf(self::VENDOR_TILL);

        $response = $this->actingAtTill(self::VENDOR_TILL)
            ->postJson($this->discountUrl(self::VENDOR_TILL), ['type' => 'flat', 'discount' => 5]);

        $response->assertOk();
        $this->assertSame('success', $response->json('extraDiscount'));
        $this->assertSame('amount', session('walk-in-customer-1')['ext_discount_type']);
    }

    #[DataProvider('tills')]
    public function test_a_flat_discount_larger_than_the_goods_is_refused_alike(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'flat', 'discount' => 500]);

        $response->assertOk();
        $this->assertSame('amount_low', $response->json('extraDiscount'));
        $this->assertArrayNotHasKey('ext_discount', (array) session('walk-in-customer-1'));
    }

    /**
     * The one deliberate change: the key the shared script reads is sent by both tills.
     *
     * Measured before the collapse: the admin answer was `{"extraDiscount":"empty","cart":"empty",...}` and the vendor's
     * `{"extraDiscount":"empty",...}`, so `data.cart === "empty"` was false at a vendor till and the cashier was told
     * something else.
     */
    #[DataProvider('tills')]
    public function test_an_empty_counter_answers_the_key_the_panels_own_script_reads(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);
        $this->withSession([
            SessionKey::CURRENT_USER => 'walk-in-customer-1',
            SessionKey::CART_NAME => ['walk-in-customer-1'],
            'walk-in-customer-1' => [],
        ]);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'flat', 'discount' => 5]);

        $response->assertOk();
        $this->assertSame('empty', $response->json('extraDiscount'));
        $this->assertSame('empty', $response->json('cart'), 'the key `data.cart === "empty"` the panels\' own script reads');
    }
}
