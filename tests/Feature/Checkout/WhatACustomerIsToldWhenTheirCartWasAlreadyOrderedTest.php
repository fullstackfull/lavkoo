<?php

namespace Tests\Feature\Checkout;

use App\Enums\Address\AddressChannel;
use App\Services\Checkout\OrderRefused;
use App\Utils\OrderManager;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsWalletCheckoutWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * What a customer is TOLD when the cart they were checking out had already been ordered (owner-decisions item 16, option B).
 *
 * The owner's words: "ممنوع إنشاء طلب أو خصم محفظة مرتين. لا تقل للعميل إن الطلب أُنشئ بالفعل إلا إذا أمكن إثبات ذلك من طلب يخصه؛ وإلا
 * استخدم رسالة واضحة بأن السلة تغيرت وتحتاج تحديثًا." Never place an order or debit a wallet twice; do NOT tell the customer their order
 * has already been created unless that can be proven from an order belonging to them; otherwise say plainly that the cart changed and
 * needs looking at again.
 *
 * **Why the message is not "your order has already been placed".** A cart group whose rows are gone was taken by SOMETHING -- a second
 * tab, a retry, another device -- and the order that took it cannot be shown to belong to this customer from inside the writer: an order
 * carries the `order_group_id` of the checkout that wrote it, which is generated per checkout and is not the cart group. Claiming an
 * order the customer cannot find would be worse than saying nothing, and claiming one that is not theirs would be worse still. The repeat
 * of one SUBMIT is a different thing and is already answered differently: `OneOrderPerCheckoutSubmit` answers it WITH the orders the
 * first arrival placed, because there the claim is provable -- the key is the customer's own submit.
 *
 * **The window, and why it is this one.** The sibling file {@see ACheckoutWhoseCartAnotherProcessTookTest} drives a checkout with no
 * signed-in customer, so `Helpers::getCustomerInformation()` finds nobody, `generateOrder`'s cart list comes back EMPTY and the group
 * loop never runs -- which is why that file pins an outcome and says in its own words that it does not exercise the guard. Here the
 * customer is signed in and the list is real, so the rows have to go AFTER the list is read and BEFORE the loop reaches them. That is
 * exactly `TransactionBeginning` on the placement transaction: measured on this world, `generateOrder` opens one transaction and it opens
 * it after its cart read (every `carts` select is logged at transaction level 0, the BEGIN after the last of them).
 *
 * **The teeth, measured on SQLite on 2026-12-02, three guards one at a time.** Take `theCartGroupIsStillThere` out of the group loop and
 * 5 of the 9 cases below ERROR with `ErrorException: Undefined array key 0` at `app/Utils/Helpers.php:606`, through
 * `OrderManager.php:1457` and `:2250` -- which is the very failure CI run 46874463062 produced in the two wallet races, reproduced here
 * with no timing in it at all. Take the `OrderRefused::because(OrderRefused::CART_CHANGED)` block out and 2 go red: the customer is left
 * with their surface's stock sentence. Take `SPEAKS_FOR_ITSELF` out of `OrderRefused::message()` and 2 go red on the contradiction it
 * exists to prevent.
 *
 * The money half of the same decision is {@see \Tests\Feature\Wallet\WalletIsDebitedForAnOrderThatWasNeverWrittenTest}, which was a
 * characterisation of the defect and is now the proof it is gone.
 */
class WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest extends TestCase
{
    use BuildsWalletCheckoutWorld;
    use RestoresLanguageFiles;

    private const PRICE = '10.01';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildWalletCheckoutWorld();
        $this->useStoreCurrency(code: 'SAR', rate: '3.75', decimals: 2);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** A customer of this shop with one line in their cart, signed in, because an anonymous cart read comes back empty. */
    private function aShopperAtTheCheckout(string $walletBalance = self::PRICE): int
    {
        $customer = $this->shopperWithCart(walletBalance: $walletBalance, price: self::PRICE);
        $this->actingAs($customer, 'customer');

        return $customer->id;
    }

