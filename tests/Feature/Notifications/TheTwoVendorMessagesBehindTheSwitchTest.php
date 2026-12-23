<?php

namespace Tests\Feature\Notifications;

use App\Events\RefundEvent;
use App\Models\NotificationMessage;
use App\Models\Order;
use App\Utils\OrderManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Storefront\OrderNotificationTestCase;

/**
 * Owner-decisions item 18: two messages a vendor can edit on the admin's push screen, that the application raises, and that no vendor has
 * ever received, because `PushNotificationTrait::pushNotificationMessage()`'s key map carries neither key -- so the lookup read no row, the
 * send found no message, and nothing left the server.
 *
 *   - `order_edit_due_payment_message`, raised by `OrderManager::sendPushNotificationAfterDuePayment()` when the customer pays the due
 *     amount of an edited order, carried by `OrderEditDuePaymentEvent` and its listener.
 *   - `refund_request_message`, which `RefundListener` is meant to choose when a refund is REQUESTED. Its arm of that listener's
 *     if/elseif chain was unreachable as well: `$status == 'refund_request'` sat under a condition that ran only when the status WAS
 *     `rejected` or `refunded`, so a new request fell through and was sent under the wording of a staff status change.
 *
 * Sending them starts two messages arriving on a real vendor's device, which is the owner's decision and not a session's, so the code is
 * written and dormant behind `config('gcc.notifications.vendor_due_payment_and_refund_request')`. Both states are asserted here: with the
 * switch OFF this platform behaves exactly as it does today, to the message key; with it ON each is sent under the operator's own row, and
 * that row still decides whether it is sent at all.
 *
 * Driven through the real raisers, the real listeners and the real push trait, with the push service faked at its HTTP boundary, so what is
 * read is the request body that would have left the server.
 */
class TheTwoVendorMessagesBehindTheSwitchTest extends OrderNotificationTestCase
{
    private const SWITCH = 'gcc.notifications.vendor_due_payment_and_refund_request';

    private const DUE_PAYMENT = 'order_edit_due_payment_message';

    private const NEW_REQUEST = 'refund_request_message';

    private const STATUS_CHANGE = 'refund_request_status_changed_by_admin';

    private const REJECTION = 'refund_request_canceled_message';

    private const REFUND = 'order_refunded_message';

    private const ORDER = 9103;

    private const REFUND_ID = 77;

