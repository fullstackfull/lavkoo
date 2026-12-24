<?php

namespace Tests\Feature\Pos;

use App\Services\Pos\PosSaleKeys;
use Illuminate\Support\Facades\DB;

/** The phone lost the answer to a write-off and sends the sale once more, or a second phone holds the same queue: the shop has let that sale go (`k:468`). */
class ASaleTheShopWroteOffIsNeverRecordedTest extends SellerAppTillTestCase
{
    public function test_a_sale_sent_under_a_key_that_was_written_off_is_refused_and_sells_nothing(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 100, till: self::VENDOR_TILL, price: 10.0);
        app(PosSaleKeys::class)->claim(sellerId: self::SELLER_ID, key: 'written-off');
        $sale = $this->quotedByTheApp(cart: [$this->lineOf(self::PRODUCT)]);

        $answer = $this->sellInTheApp(cart: $sale['lines'], idempotencyKey: 'written-off');

        $answer->assertStatus(409);
        $this->assertSame('sale_written_off', $answer->json('code'));
        $this->assertNull($answer->json('order_id'), 'an answer that names an order is a sale to the app');
        $this->assertSame([0, 0], [DB::table('orders')->count(), DB::table('wallet_transactions')->count()]);

        $this->sellInTheApp(cart: $sale['lines'], idempotencyKey: 'another-sale')->assertOk();
        $this->assertSame(1, DB::table('orders')->count(), 'the same cart under its own key is a sale like any other');
    }
}
