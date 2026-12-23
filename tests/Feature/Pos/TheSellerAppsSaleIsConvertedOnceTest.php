<?php

namespace Tests\Feature\Pos;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Which figures of a sale made in the seller app are in the money the shop shows, and which are already in the unit the books are kept in.
 *
 * THE UNITS, each read where it is written. A product's price is converted where a product is SAVED (`Convert::usd()` in the seller API's
 * product writer, `currencyConverter()` in the panels'), so `products.unit_price` is in the stored unit, and so are the total worked out of
 * it, `orders.order_amount` and `users.wallet_balance`. Two figures arrive as a cashier typed them, in the money the app shows: the cash, and
 * an extra discount given as an amount. A coupon's discount is what the server told the app, in the stored unit.
 *
 * MEASURED before the repair, with prices in dollars and a shop in riyals at 3.75. A sale of 10.01 took **2.67** from the wallet and wrote 2.67
 * into `orders.paid_amount` beside an `order_amount` of 10.01, because the total was divided by the rate once more. Cash was compared with the
 * stored total as it was typed, so **10.01 riyals** paid for goods the app showed at 37.54. And ten riyals of extra discount took ten
 * dollars off.
 *
 * With one currency none of this is a conversion and no figure of a sale moves; the last cases hold that. Whether cash pays for the sale is
 * asked of the figure on the screen there too: it is rounded to the shop's decimals, and two sales in five came to a little more than it said.
 */
class TheSellerAppsSaleIsConvertedOnceTest extends SellerAppTillTestCase
{
    private const NOT_ENOUGH = 'Paid amount is less than total amount';

    public function test_a_wallet_sale_takes_the_figure_the_order_is_written_with(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 10.01);
        $this->showTheShopInRiyalsAtARate();

