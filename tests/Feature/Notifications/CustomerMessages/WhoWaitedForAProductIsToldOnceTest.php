<?php

namespace Tests\Feature\Notifications\CustomerMessages;

use App\Events\ProductStockMoved;
use App\Models\Product;
use App\Models\RestockProduct;
use App\Models\RestockProductCustomer;
use App\Models\Scopes\StillWaiting;
use App\Models\User;
use App\Services\CustomerMessages\MessageKind;
use Illuminate\Support\Facades\DB;

/** A request to be told is answered wherever the stock came back, for its own shade, once, and is kept as answered. */
class WhoWaitedForAProductIsToldOnceTest extends CustomerMessagesTestCase
{
    public function test_a_shelf_filled_by_a_writer_without_the_model_tells_the_topic_once_while_personal_messages_are_off(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        $request = $this->waitsFor(productId: 1, customers: [$customer]);

        ProductStockMoved::tell(productId: 1, before: 0, after: 10);
        ProductStockMoved::tell(productId: 1, before: 10, after: 11);

        $pushes = $this->pushesSent();
        $this->assertCount(1, $pushes);
        $this->assertSame("restock_{$request}_product_restock_1_topic", $pushes[0]->data()['message']['topic']);
        $this->assertSame('product_restocked', $pushes[0]->data()['message']['data']['status']);
        $this->assertSame(0, RestockProduct::query()->count(), 'nobody is waiting any more');
        $this->assertNotNull(RestockProductCustomer::query()->withoutGlobalScope(StillWaiting::class)->first()->told_at, 'and the request is kept as answered');
        $this->assertDatabaseCount('customer_messages', 0);
    }

    public function test_each_shade_answers_those_who_waited_for_it_and_leaves_the_others_waiting(): void
    {
        $this->shades(['Rose' => 0, 'Coral' => 0, 'Plum' => 3]);
        $this->waitsFor(productId: 1, customers: [$this->aCustomerWhoLivesIn('SA')], shade: 'Rose');
        $this->waitsFor(productId: 1, customers: [$this->aCustomerWhoLivesIn('SA')], shade: 'Coral');

        Product::query()->findOrFail(1)->update(['variation' => json_encode($this->variation(['Rose' => 5, 'Coral' => 0, 'Plum' => 3]))]);

        $this->assertCount(1, $this->pushesSent());
        $this->assertSame(['Coral'], RestockProduct::query()->pluck('variant')->all());
    }

    public function test_each_waiting_customer_is_told_on_the_first_channel_that_reaches_them(): void
    {
        $this->switchOn(MessageKind::BackInStock);
        $withAPhone = $this->aCustomerWhoLivesIn('SA');
        $withoutOne = $this->aCustomerWhoLivesIn('SA');
        $withoutOne->update(['cm_firebase_token' => null]);
        $this->waitsFor(productId: 1, customers: [$withAPhone, $withoutOne]);

        ProductStockMoved::tell(productId: 1, before: 0, after: 10);
        $this->assertSame([], $this->pushesSent(), 'the topic is not told beside the people');
        $this->sendWhatIsWaiting();
        $this->sendWhatIsWaiting();

        $this->assertCount(1, $this->pushesTo($withAPhone));
        $this->assertSame([], $this->emailsTo($withAPhone), 'one message for one thing');
        $this->assertSame(['product_restock_update', '1', 'paracetamol-sa', 'product_restocked'], array_map(
            fn (string $key): string => $this->pushesTo($withAPhone)[0]['data'][$key],
            ['type', 'product_id', 'slug', 'status'],
        ));
        $this->assertCount(1, $this->emailsTo($withoutOne));
        $this->assertStringContainsString('Paracetamol SA', $this->emailsTo($withoutOne)[0]->getHtmlBody());
    }

    public function test_whoever_is_not_told_before_it_sells_out_again_goes_on_waiting_and_is_told_the_next_time(): void
    {
        $this->switchOn(MessageKind::BackInStock);
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->waitsFor(productId: 1, customers: [$customer]);
        ProductStockMoved::tell(productId: 1, before: 0, after: 1);
        DB::table('products')->where('id', 1)->update(['current_stock' => 0]);

        $this->sendWhatIsWaiting();
        $this->assertSame([], $this->pushesTo($customer));
        $this->assertSame(1, RestockProductCustomer::query()->count());

        DB::table('products')->where('id', 1)->update(['current_stock' => 4]);
        $this->travel(1)->minutes();
        $this->gather();
        $this->sendWhatIsWaiting();
        $this->assertCount(1, $this->pushesTo($customer), 'the sweep finds what was put back without a word');
    }

    /** @param list<User> $customers */
    private function waitsFor(int $productId, array $customers, ?string $shade = null): int
    {
        $request = RestockProduct::create(['product_id' => $productId, 'variant' => $shade]);
        foreach ($customers as $customer) {
            RestockProductCustomer::create(['restock_product_id' => $request->id, 'customer_id' => $customer->id, 'variant' => $shade]);
        }

        return $request->id;
    }

    /** @param array<string, int> $quantities */
    private function shades(array $quantities): void
    {
        DB::table('products')->where('id', 1)->update(['variation' => json_encode($this->variation($quantities)), 'current_stock' => array_sum($quantities)]);
    }

    /** @param array<string, int> $quantities @return list<array{type: string, price: int, qty: int}> */
    private function variation(array $quantities): array
    {
        return array_map(static fn (string $shade, int $quantity): array => ['type' => $shade, 'price' => 100, 'qty' => $quantity], array_keys($quantities), $quantities);
    }
}
