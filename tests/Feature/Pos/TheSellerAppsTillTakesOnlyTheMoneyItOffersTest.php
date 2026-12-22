<?php

namespace Tests\Feature\Pos;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The seller app's till offers cash, card and wallet. A sale said to be paid any other way is not written: it would be settled as money the
 * platform holds, although nobody has checked that anything was paid.
 */
class TheSellerAppsTillTakesOnlyTheMoneyItOffersTest extends SellerAppTillTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 100.0);
    }

    /** @return array<string, array{0: mixed}> */
    public static function whatTheTillDoesNotOffer(): array
    {
        return [
            'a payment somebody still has to check' => ['offline_payment'],
            'money at the door by another name' => ['cash_on_delivery'],
            'a gateway' => ['paymob_accept'],
            'a list' => [['cash']],
        ];
    }

    #[DataProvider('whatTheTillDoesNotOffer')]
    public function test_a_sale_paid_another_way_is_not_written(mixed $paymentMethod): void
    {
        foreach (['instant', 'delivery'] as $fulfillment) {
            $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => $paymentMethod, 'paid_amount' => 100, 'fulfillment' => $fulfillment])
                ->assertStatus(422)->assertJsonPath('errors.0.code', 'payment_method');
        }

        $this->assertNothingWasSold();
    }

    /** @return array<string, array{0: ?string, 1: string}> */
    public static function whatTheTillOffers(): array
    {
        return [
            'cash' => ['cash', 'cash'],
            'cash, written as an older build writes it' => [' Cash ', 'cash'],
            'none named, which the receipt calls cash' => [null, 'cash'],
            'a card' => ['card', 'card'],
            'the wallet' => ['wallet', 'wallet'],
        ];
    }

    #[DataProvider('whatTheTillOffers')]
    public function test_a_sale_paid_as_the_till_offers_is_written_as_that(?string $posted, string $written): void
    {
        $this->sellInTheApp([$this->lineOf(self::PRODUCT)], ['payment_method' => $posted, 'paid_amount' => 1000])->assertOk();

        $this->assertSame([$written], DB::table('orders')->pluck('payment_method')->all());
    }
}