    /** The text of each vendor row, so that a key pointed at the wrong row sends the wrong words rather than none. */
    private const TEXT = [
        self::NEW_REQUEST => 'A refund of order {orderId} was asked for',
        self::STATUS_CHANGE => 'The refund of order {orderId} was answered',
        self::REJECTION => 'The refund of order {orderId} was rejected',
        self::REFUND => 'Order {orderId} was refunded to the buyer',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::TEXT as $key => $text) {
            NotificationMessage::query()->updateOrCreate(['user_type' => 'seller', 'key' => $key], ['message' => $text, 'status' => 1]);
        }
    }

    // ---- the switch off: the platform of today -----------------------------------------------------------------------------------

    public function test_with_the_switch_off_the_due_payment_reaches_no_device(): void
    {
        $this->aVendorOrder();

        $this->theCustomerPaysTheDueAmount();

        $this->assertSame([], $this->pushesSent(), 'the key is not in the map, so the send finds no message');
    }

    public function test_with_the_switch_off_a_new_refund_request_is_sent_under_the_staff_status_change_message(): void
    {
        $this->aVendorOrder();

        $this->aRefundIs(status: 'refund_request');

        $this->assertSame(self::STATUS_CHANGE, $this->theKeyOfTheOnePushSent(), 'the wording a new request has always borrowed');
    }

    // ---- the switch on -----------------------------------------------------------------------------------------------------------

    public function test_with_the_switch_on_the_vendor_is_told_of_the_due_payment(): void
    {
        config([self::SWITCH => true]);
        $this->aVendorOrder();

        $this->theCustomerPaysTheDueAmount();

        $push = $this->theOnePushSent()->data()['message'];

        $this->assertSame('seller-device', $push['token']);
        $this->assertSame(self::DUE_PAYMENT, $push['data']['message_key']);
        $this->assertSame('Order ' . self::ORDER . ' has a payment due', $push['notification']['body'], "the operator's own words for this message");
    }

    public function test_with_the_switch_on_a_new_refund_request_carries_the_message_written_for_it(): void
    {
        config([self::SWITCH => true]);
        $this->aVendorOrder();

        $this->aRefundIs(status: 'refund_request');

        $push = $this->theOnePushSent()->data()['message'];

        $this->assertSame(self::NEW_REQUEST, $push['data']['message_key']);
        $this->assertSame('A refund of order ' . self::ORDER . ' was asked for', $push['notification']['body']);
        $this->assertSame('refund', $push['data']['type'], 'a refund push, as its neighbours are');
        $this->assertSame((string) self::REFUND_ID, $push['data']['refund_id']);
    }

    /** Nothing that arrives today stops arriving: an installation whose operator has never opened the screen holds no row for the new key. */
    public function test_with_the_switch_on_a_new_request_keeps_todays_message_when_the_operator_has_no_row_for_the_new_one(): void
    {
        config([self::SWITCH => true]);
        NotificationMessage::query()->where(['user_type' => 'seller', 'key' => self::NEW_REQUEST])->delete();
        $this->aVendorOrder();

        $this->aRefundIs(status: 'refund_request');

        $this->assertSame(self::STATUS_CHANGE, $this->theKeyOfTheOnePushSent());
    }

    /** A row that exists and is switched off IS a decision, taken for this event, and it is obeyed. */
    public function test_with_the_switch_on_a_new_request_sends_nothing_when_the_operator_switched_its_message_off(): void
    {
        config([self::SWITCH => true]);
        NotificationMessage::query()->where(['user_type' => 'seller', 'key' => self::NEW_REQUEST])->update(['status' => 0]);
        $this->aVendorOrder();

        $this->aRefundIs(status: 'refund_request');

        $this->assertSame([], $this->pushesSent(), 'the vendor asked not to be told about a new request');
    }

    public function test_with_the_switch_on_the_due_payment_obeys_the_operators_switch_too(): void
    {
        config([self::SWITCH => true]);
        NotificationMessage::query()->where(['user_type' => 'seller', 'key' => self::DUE_PAYMENT])->update(['status' => 0]);
        $this->aVendorOrder();

        $this->theCustomerPaysTheDueAmount();

        $this->assertSame([], $this->pushesSent());
    }

    // ---- every other state of a refund, in both switch states ---------------------------------------------------------------------

    /** @return array<string, array{string, string}> */
    public static function theOtherStatesOfARefund(): array
    {
        return [
            'rejected' => ['rejected', self::REJECTION],
            'refunded' => ['refunded', self::REFUND],
            'approved by the staff' => ['approved', self::STATUS_CHANGE],
            'paid by the vendor' => ['refund_paid', self::STATUS_CHANGE],
        ];
    }

    #[DataProvider('theOtherStatesOfARefund')]
    public function test_every_other_state_of_a_refund_is_sent_under_the_message_it_was_sent_under_before(string $status, string $expectedKey): void
    {
        $this->aVendorOrder();

        $this->aRefundIs(status: $status);

        $this->assertSame($expectedKey, $this->theKeyOfTheVendorsPush(), 'the switch changes one state of a refund and no other');
    }

    #[DataProvider('theOtherStatesOfARefund')]
    public function test_every_other_state_is_unchanged_with_the_switch_on(string $status, string $expectedKey): void
    {
        config([self::SWITCH => true]);
        $this->aVendorOrder();

        $this->aRefundIs(status: $status);

        $this->assertSame($expectedKey, $this->theKeyOfTheVendorsPush());
    }

    // ---- no message of the two prints an amount ----------------------------------------------------------------------------------

    /**
     * A push about a due payment or a refund says that it happened and which order it is about, and leaves the figure to the screen it opens, which prints it in
     * the order's own currency (i:140). So there is no amount in it that could be in the wrong one: neither in the words nor in the data beside them.
     */
    public function test_neither_a_due_payment_nor_a_refund_carries_an_amount(): void
    {
        config([self::SWITCH => true]);
        $this->aVendorOrder();
        Order::query()->whereKey(self::ORDER)->update(['order_amount' => 4321.987, 'currency_code' => 'KWD', 'currency_rate' => 1]);

        $this->theCustomerPaysTheDueAmount();
        foreach (['refund_request', 'approved', 'rejected', 'refunded'] as $status) {
            $this->aRefundIs(status: $status, amount: 1234.567);
        }

        $pushes = $this->pushesSent();
        $this->assertCount(7, $pushes, 'the due payment, and each state of the refund: the last two tell the customer as well');
        foreach ($pushes as $push) {
            $said = (string) json_encode($push->data()['message']);
            $this->assertDoesNotMatchRegularExpression('/4[,.]?321|1[,.]?234|KWD|SAR/', $said);
        }
    }

    // ---- the world ---------------------------------------------------------------------------------------------------------------

    /** An order of a vendor, sold in the default storefront, whose seller has a device. */
    private function aVendorOrder(): Order
    {
        $seller = $this->sellerWhoReads(null);
        $customer = $this->makeCustomer(['cm_firebase_token' => 'customer-device']);

        return $this->sellOrderIn(country: 'SA', orderId: self::ORDER, orderColumns: [
            'customer_id' => $customer->id, 'seller_id' => $seller->id, 'seller_is' => 'seller', 'order_status' => 'confirmed',
        ]);
    }

    /** The due payment as the platform raises it: the one caller of the event, reached from the till, the website and the customer API. */
    private function theCustomerPaysTheDueAmount(): void
    {
        OrderManager::sendPushNotificationAfterDuePayment(order: Order::findOrFail(self::ORDER));
    }

    /** The refund as its four raisers pass it: the event carries the row itself, and the only field the push reads is its id. */
    private function aRefundIs(string $status, float $amount = 0): void
    {
        event(new RefundEvent(
            status: $status,
            order: Order::findOrFail(self::ORDER),
            refund: ['id' => self::REFUND_ID, 'amount' => $amount],
            orderDetails: null,
        ));
    }

    private function theKeyOfTheOnePushSent(): string
    {
        return (string) $this->theOnePushSent()->data()['message']['data']['message_key'];
    }

    /** The key of the push the VENDOR was sent, of the one or two a refund sends (a refund also tells the customer). */
    private function theKeyOfTheVendorsPush(): string
    {
        foreach ($this->pushesSent() as $push) {
            if (($push->data()['message']['token'] ?? null) === 'seller-device') {
                return (string) $push->data()['message']['data']['message_key'];
            }
        }

        $this->fail('the vendor was sent nothing');
    }
}