    /**
     * Another checkout of the same cart wins the race: the rows go when the placement transaction opens, which is after the cart list was
     * read and before the group loop asks whether the group is still there.
     */
    private function anotherCheckoutTakesTheCartFirst(int $customerId): void
    {
        $group = (string) DB::table('carts')->where('customer_id', $customerId)->value('cart_group_id');

        Event::listen(TransactionBeginning::class, function () use ($group): void {
            DB::table('carts')->where('cart_group_id', $group)->delete();
        });
    }

    /** @param array{customerId: int, amount: float, amountInUsd: bool}|null $walletPayment */
    private function theCheckoutGoesThrough(int $customerId, ?array $walletPayment = null): array
    {
        return OrderManager::generateOrder(data: [
            'is_guest' => 0,
            'guest_id' => 0,
            'customer_id' => $customerId,
            'address_channel' => AddressChannel::Api,
            'order_status' => 'confirmed',
            'payment_method' => $walletPayment === null ? 'cash_on_delivery' : 'pay_by_wallet',
            'payment_status' => $walletPayment === null ? 'unpaid' : 'paid',
            'transaction_ref' => '',
            'address_id' => null,
            'billing_address_id' => null,
            'coupon_code' => null,
            'requestObj' => request(),
            'walletPayment' => $walletPayment,
        ]);
    }

    // ---- the control, so every case below is about the cart and not about this world ------------------------

    public function test_a_checkout_whose_cart_is_still_there_places_its_order_and_carries_no_reason(): void
    {
        $customerId = $this->aShopperAtTheCheckout();

        $placed = $this->theCheckoutGoesThrough($customerId);

        $this->assertCount(1, $placed, 'the control placed nothing, so nothing below is about a cart that was taken');
        $this->assertNull(OrderRefused::reason(), 'a checkout that succeeded carries a refusal');
    }

    // ---- what is NOT done to them -------------------------------------------------------------------------

    public function test_a_cart_another_checkout_took_places_no_order(): void
    {
        $customerId = $this->aShopperAtTheCheckout();
        $this->anotherCheckoutTakesTheCartFirst($customerId);

        $placed = $this->theCheckoutGoesThrough($customerId);

        $this->assertSame([], $placed, 'an order was written out of a stale copy of a cart that was gone');
        $this->assertSame(0, DB::table('orders')->count());
    }

