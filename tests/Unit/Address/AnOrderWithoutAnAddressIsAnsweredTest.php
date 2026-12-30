<?php

namespace Tests\Unit\Address;

use App\Models\Order;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * DEF-PORT-229: a sale at the counter and an order of files alone keep no address. Reading the empty field left an error of the reader of JSON behind, and the answer that
 * carried the order was refused with it, though nothing was wrong with the answer.
 */
class AnOrderWithoutAnAddressIsAnsweredTest extends TestCase
{
    public static function fieldsWithoutAnAddress(): array
    {
        return ['nothing was kept' => [null], 'an empty text was kept' => ['']];
    }

    #[DataProvider('fieldsWithoutAnAddress')]
    public function test_an_order_without_an_address_is_answered(?string $kept): void
    {
        $order = (new Order())->setRawAttributes(['id' => 1, 'shipping_address_data' => $kept, 'billing_address_data' => $kept]);

        $answer = response()->json($order)->getData();

        $this->assertEquals((object) [], $answer->shipping_address_data);
        $this->assertEquals((object) [], $answer->billing_address_data);
        $this->assertNull($order->shipping_address_data);
        $this->assertSame(JSON_ERROR_NONE, json_last_error(), 'reading an empty field leaves no error for whatever is answered next');
    }

    public function test_an_address_is_read_as_it_was_kept(): void
    {
        $order = (new Order())->setRawAttributes(['id' => 1, 'shipping_address_data' => '{"city":"Riyadh","phone":"+966500000000"}']);

        $this->assertEquals((object) ['city' => 'Riyadh', 'phone' => '+966500000000'], $order->shipping_address_data);
    }
}
