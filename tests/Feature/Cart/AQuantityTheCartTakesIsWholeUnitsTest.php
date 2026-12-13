<?php

namespace Tests\Feature\Cart;

use App\Utils\CartManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;

/**
 * What a customer posts as a quantity, asked once for every path that writes a cart row.
 *
 * The add path never asked. It had two comparisons that refused SOME non-quantities by accident, both of them integer-against-string
 * and therefore TEXT comparisons in PHP 8: `current_stock < quantity` and `minimum_order_qty > quantity`. Whether a word was refused
 * depended on how the shelf figure's digits sorted against the word's, which is what the first test below pins: the same `'1abc'` was
 * refused by a shelf of 10 and ACCEPTED by a shelf of 2 and a shelf of 4; a shelf of 40 took `'3abc'`, a shelf of 7 took `'5abc'`. The
 * digital add path has no stock check at all, so any word was accepted there whatever the shelf held.
 *
 * What the accepted row then is: `carts.quantity` is an integer column, so MySQL and MariaDB in strict mode refuse the INSERT and the
 * request is a 500, while SQLite stores the string, `Cart`'s cast reads it back as 0 and `cart_grand_total()` prices the line at
 * nothing. A fraction is accepted on every engine and is the clearest harm -- `2.5` stored as 2.5, read back as 2, priced at 200.0
 * against a unit price of 100: the money and the units disagree, and which way is the engine's decision, since an `int` column rounds
 * 2.5 up on MySQL and truncates in PHP.
 *
 * `update_cart_qty()` has asked the question since the round that found a line edited to -50 (two items of 6,100 became -276,950). Its
 * comment reasoned the add path was safe because `1 > -50` refuses a negative, which is true of a negative and of nothing else. All
 * three writers now ask `CartManager::wholeUnitsACustomerMayOrder()` and refuse in the shape each already answered in.
 *
 * The website's `update_variation` has its OWN copies of both add methods, so it is guarded at its own dispatcher: the copies carry the same
 * holes and one of them writes the posted figure straight onto a line the customer already had. Collapsing those two copies onto
 * `CartManager`'s is a separate piece of work; what matters here is that the question is asked before either copy runs.
 */