    /**
     * The owner's first rule, on the window the group loop really sees: a checkout that places nothing takes nothing.
     *
     * The balance is deliberately LARGER than the order, so the debit would succeed if it were attempted. That is what the wallet races
     * could never show: there the winner takes the WHOLE balance, so the loser's debit is refused for want of funds and the money is
     * protected by arithmetic rather than by a rule.
     */
    public function test_a_wallet_is_not_debited_by_a_checkout_whose_cart_another_checkout_took(): void
    {
        $customerId = $this->aShopperAtTheCheckout(walletBalance: '100.00');
        $this->anotherCheckoutTakesTheCartFirst($customerId);

        $placed = $this->theCheckoutGoesThrough($customerId, walletPayment: [
            'customerId' => $customerId,
            'amount' => 10.01,
            'amountInUsd' => true,
        ]);

        $this->assertSame([], $placed);
        $this->assertSame(
            ['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 0, 'debited' => '0.000000', 'wallet_balance' => '100.000000'],
            $this->walletLedgerOf($customerId),
            'the customer was charged for an order their checkout never placed',
        );
    }

    // ---- and what they ARE told ---------------------------------------------------------------------------

    public function test_the_refusal_says_the_cart_changed(): void
    {
        $customerId = $this->aShopperAtTheCheckout();
        $this->anotherCheckoutTakesTheCartFirst($customerId);

        $this->theCheckoutGoesThrough($customerId);

        $this->assertSame(
            OrderRefused::CART_CHANGED,
            OrderRefused::reason(),
            'the writer did not say why it refused, so every surface prints its stock sentence and sends the customer looking for an item '
            . 'that never went out of stock',
        );
        $this->assertSame('Your cart has changed. Please check it and try again.', OrderRefused::message());
    }

    /** The owner's second rule, asserted as the absence it is: nothing the customer reads claims an order was placed. */
    public function test_the_refusal_never_claims_an_order_was_already_placed(): void
    {
        $customerId = $this->aShopperAtTheCheckout();
        $this->anotherCheckoutTakesTheCartFirst($customerId);

        $this->theCheckoutGoesThrough($customerId);
        $said = strtolower((string) OrderRefused::message());

        foreach (['already been placed', 'already placed', 'order was created', 'already ordered', 'duplicate', 'has been ordered'] as $claim) {
            $this->assertStringNotContainsString($claim, $said, 'the refusal claims an order this customer cannot be shown');
        }
    }

    /**
     * And it does not contradict itself.
     *
     * `OrderRefused::message()` appends "your cart has not been changed" to every other refusal, which is the sentence the website has
     * always printed beside its stock message and is the right thing to tell a customer whose coupon was refused. Beside this one it
     * would read "your cart has changed ... your cart has not been changed", so this refusal is in `SPEAKS_FOR_ITSELF` and the
     * reassurance is left off.
     */
    public function test_the_refusal_does_not_also_tell_them_their_cart_is_untouched(): void
    {
        $customerId = $this->aShopperAtTheCheckout();
        $this->anotherCheckoutTakesTheCartFirst($customerId);

        $this->theCheckoutGoesThrough($customerId);

        $this->assertStringNotContainsString('has not been changed', (string) OrderRefused::message());
    }

    /** While the refusal that reassurance was written for still carries it. */
    public function test_another_refusal_still_tells_them_their_cart_is_untouched(): void
    {
        OrderRefused::forget();
        OrderRefused::because('this_coupons_discount_budget_has_been_used_up');

        $said = (string) OrderRefused::message();

        $this->assertStringContainsString('budget has been used up', $said);
        $this->assertStringContainsString('has not been changed', $said, 'the coupon refusal lost the reassurance it has always carried');
    }

    // ---- the surfaces that answer a refused checkout ------------------------------------------------------

    /**
     * Every placement path reads the REASON rather than wording its own, so this one sentence reaches all seven.
     *
     * Read off the source rather than by driving seven responses, and the reason is what the assertion is for: the message is one
     * service's, so what decides whether a path tells the customer the truth is whether it ASKS. A path that printed
     * `translate('...out_of_stock')` unconditionally would send a customer whose cart changed looking for an item that is in stock. The
     * counts are the seven reads as they stand -- three in the app's order controller, three on the website, one in the module helper
     * that hands the refusal to the payment surfaces.
     */
    public function test_every_surface_that_answers_a_refused_checkout_reads_the_reason(): void
    {
        $readers = [
            'app/Http/Controllers/RestAPI/v1/OrderController.php' => 3,
            'app/Http/Controllers/Web/WebController.php' => 3,
            'app/Utils/module-helper.php' => 1,
        ];

        foreach ($readers as $file => $expected) {
            $this->assertSame(
                $expected,
                preg_match_all('/OrderRefused::(message|reason)\(\)/', (string) file_get_contents(base_path($file))),
                $file . ' no longer reads the refusal reason the number of times it did: a surface that stopped reading it tells a customer '
                . 'whose cart changed to go and look for an item that went out of stock',
            );
        }
    }

    /** And the writer names this refusal in exactly one place, so there is one sentence to keep right rather than seven. */
    public function test_the_writer_names_the_cart_refusal_once(): void
    {
        $this->assertSame(
            1,
            preg_match_all('/OrderRefused::because\(OrderRefused::CART_CHANGED\)/', (string) file_get_contents(base_path('app/Utils/OrderManager.php'))),
        );
    }
}