        $this->assertSame(37.54, $this->quotedByTheApp([$this->lineOf(self::PRODUCT)])['total'], 'what the app shows');
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)])->assertOk();

        $this->assertSame([10.01, 10.01, 10.01], $this->amountsOfTheLastOrder());
        $this->assertSame([10.01, 989.99], [$this->takenFromTheWallet(), $this->walletBalance()]);
    }

    /** The balance is in the stored unit as well, so it is measured against the stored total. A quarter of it used to be enough. */
    #[DataProvider('balances')]
    public function test_the_balance_is_measured_against_the_stored_figure(float $balance, bool $isEnough): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 10.01);
        $this->showTheShopInRiyalsAtARate();
        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => $balance]);

        $answer = null;
        $wasBegun = $this->beginsASale(function () use (&$answer): void {
            $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], idempotencyKey: 'one-sale')->assertOk();
        });

        if ($isEnough) {
            $this->assertNotNull($answer->json('order_id'));
            $this->assertTrue($wasBegun);
            $this->assertSame(0.0, $this->walletBalance());

            return;
        }
        $this->assertTrue($answer->json('need_balance'));
        $this->assertFalse($wasBegun, 'the sale was begun before its balance was judged');
        $this->assertNothingWasSold();
        $this->assertSame($balance, $this->walletBalance());
    }

    /** @return array<string, array{0: float, 1: bool}> */
    public static function balances(): array
    {
        return ['exactly the sale' => [10.01, true], 'a cent short' => [10.0, false], 'the total divided by the rate' => [2.67, false]];
    }

    /** @param float|null $paid what the order records as paid, in the stored unit, or null for a sale that is refused */
    #[DataProvider('cash')]
    public function test_cash_is_read_in_the_money_the_app_shows(float $riyals, ?float $paid): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 10.01);
        $this->showTheShopInRiyalsAtARate();

        $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => 'cash', 'paid_amount' => $riyals]);

        if ($paid === null) {
            $answer->assertStatus(403);
            $this->assertSame(self::NOT_ENOUGH, $answer->json('message'));
            $this->assertNothingWasSold();

            return;
        }
        $answer->assertOk();
        $this->assertSame([10.01, 10.01, $paid], $this->amountsOfTheLastOrder());
        $order = $this->lastOrder();
        $this->assertGreaterThanOrEqual((float) $order->order_amount, (float) $order->paid_amount, 'a sale paid in full is recorded as short');
    }

    /** @return array<string, array{0: float, 1: float|null}> */
    public static function cash(): array
    {
        return [
            'the figure on the screen' => [37.54, 10.010666667],
            'a note, with change to come' => [50.0, 13.333333333],
            'a halala under the figure on the screen' => [37.53, null],
            'the stored figure, which is a quarter of the price' => [10.01, null],
        ];
    }

    /** Read down as often as up: 10.13 stored is 37.9875 and shown as 37.99, 10.11 is 37.9125 and shown as 37.91, which is worth a little less. */
    public function test_a_figure_the_screen_rounded_down_pays_for_the_sale_in_full(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 10.11);
        $this->showTheShopInRiyalsAtARate();
        $shown = $this->quotedByTheApp([$this->lineOf(self::PRODUCT)])['total'];

        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => 'cash', 'paid_amount' => $shown])->assertOk();

        $this->assertSame([37.91, [10.11, 10.11, 10.11]], [$shown, $this->amountsOfTheLastOrder()]);
    }

    /** 375 riyals less ten is 365, and 15% on that makes 419.75: at the quote, at the sale and in the row of the order. */
    public function test_an_extra_discount_typed_in_riyals_comes_off_as_riyals(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 100.0);
        $this->showTheShopInRiyalsAtARate();
        $this->taxTheShelf(type: 'order_wise');
        $discount = ['extra_discount' => 10, 'extra_discount_type' => 'amount'];

        $quote = $this->quotedByTheApp([$this->lineOf(self::PRODUCT)], $discount);
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], $discount + ['payment_method' => 'cash', 'paid_amount' => $quote['total']])->assertOk();

        $this->assertSame(419.75, $quote['total']);
        $this->assertSame([111.933333333, 111.933333333, 111.933333333], $this->amountsOfTheLastOrder());
        $this->assertSame([2.666666667, 'amount'], [round((float) $this->lastOrder()->extra_discount, 9), $this->lastOrder()->extra_discount_type]);
        $this->assertSame([14.6], $this->linesOfTheLastOrder('tax'));
    }

    /** A percentage is a percentage in any money, and is recorded as the figure that was typed. */
    public function test_a_percentage_is_not_money_and_is_not_converted(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 100.0);
        $this->showTheShopInRiyalsAtARate();

        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['extra_discount' => 10, 'extra_discount_type' => 'percent'])->assertOk();

        $this->assertSame([90.0, 90.0, 90.0], $this->amountsOfTheLastOrder());
        $this->assertSame([10.0, 'percent'], [(float) $this->lastOrder()->extra_discount, $this->lastOrder()->extra_discount_type]);
    }

    /**
     * A market that sells in its own currency keeps its prices in it and converts nothing, so what is typed for its goods is dinars. Judged at
     * the platform's rate, 10.015 dinars would have been 2.67 of whatever this sale is in.
     */
    public function test_a_sale_in_a_markets_own_money_takes_the_figures_typed_as_they_stand(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 10.015);
        $this->sellTheShelfInKuwaitsOwnMoney();
        $cash = static fn (float $dinars): array => ['payment_method' => 'cash', 'paid_amount' => $dinars];

        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], $cash(10.014))->assertStatus(403);
        $this->assertNothingWasSold();

        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], $cash(10.015))->assertOk();
        $this->assertSame([10.015, 10.015, 10.015], $this->amountsOfTheLastOrder());
        $this->assertSame('KWD', $this->lastOrder()->currency_code, 'the sale was not written in dinars, so this proves nothing about them');

        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['extra_discount' => 1, 'extra_discount_type' => 'amount'] + $cash(9.015))->assertOk();
        $this->assertSame([9.015, 9.015, 9.015], $this->amountsOfTheLastOrder());
        $this->assertSame(1.0, (float) $this->lastOrder()->extra_discount);
    }

    // ---- one currency, which is how the platform runs today -------------------------------------------------------------

    public function test_with_one_currency_the_stored_figure_is_the_figure_shown(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 37.54);

        $this->assertSame(37.54, $this->quotedByTheApp([$this->lineOf(self::PRODUCT)])['total']);
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)])->assertOk();

        $this->assertSame([[37.54, 37.54, 37.54], 37.54], [$this->amountsOfTheLastOrder(), $this->takenFromTheWallet()]);
    }

    public function test_with_one_currency_what_is_typed_is_taken_as_it_stands(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 37.54);
        $discount = ['extra_discount' => 10, 'extra_discount_type' => 'amount', 'payment_method' => 'cash'];

        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['paid_amount' => 27.53] + $discount)->assertStatus(403);
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['paid_amount' => 30] + $discount)->assertOk();

        $this->assertSame([27.54, 27.54, 30.0], $this->amountsOfTheLastOrder());
        $this->assertSame(10.0, (float) $this->lastOrder()->extra_discount);
    }

    /**
     * The app shows a total to the nearest unit of the currency, and the sale compared the cash with the total before that rounding: 11.51 was
     * asked for, 11.51 was handed over, and 11.51 was less than 11.5115. The app puts a refused sale of that kind away to be sent again.
     *
     * @param array<string, mixed> $discounts
     */
    #[DataProvider('totalsTheScreenRounds')]
    public function test_with_one_currency_cash_at_the_figure_shown_pays_for_the_sale(
        float $price,
        array $discounts,
        float $costs,
        float $shown,
    ): void {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: $price);
        $this->taxTheShelf(type: 'order_wise');
        $this->makeTheShopsCoupon(['discount' => 1.5]);
        $sale = $discounts + ['payment_method' => 'cash'];
        $this->assertSame($shown, $this->quotedByTheApp([$this->lineOf(self::PRODUCT)], $discounts)['total']);

        $answer = $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['paid_amount' => round($shown - 0.01, 2)] + $sale);
        $answer->assertStatus(403);
        $this->assertSame(self::NOT_ENOUGH, $answer->json('message'));
        $this->assertNothingWasSold();

        foreach ([[$shown, max($costs, $shown)], [$costs, $costs], [50.0, 50.0]] as [$handedOver, $paid]) {
            $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['paid_amount' => $handedOver] + $sale)->assertOk();
            $this->assertSame([$costs, $costs, $paid], $this->amountsOfTheLastOrder(), "{$handedOver} handed over");
        }
    }

    /**
     * The price, the discounts, what the sale costs and what the app shows for it.
     *
     * @return array<string, array{0: float, 1: array<string, mixed>, 2: float, 3: float}>
     */
    public static function totalsTheScreenRounds(): array
    {
        return [
            'rounded down' => [10.01, [], 11.5115, 11.51],
            'rounded up' => [10.05, [], 11.5575, 11.56],
            'a coupon, rounded down' => [10.04, ['coupon_code' => self::COUPON, 'coupon_discount_amount' => 1.5], 9.821, 9.82],
            'an amount off, rounded down' => [10.03, ['extra_discount' => 0.35, 'extra_discount_type' => 'amount'], 11.132, 11.13],
            // 0.7056 off is written 0.71 on the screen before it is taken off, so the app adds up 10.77616.
            'a percentage off, rounded down' => [10.08, ['extra_discount' => 7, 'extra_discount_type' => 'percent'], 10.78056, 10.78],
        ];
    }

    /** The same of a storefront that sells in dinars: its app shows three decimals, and the fourth is nobody's to hand over. */
    public function test_a_dinar_sale_is_paid_by_the_fils_the_app_shows(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 10.0154);
        $this->sellTheShelfInKuwaitsOwnMoney();
        $this->assertSame(10.015, $this->quotedByTheApp([$this->lineOf(self::PRODUCT)])['total']);

        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => 'cash', 'paid_amount' => 10.014])->assertStatus(403);
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => 'cash', 'paid_amount' => 10.015])->assertOk();

        $this->assertSame([10.0154, 10.0154, 10.0154], $this->amountsOfTheLastOrder());
    }

    /** @return array{0: float, 1: float, 2: float} what the order costs, what it cost at first and what was paid */
    private function amountsOfTheLastOrder(): array
    {
        $order = $this->lastOrder();

        return [round((float) $order->order_amount, 9), round((float) $order->init_order_amount, 9), round((float) $order->paid_amount, 9)];
    }

    private function walletBalance(): float
    {
        return round((float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'), 9);
    }
}
