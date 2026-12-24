<?php

namespace Tests\Feature\Pos;

use App\Services\Pos\HowATillCountsASale;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the seller app's till refuses because of what was posted, and in which shape.
 *
 * MEASURED before the repair, by posting it. A digital product of 10.00 with one variation priced 900.00 was sold for **10.00** to a body whose
 * `variant_key` was null or misspelt. A card sale of 100.00 was written as paid with a payment of **-5**, one paid by `gift` with none, and cash of
 * `1e400` as infinity. A cart that was no list of lines, and a wallet sale to a customer who is not there, were a 500.
 *
 * The shape decides what becomes of the cart. The app shows the sentence of a 200 that names no order and keeps the cart; every other status is a
 * server it never reached to it, and the sale is put away and sent again ten times. So whatever its own screens can bring about is refused with
 * a 200, and the statuses are left to fields no screen of it can write.
 */
class TheSellerAppsTillRefusesWhatItCannotSellTest extends SellerAppTillTestCase
{
    private const NO_SUCH_PRODUCT = 'Product 901 Not available for order place';

    private const NO_LINES = 'A sale needs at least one product';

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 100.0);
    }

    // ---- a digital line and its variation ---------------------------------------------------------------------------------

    public function test_a_digital_line_is_sold_at_the_price_of_the_variation_it_names(): void
    {
        $this->sellTheProductInDigitalVariations(['Full' => 900.0, 'Trial' => 20.0]);
        $cart = [$this->digitalLine('Trial')];

        $this->assertSame(20.0, $this->quotedByTheApp($cart)['total']);
        $this->sellInTheApp($cart)->assertOk();

        $this->assertSame([20.0, 20.0], [(float) $this->lastOrder()->order_amount, $this->takenFromTheWallet()]);
    }

    #[DataProvider('keysOfNoVariation')]
    public function test_a_digital_line_that_names_no_variation_is_neither_sold_nor_quoted(mixed $variantKey): void
    {
        $this->sellTheProductInDigitalVariations(['Full' => 900.0]);
        $cart = [$this->digitalLine($variantKey)];

        $answer = $this->sellInTheApp($cart);
        $this->assertRefusedOnTheScreen($answer, self::NO_SUCH_PRODUCT);
        $this->assertTrue($answer->json('product_not_available'));

        $quote = $this->asTheApp('pos/get-tax-amount', ['cart' => $cart])->assertNotFound();
        $this->assertSame('product', $quote->json('errors.0.code'));
    }

    /** @return array<string, array{0: mixed}> */
    public static function keysOfNoVariation(): array
    {
        return ['a key the shelf has not got' => ['nope'], 'none' => [null], 'an empty one' => [''], 'zero' => ['0'], 'a list' => [['Full']]];
    }

    public function test_a_digital_line_that_does_not_mention_its_variation_at_all_is_not_sold(): void
    {
        $this->sellTheProductInDigitalVariations(['Full' => 900.0]);

        $lineWithoutTheKey = array_diff_key($this->digitalLine(null), ['variant_key' => null]);

        $this->assertRefusedOnTheScreen($this->sellInTheApp([$lineWithoutTheKey]), self::NO_SUCH_PRODUCT);
    }

    /** There is no other price it could have, so whatever key the app keeps beside it is nobody's question. */
    public function test_a_digital_product_without_variations_is_sold_at_its_own_price(): void
    {
        $this->sellTheProductInDigitalVariations([]);

        foreach ([null, 'left behind'] as $variantKey) {
            $this->sellInTheApp([$this->digitalLine($variantKey)])->assertOk();
            $this->assertSame(100.0, (float) $this->lastOrder()->order_amount);
        }
    }

    /** The order is written, and its answer was lost on the way. The same sale sent again is that order, whatever the shelf holds by then. */
    public function test_a_replayed_sale_is_answered_with_its_order_even_after_its_variation_is_gone(): void
    {
        $this->sellTheProductInDigitalVariations(['Full' => 900.0, 'Trial' => 20.0]);
        $cart = [$this->digitalLine('Trial')];
        $orderId = $this->sellInTheApp($cart, idempotencyKey: 'one-sale')->assertOk()->json('order_id');
        DB::table('digital_product_variations')->where('variant_key', 'Trial')->delete();

        $this->assertNotNull($orderId);
        $this->assertSame($orderId, $this->sellInTheApp($cart, idempotencyKey: 'one-sale')->assertOk()->json('order_id'));
        $this->assertSame(1, DB::table('orders')->count());
    }

    // ---- what was paid, and how -------------------------------------------------------------------------------------------

    #[DataProvider('paymentsNoOrderCanRecord')]
    public function test_a_payment_that_is_no_amount_is_refused_before_anything_is_taken(string $paymentMethod, mixed $paid): void
    {
        foreach ([HowATillCountsASale::AS_EACH_TILL_DOES_TODAY, HowATillCountsASale::AS_THE_CHECKOUT_DOES] as $reading) {
            config([HowATillCountsASale::SETTING => $reading]);

            $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => $paymentMethod, 'paid_amount' => $paid]);

            $answer->assertForbidden();
            $this->assertSame(['paid_amount', 'Please enter a valid amount'], [$answer->json('errors.0.code'), $answer->json('errors.0.message')]);
            $this->assertNothingWasSold();
        }
    }

    /** @return array<string, array{0: string, 1: mixed}> */
    public static function paymentsNoOrderCanRecord(): array
    {
        return [
            'a card, less than nothing' => ['card', -5],
            'a card, a word' => ['card', 'all of it'],
            'a card, more than a number holds' => ['card', '1e400'],
            'a card, a list' => ['card', [100]],
            'cash, more than a number holds' => ['cash', '1e400'],
            'cash, a figure with a word behind it' => ['cash', '500 riyals'],
        ];
    }

    /** What the app posts for a card is the total on its screen, and as shipped that is what the order says was paid. */
    public function test_a_card_sale_records_the_figure_the_app_posts(): void
    {
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => 'card', 'paid_amount' => 100])->assertOk();

        $this->assertSame(['card', 'paid', 100.0], [
            $this->lastOrder()->payment_method, $this->lastOrder()->payment_status, (float) $this->lastOrder()->paid_amount,
        ]);
    }

    #[DataProvider('waysToPayTheTillHasNoButtonFor')]
    public function test_a_way_to_pay_the_till_does_not_offer_is_refused(?string $paymentMethod, string $told): void
    {
        $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => $paymentMethod, 'paid_amount' => 100]);

        $answer->assertUnprocessable();
        $this->assertSame(['payment_method', $told], [$answer->json('errors.0.code'), $answer->json('errors.0.message')]);
        $this->assertNothingWasSold();
    }

    /** @return array<string, array{0: string|null, 1: string}> */
    public static function waysToPayTheTillHasNoButtonFor(): array
    {
        return [
            'a word' => ['gift', 'The selected payment method is invalid'],
            'a way the website offers' => ['cash_on_delivery', 'The selected payment method is invalid'],
            'none' => [null, 'The payment method field is required'],
        ];
    }

    // ---- what is no sale at all ----------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $body */
    #[DataProvider('cartsThatAreNoListOfLines')]
    public function test_a_cart_that_is_no_list_of_lines_is_refused_on_the_screen(array $body): void
    {
        $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], $body);

        $this->assertRefusedOnTheScreen($answer, self::NO_LINES);
        $this->assertTrue($answer->json('product_not_available'));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function cartsThatAreNoListOfLines(): array
    {
        $line = ['id' => self::PRODUCT, 'quantity' => 1, 'variant' => '', 'variant_key' => null, 'variation' => []];
        $without = static fn (string $key): array => ['modified_cart' => [array_diff_key($line, [$key => null])]];

        return [
            'no cart' => [['cart' => null]],
            'a cart that is a word' => [['cart' => 'one of each']],
            'a line of the cart that names nothing' => [['cart' => [array_diff_key($line, ['id' => null])]]],
            'a line of the cart that names a list' => [['cart' => [['id' => [self::PRODUCT]] + $line]]],
            'one line and no list of them' => [['cart' => $line, 'modified_cart' => $line]],
            'priced lines that are a word' => [['modified_cart' => 'one of each']],
            'a priced line that names a list' => [['modified_cart' => [['id' => [self::PRODUCT]] + $line]]],
            'a priced line that names a word' => [['modified_cart' => [['id' => self::PRODUCT . 'abc'] + $line]]],
            'a priced line whose variant is a list' => [['modified_cart' => [['variant' => ['Red']] + $line]]],
            'a priced line without a product' => [$without('id')],
            'a priced line without a quantity' => [$without('quantity')],
            'a priced line without a variant' => [$without('variant')],
            'a priced line without its variation' => [$without('variation')],
            'a second line that is none' => [['modified_cart' => [$line, []]]],
        ];
    }

    /** What is sold is in `modified_cart`. The app fills both; a client that leaves the other one empty is sold its goods as it always was. */
    public function test_an_empty_cart_beside_priced_lines_is_sold(): void
    {
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['cart' => []])->assertOk();

        $this->assertSame([100.0, 100.0], [(float) $this->lastOrder()->order_amount, $this->takenFromTheWallet()]);
    }

    #[DataProvider('customersWhoAreNotThere')]
    public function test_a_wallet_sale_to_a_customer_who_is_not_there_is_refused_on_the_screen(mixed $customerId): void
    {
        $this->assertRefusedOnTheScreen(
            $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['customer_id' => $customerId]),
            'Customer not found!',
        );
    }

    /** @return array<string, array{0: mixed}> */
    public static function customersWhoAreNotThere(): array
    {
        return [
            'closed since the list was read' => [777],
            'a word' => ['abc'],
            'a word that starts with a customer' => [self::CUSTOMER . 'abc'],
            'a list' => [[self::CUSTOMER]],
        ];
    }

    /** The app keeps the cart after such a refusal, so the sale can be made to somebody who is there. */
    public function test_the_same_cart_is_sold_to_the_customer_who_is_there(): void
    {
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['customer_id' => (string) self::CUSTOMER])->assertOk();

        $this->assertSame([self::CUSTOMER, 100.0], [(int) $this->lastOrder()->customer_id, $this->takenFromTheWallet()]);
    }

    // ---- the shelf -----------------------------------------------------------------------------------------------------------

    /** @param array<string, float> $prices the price of each variation by its key */
    private function sellTheProductInDigitalVariations(array $prices): void
    {
        DB::table('products')->where('id', self::PRODUCT)->update(['product_type' => 'digital', 'digital_product_type' => 'ready_after_sell']);
        foreach ($prices as $variantKey => $price) {
            DB::table('digital_product_variations')->insert(['product_id' => self::PRODUCT, 'variant_key' => $variantKey, 'price' => $price]);
        }
    }

    /** @return array<string, mixed> */
    private function digitalLine(mixed $variantKey): array
    {
        return ['variant_key' => $variantKey] + $this->lineOf(self::PRODUCT);
    }
}