final class AQuantityTheCartTakesIsWholeUnitsTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;

    private const GUEST = 777;

    private const PHYSICAL = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCartWorld();
        $this->seedTwoCountries();
    }

    /** @return array<string, array{mixed}> */
    public static function figuresThatAreNotUnits(): array
    {
        return [
            'a word' => ['abc'],
            'a word after one digit' => ['1abc'],
            'a word after a zero' => ['0abc'],
            'a word after a high digit' => ['9abc'],
            'a date' => ['2026-12-12'],
            'a fraction' => [2.5],
            'a fraction as text' => ['2.5'],
            'a negative' => [-4],
            'a negative as text' => ['-4'],
            'none at all' => [0],
        ];
    }

    /** @return array<string, array{int, string}> the shelf figure and the word its digits used to decide about */
    public static function shelvesThatUsedToDisagree(): array
    {
        return [
            'a shelf of 2 took 1abc' => [2, '1abc'],
            'a shelf of 4 took 1abc' => [4, '1abc'],
            'a shelf of 10 refused 1abc' => [10, '1abc'],
            'a shelf of 40 took 3abc' => [40, '3abc'],
            'a shelf of 7 took 5abc' => [7, '5abc'],
        ];
    }

    #[DataProvider('figuresThatAreNotUnits')]
    public function test_the_app_refuses_a_quantity_that_is_not_a_number_of_units(mixed $quantity): void
    {
        $response = $this->postJson('/api/v1/cart/add', ['id' => self::PHYSICAL, 'quantity' => $quantity, 'guest_id' => self::GUEST]);

        $response->assertOk()->assertJsonPath('status', 0);
        $this->assertStringContainsString('Minimum order quantity', (string) $response->json('message'));
        $this->assertSame(0, DB::table('carts')->count(), 'nothing was written');
    }

    #[DataProvider('figuresThatAreNotUnits')]
    public function test_the_website_refuses_a_quantity_that_is_not_a_number_of_units(mixed $quantity): void
    {
        $response = $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->postJson(route('cart.add'), ['id' => self::PHYSICAL, 'quantity' => $quantity, 'guest_id' => self::GUEST]);

        $response->assertOk()->assertJsonPath('status', 0);
        $this->assertSame(0, DB::table('carts')->count(), 'nothing was written');
    }

    /** The same post without the AJAX header is the screen's other shape: back to the page with the refusal flashed, and still no row. */
    public function test_a_plain_form_post_of_a_quantity_that_is_not_units_goes_back_with_the_refusal(): void
    {
        $response = $this->post(route('cart.add'), ['id' => self::PHYSICAL, 'quantity' => 'abc', 'guest_id' => self::GUEST]);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('carts')->count(), 'nothing was written');
        $this->assertStringContainsString('Minimum order quantity', $this->theSentenceTheShopperWasShown());
    }

    /**
     * The website's variation-change screen edits a line already in the cart, through this controller's OWN copies of the two add methods.
     * The physical copy writes `$cart['quantity'] = $request['quantity']` with nothing asked of it, on the branch for a post that names a
     * colour or a choice the product has; a post that names neither falls to its `already_added` answer, which is what this fixture gets
     * without a colours table and a matching variation. So what these ten cases pin is the dispatcher: the figure is refused, with the
     * quantity refusal, before either copy runs -- where unfixed it was answered `Already added!`, about something else entirely, and the
     * write was one branch away. Collapsing those two copies onto `CartManager`'s is separate work.
     */
    #[DataProvider('figuresThatAreNotUnits')]
    public function test_changing_the_variation_refuses_a_quantity_that_is_not_a_number_of_units(mixed $quantity): void
    {
        session()->put('guest_id', self::GUEST);
        $row = $this->postJson('/api/v1/cart/add', ['id' => self::PHYSICAL, 'quantity' => 3, 'guest_id' => self::GUEST])
            ->assertJsonPath('status', 1)->json('in_cart_key');

        $response = $this->postJson(route('cart.update-variation'), [
            'id' => $row, 'product_id' => self::PHYSICAL, 'quantity' => $quantity, 'guest_id' => self::GUEST,
        ]);

        $response->assertOk()->assertJsonPath('status', 0);
        $this->assertStringContainsString('Minimum order quantity', (string) $response->json('message'));
        $this->assertSame(3, (int) DB::table('carts')->where('id', $row)->value('quantity'), 'the line the customer already had is untouched');
    }

    /**
     * The finding itself: the refusal used to be decided by the shelf figure's first digit rather than by the figure posted. Every one of
     * these five shelves now answers the same way about the same word.
     */
    #[DataProvider('shelvesThatUsedToDisagree')]
    public function test_the_shelf_figure_does_not_decide_whether_a_word_is_a_quantity(int $shelf, string $word): void
    {
        DB::table('products')->where('id', self::PHYSICAL)->update(['current_stock' => $shelf]);

        $response = $this->postJson('/api/v1/cart/add', ['id' => self::PHYSICAL, 'quantity' => $word, 'guest_id' => self::GUEST]);

        $response->assertOk()->assertJsonPath('status', 0);
        $this->assertStringContainsString('Minimum order quantity', (string) $response->json('message'));
        $this->assertSame(0, DB::table('carts')->count(), "a shelf of {$shelf} took {$word}");
    }

    /** The digital path has no stock check, so the accidental refusal was not even available to it. */
    #[DataProvider('figuresThatAreNotUnits')]
    public function test_a_digital_line_refuses_a_quantity_that_is_not_a_number_of_units(mixed $quantity): void
    {
        $this->sellDigitalProducts();

        $response = $this->postJson('/api/v1/cart/add', ['id' => self::PHYSICAL, 'quantity' => $quantity, 'guest_id' => self::GUEST]);

        $response->assertOk()->assertJsonPath('status', 0);
        $this->assertSame(0, DB::table('carts')->count(), 'nothing was written');
    }

    public function test_a_line_of_whole_units_is_still_added_and_priced_on_those_units(): void
    {
        $response = $this->postJson('/api/v1/cart/add', ['id' => self::PHYSICAL, 'quantity' => 3, 'guest_id' => self::GUEST]);

        $response->assertOk()->assertJsonPath('status', 1);
        $this->assertSame(3, (int) DB::table('carts')->value('quantity'));

        session()->put('guest_id', self::GUEST);
        $this->assertSame(300.0, (float) CartManager::cart_grand_total(), 'three units of a hundred');
    }

    public function test_a_digital_line_of_whole_units_is_still_added(): void
    {
        $this->sellDigitalProducts();

        $this->postJson('/api/v1/cart/add', ['id' => self::PHYSICAL, 'quantity' => 2, 'guest_id' => self::GUEST])
            ->assertOk()->assertJsonPath('status', 1);

        $this->assertSame(2, (int) DB::table('carts')->value('quantity'));
    }

    /** A quantity below the shop's own minimum is still refused for its own reason, and the message still quotes that minimum. */
    public function test_the_shops_minimum_is_still_enforced_above_one_unit(): void
    {
        DB::table('products')->where('id', self::PHYSICAL)->update(['minimum_order_qty' => 5]);

        $response = $this->postJson('/api/v1/cart/add', ['id' => self::PHYSICAL, 'quantity' => 3, 'guest_id' => self::GUEST]);

        $response->assertOk()->assertJsonPath('status', 0);
        $this->assertStringContainsString('5', (string) $response->json('message'));
        $this->assertSame(0, DB::table('carts')->count());
    }

    /** A stock-out still says so, rather than being answered as a bad quantity. */
    public function test_more_units_than_the_shelf_holds_is_still_a_stock_out(): void
    {
        $response = $this->postJson('/api/v1/cart/add', ['id' => self::PHYSICAL, 'quantity' => 99, 'guest_id' => self::GUEST]);

        $response->assertOk()->assertJsonPath('status', 0);
        $this->assertStringContainsString('stock', strtolower((string) $response->json('message')));
    }

    public function test_the_judge_answers_the_units_it_was_given_and_nothing_else(): void
    {
        $this->assertSame(3, CartManager::wholeUnitsACustomerMayOrder(3));
        $this->assertSame(3, CartManager::wholeUnitsACustomerMayOrder('3'));
        $this->assertSame(1, CartManager::wholeUnitsACustomerMayOrder('1'));

        foreach (['abc', '1abc', '0abc', '2.5', 2.5, -4, 0, '', null, []] as $notUnits) {
            $this->assertNull(CartManager::wholeUnitsACustomerMayOrder($notUnits), var_export($notUnits, true) . ' is not a number of units');
        }
    }

    /** One judge, not one per writer: the thing the last three rounds of this family kept finding was three different questions. */
    public function test_the_question_is_written_once(): void
    {
        $cartManager = file_get_contents(base_path('app/Utils/CartManager.php'));
        $webCart = file_get_contents(base_path('app/Http/Controllers/Web/CartController.php'));

        $this->assertSame(1, substr_count($cartManager, 'FILTER_VALIDATE_INT'), 'the validation lives in the judge alone');
        $this->assertSame(1, substr_count($cartManager, 'function wholeUnitsACustomerMayOrder'));
        $this->assertSame(0, substr_count($webCart, 'FILTER_VALIDATE_INT'), 'the website asks the judge rather than repeating it');
        $this->assertStringContainsString('CartManager::wholeUnitsACustomerMayOrder', $webCart);
    }

    /** Whatever the storefront flashed, as one string: the warning path answers with a redirect rather than a body. */
    private function theSentenceTheShopperWasShown(): string
    {
        $flashed = session('toastr::messages') ?? [];

        return implode(' | ', array_map(static fn (array $one): string => (string) ($one['message'] ?? ''), (array) $flashed));
    }

    private function sellDigitalProducts(): void
    {
        DB::table('business_settings')->insert(['type' => 'digital_product', 'value' => 1]);
        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
        DB::table('products')->where('id', self::PHYSICAL)->update(['product_type' => 'digital', 'digital_product_type' => 'ready_product']);
    }
}
