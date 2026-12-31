<?php

namespace Tests\Feature\Notifications\CustomerMessages;

use App\Events\OrderChangedStatus;
use App\Events\RefundEvent;
use App\Models\Order;
use App\Services\CustomerMessages\MessageKind;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An order that left, arrived, was cancelled or paid back is told to its customer by a letter, once, also to a guest, and only for the kinds that are switched on. */
class ALetterFollowsTheOrderTest extends CustomerMessagesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('delivery_type')->nullable();
            $table->string('delivery_service_name')->nullable();
            $table->string('third_party_delivery_tracking_id')->nullable();
        });
        Schema::create('refund_requests', static function (Blueprint $table): void {
            $table->id();
            foreach (['order_details_id', 'customer_id', 'product_id', 'order_id'] as $number) {
                $table->integer($number);
            }
            $table->string('status');
            $table->decimal('amount', 24, 3);
            $table->longText('refund_reason');
            $table->timestamps();
        });
    }

    public function test_a_shipped_order_writes_one_letter_with_its_parcel_whichever_door_moved_it(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->insertOrder(100001, $this->sold(['customer_id' => $customer->id, 'order_status' => 'processing']));
        $this->switchOn(MessageKind::OrderShipped);

        Order::query()->findOrFail(100001)->update(['order_status' => 'out_for_delivery', 'third_party_delivery_tracking_id' => 'TRK-5531']);
        OrderChangedStatus::tell(orderId: 100001, status: 'out_for_delivery', previous: 'processing');
        $this->sendWhatIsWaiting();
        $this->sendWhatIsWaiting();

        $letters = $this->emailsTo($customer);
        $this->assertCount(1, $letters);
        $this->assertStringContainsString('100001', $letters[0]->getHtmlBody());
        $this->assertStringContainsString('TRK-5531', $letters[0]->getHtmlBody());
        $this->assertSame([], $this->pushesTo($customer), 'the phone is told by the notice of the order itself');
    }

    public function test_a_guest_reads_the_letter_at_the_address_of_the_order(): void
    {
        $this->switchOn(MessageKind::OrderDelivered);
        $this->insertOrder(100002, $this->sold(['customer_id' => 77, 'is_guest' => 1, 'order_status' => 'out_for_delivery', 'shipping_address_data' => json_encode(['contact_person_name' => 'A guest', 'email' => 'guest@example.test'])]));

        Order::query()->findOrFail(100002)->update(['order_status' => 'delivered']);
        $this->sendWhatIsWaiting();

        $this->assertCount(1, $this->emailsTo('guest@example.test'));
        $this->assertStringNotContainsString('guest@example.test', json_encode(DB::table('customer_messages')->get()), 'the address is read from the order and not kept a second time');
    }

    public function test_nothing_is_written_while_its_kind_is_off_nor_for_an_order_that_moved_on(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->insertOrder(100003, $this->sold(['customer_id' => $customer->id, 'order_status' => 'processing']));

        Order::query()->findOrFail(100003)->update(['order_status' => 'canceled']);
        $this->switchOn(MessageKind::OrderShipped);
        OrderChangedStatus::tell(orderId: 100003, status: 'out_for_delivery');
        $this->sendWhatIsWaiting();

        $this->assertSame([], $this->emailsTo($customer));
        $this->assertSame('no_longer_true', $this->outcomeOf(MessageKind::OrderShipped, $customer)['reason']);
        $this->assertDatabaseCount('customer_messages', 1);
    }

    public function test_the_letter_of_a_refund_names_the_amount_in_the_money_of_the_order(): void
    {
        $this->switchOn(MessageKind::OrderRefunded);
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->insertOrder(100004, $this->sold(['customer_id' => $customer->id, 'order_status' => 'delivered']));
        DB::table('refund_requests')->insert(['id' => 9, 'order_details_id' => 1, 'customer_id' => $customer->id, 'status' => 'refunded', 'amount' => 41.5, 'product_id' => 1, 'order_id' => 100004, 'refund_reason' => 'x']);

        event(new RefundEvent(status: 'refunded', order: Order::query()->findOrFail(100004), refund: ['id' => 9], orderDetails: null));
        $this->sendWhatIsWaiting();

        $this->assertStringContainsString('41.5', $this->emailsTo($customer)[0]->getHtmlBody());
    }

    /** @param array<string, mixed> $order @return array<string, mixed> */
    private function sold(array $order): array
    {
        return $order + ['order_type' => 'default_type', 'payment_status' => 'paid', 'order_amount' => 100, 'seller_id' => 1, 'seller_is' => 'admin'];
    }
}
