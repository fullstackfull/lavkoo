<?php

namespace Tests\Feature\Notifications;

use App\Events\OrderEditDuePaymentEvent;
use App\Events\OrderStatusEvent;
use App\Events\RefundEvent;
use App\Models\NotificationMessage;
use App\Models\Order;
use App\Models\User;
use App\Traits\PushNotificationTrait;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FakesThePushService;

/**
 * I1-02's first clause: the push payload per order-status key and user type, pinned as it is.
 *
 * PushBodyLanguageTest proves the BODY, and only for four of the 33 keys of `pushNotificationMessage`'s map. The rest of what a device
 * receives -- the title, the type, the order and order-detail ids, the message key, the delivery man's charge, the expected delivery date
 * and the refund branch -- was named by no test, and neither was the map itself: a key pointed at the wrong `notification_messages` row
 * would send the wrong message in perfectly good English and nothing would notice.
 *
 * So three things are pinned here, each for its own reason:
 *
 *   1. THE MAP, all 33 entries, each key seeded with a text that names it. A mis-pointed entry then returns the wrong text rather than no
 *      text, which is the failure a smoke test cannot see. Eight of the 33 differ from the key they are reached by (`pending` reads
 *      `order_pending_message`), and those eight are the order-status ones -- the half of this criterion's wording.
 *   2. THE PAYLOAD PER USER TYPE, through the real events, because the payload is NOT the same for the four recipients and nothing said
 *      so: a seller's push becomes `type: refund` and carries a `refund_id` when the data names a refund, a delivery man's carries the
 *      charge and the expected date and NO message key at all, and a promoter's is a different title and a different type.
 *   3. `deviceData()`'s FIXED KEY LIST, which is the reason to pin a payload here rather than at each sender: every push is filtered
 *      through that list, so a key a sender adds and the list does not name never leaves the server. That already cost K-11 a CI run.
 *
 * TWO KEYS PRODUCTION CODE PASSES WERE NOT IN THE MAP, which pinning it is how one finds: `refund_request_message`
 * (`RefundListener`, when a refund is REQUESTED) and `order_edit_due_payment_message`
 * (`OrderManager::sendPushNotificationAfterDuePayment`). Both are seeded by `InstallationTrail`, both are classified NECESSARY by
 * `NotificationTypeRegistry`, and both are offered to a vendor by `PushNotificationService`'s settings screen -- and the one function
 * that turns a key into a row carried neither, so the lookup found no row, the send found no message and the seller was told nothing.
 *
 * Since 2026-12-07 both entries exist and are DORMANT, behind `config('gcc.notifications.vendor_due_payment_and_refund_request')`,
 * because turning them on starts two messages arriving on a real seller's device -- item 18 of the owner's register, which is the
 * owner's to answer and not a session's. Both states are asserted below: with the switch off this class pins exactly the 33-key map it
 * always pinned, and with it on each of the two reads the operator's own row. What the vendor is then sent, through the real raisers and
 * listeners, is `Tests\Feature\Notifications\TheTwoVendorMessagesBehindTheSwitchTest`.
 *
 * The push service is faked at its HTTP boundary, so what is read is the request body that would have left the server.
 */
class ThePushPayloadIsPinnedPerKeyAndUserTypeTest extends ApiAddressTestCase
{
    use FakesThePushService;

    private const ORDER_ID = 100001;

    /** Every entry of `pushNotificationMessage`'s map: the key a sender passes => the `notification_messages` key it reads. */
    private const MAP = [
        'pending' => 'order_pending_message',
        'confirmed' => 'order_confirmation_message',
        'processing' => 'order_processing_message',
        'out_for_delivery' => 'out_for_delivery_message',
        'delivered' => 'order_delivered_message',
        'returned' => 'order_returned_message',
        'failed' => 'order_failed_message',
        'canceled' => 'order_canceled',
        'order_refunded_message' => 'order_refunded_message',
        'refund_request_canceled_message' => 'refund_request_canceled_message',
        'new_order_message' => 'new_order_message',
        'order_edit_message' => 'order_edit_message',
        'order_edit_return_amount_message' => 'order_edit_return_amount_message',
        'new_order_assigned_message' => 'new_order_assigned_message',
        'delivery_man_assign_by_admin_message' => 'delivery_man_assign_by_admin_message',
        'order_rescheduled_message' => 'order_rescheduled_message',
        'expected_delivery_date' => 'expected_delivery_date',
        'message_from_admin' => 'message_from_admin',
        'message_from_seller' => 'message_from_seller',
        'message_from_delivery_man' => 'message_from_delivery_man',
        'message_from_customer' => 'message_from_customer',
        'refund_request_status_changed_by_admin' => 'refund_request_status_changed_by_admin',
        'withdraw_request_status_message' => 'withdraw_request_status_message',
        'cash_collect_by_seller_message' => 'cash_collect_by_seller_message',
        'cash_collect_by_admin_message' => 'cash_collect_by_admin_message',
        'fund_added_by_admin_message' => 'fund_added_by_admin_message',
        'delivery_man_charge' => 'delivery_man_charge',
        'product_request_approved_message' => 'product_request_approved_message',
        'product_request_rejected_message' => 'product_request_rejected_message',
        'customer_block_message' => 'customer_block_message',
        'customer_unblock_message' => 'customer_unblock_message',
        'your_referred_customer_has_been_place_order' => 'your_referred_customer_has_been_place_order',
        'your_referred_customer_order_has_been_delivered' => 'your_referred_customer_order_has_been_delivered',
    ];

    /** The complete set of keys a device is sent, as `deviceData()` names them. `storefront` is added only when a market is in force. */
    private const PAYLOAD_KEYS = [
        'title', 'body', 'image', 'order_id', 'order_details_id', 'refund_id', 'deliveryman_charge', 'expected_delivery_date',
        'type', 'is_read', 'message_key', 'notification_key', 'notification_from', 'auction_id', 'auction_slug',
        'auction_product_name', 'auction_product_thumbnail_full_url', 'excluded_user_id', 'recipient_user_id', 'recipient_type',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('cm_firebase_token')->nullable();
            $table->string('app_language')->nullable();
        });
        Schema::table('sellers', static function (Blueprint $table): void {
            $table->string('cm_firebase_token')->nullable();
            $table->string('app_language')->nullable();
        });
        Schema::create('delivery_men', static function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('fcm_token')->nullable();
            $table->string('app_language')->nullable();
            $table->timestamps();
        });
        Schema::create('deliveryman_notifications', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
        Schema::table('referral_customers', static function (Blueprint $table): void {
            $table->unsignedBigInteger('refer_by')->nullable();
        });
        // The one field only the delivery man's payload carries that the shared order-pipeline helper does not build -- which is itself
        // part of why nothing had ever read that payload. `expected_delivery_date` the helper does build.
        if (!Schema::hasColumn('orders', 'deliveryman_charge')) {
            Schema::table('orders', static function (Blueprint $table): void {
                $table->decimal('deliveryman_charge', 16, 2)->default(0);
            });
        }
        Schema::create('notification_messages', static function (Blueprint $table): void {
            $table->id();
            $table->string('user_type');
            $table->string('key');
            $table->text('message')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        $this->configureThePushService();
        $this->oneLanguage();
    }

    private function oneLanguage(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'English', 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true],
        ])]);
        Cache::flush();
    }

    private function messageFor(string $userType, string $notificationKey, string $text, int $status = 1): void
    {
        NotificationMessage::create(['user_type' => $userType, 'key' => $notificationKey, 'message' => $text, 'status' => $status]);
    }

    /** The trait's own resolver, reached as its callers reach it. */
    private function resolver(): object
    {
        return new class {
            use PushNotificationTrait;

            public function read(string $key, string $userType): mixed
            {
                return $this->pushNotificationMessage($key, $userType, 'en');
            }
        };
    }

    // ---------------------------------------------------------------- 1. the map

    /** @return array<string, array{string, string}> */
    public static function everyKeyOfTheMap(): array
    {
        $cases = [];
        foreach (self::MAP as $key => $notificationKey) {
            $cases[$key] = [$key, $notificationKey];
        }

        return $cases;
    }

    #[DataProvider('everyKeyOfTheMap')]
    public function test_every_key_of_the_map_reads_its_own_notification_message(string $key, string $notificationKey): void
    {
        // Every entry gets a row, each naming the key it belongs to, so a mis-pointed entry returns the WRONG text rather than nothing.
        foreach (array_unique(array_values(self::MAP)) as $each) {
            $this->messageFor(userType: 'customer', notificationKey: $each, text: 'the message stored under ' . $each);
        }

        $this->assertSame('the message stored under ' . $notificationKey, $this->resolver()->read($key, 'customer'));
    }

    public function test_the_map_in_this_test_is_the_map_in_the_code(): void
    {
        $source = (string) file_get_contents(base_path('app/Traits/PushNotificationTrait.php'));
        $this->assertSame(1, preg_match('/\$notificationKey = \[(.*?)\n            \];/s', $source, $block), 'the map could not be read: its shape in the trait has changed and this test is no longer checking it');
        preg_match_all("/'([a-z_]+)'\s*=>\s*'([a-z_]+)'/", $block[1], $pairs, PREG_SET_ORDER);

        $inTheCode = [];
        foreach ($pairs as $pair) {
            $inTheCode[$pair[1]] = $pair[2];
        }

        $this->assertSame(self::MAP, $inTheCode, 'the map moved. Every entry above is a message a real recipient reads, so the change belongs in this list too.');
    }

    public function test_a_message_a_recipient_has_switched_off_sends_nothing(): void
    {
        $this->messageFor(userType: 'customer', notificationKey: 'order_pending_message', text: 'Order {orderId} is pending', status: 0);

        $this->assertFalse($this->resolver()->read('pending', 'customer'));
    }

    public function test_a_message_stored_for_another_user_type_is_not_read(): void
    {
        $this->messageFor(userType: 'seller', notificationKey: 'order_pending_message', text: "The seller's text");

        $this->assertFalse((bool) $this->resolver()->read('pending', 'customer'), "a customer was sent the seller's message");
    }

    /** @return array<string, array{string, string}> the two keys owner-decisions item 18 is about, and what passes each one */
    public static function theTwoKeysBehindTheSwitch(): array
    {
        return [
            'a new refund request' => ['refund_request_message', 'RefundListener, when a refund is requested'],
            'the due payment of an edited order' => ['order_edit_due_payment_message', 'OrderManager::sendPushNotificationAfterDuePayment'],
        ];
    }

    /**
     * The finding, still pinned as TODAY'S BEHAVIOUR: with the switch off -- which is how this platform ships -- neither key is in the map,
     * so the lookup finds no row and nothing is sent, however the operator has filled the screen in. The two entries are written and
     * dormant rather than absent, because sending them starts two messages arriving on a real vendor's device: owner-decisions item 18.
     */
    #[DataProvider('theTwoKeysBehindTheSwitch')]
    public function test_with_the_switch_off_the_two_keys_production_code_passes_resolve_to_nothing(string $key, string $caller): void
    {
        $this->messageFor(userType: 'seller', notificationKey: $key, text: 'A message the installer seeds for ' . $key);

        $this->assertNotSame(
            'A message the installer seeds for ' . $key,
            $this->resolver()->read($key, 'seller'),
            "{$key} resolves while the switch is OFF. It is passed by {$caller} and a seller would start receiving it -- which is owner-decisions item 18, so move that item rather than this assertion.",
        );
        $this->assertArrayNotHasKey($key, self::MAP, 'the map this class pins is the one the platform answers with the switch off');
    }

    /** And what the switch buys, so that the dormant half is read and not merely written: each key then reads the operator's own row. */
    #[DataProvider('theTwoKeysBehindTheSwitch')]
    public function test_with_the_switch_on_each_of_the_two_reads_the_operators_own_row(string $key): void
    {
        config(['gcc.notifications.vendor_due_payment_and_refund_request' => true]);
        $this->messageFor(userType: 'seller', notificationKey: $key, text: 'A message the installer seeds for ' . $key);

        $this->assertSame('A message the installer seeds for ' . $key, $this->resolver()->read($key, 'seller'));
        $this->assertFalse($this->resolver()->read($key, 'customer'), 'and only for the user type it was written for');
    }

    // ---------------------------------------------------------------- 2. the payload per user type

    private function placeOrderOf(User $customer, ?int $sellerId = null, ?int $deliveryManId = null, float $charge = 0.0, ?string $expected = null): Order
    {
        DB::table('orders')->insert([
            'id' => self::ORDER_ID, 'customer_id' => $customer->id, 'seller_id' => $sellerId, 'seller_is' => $sellerId === null ? 'admin' : 'seller',
            'delivery_man_id' => $deliveryManId, 'deliveryman_charge' => $charge, 'expected_delivery_date' => $expected,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Order::findOrFail(self::ORDER_ID);
    }

    /** @return array<string, string> the data map of the one push that left the server */
    private function theOnePayload(): array
    {
        $pushes = $this->pushesSent();
        $this->assertCount(1, $pushes, 'exactly one push left the server');

        return $pushes[0]['message']['data'];
    }

    public function test_the_payload_a_customer_receives(): void
    {
        $this->messageFor(userType: 'customer', notificationKey: 'order_pending_message', text: 'Order {orderId} is pending');
        $customer = $this->makeCustomer(['cm_firebase_token' => 'customer-device']);

        event(new OrderStatusEvent(key: 'pending', type: 'customer', order: $this->placeOrderOf($customer)));

        $payload = $this->theOnePayload();
        $this->assertSame('order', $payload['type']);
        $this->assertSame('pending', $payload['message_key'], 'the key the app switches on is the key the sender passed, not the message key it was mapped to');
        $this->assertSame((string) self::ORDER_ID, $payload['order_id']);
        $this->assertSame('', $payload['order_details_id'], 'an order-status push names no line');
        $this->assertSame('', $payload['refund_id']);
        $this->assertSame('0', $payload['is_read']);
        $this->assertSame('Order 100001 is pending', $payload['body']);
        $this->assertSame('orders', $this->pushesSent()[0]['message']['android']['notification']['channel_id'], 'the phone of the customer is told what kind of notice it is');
        $this->assertArrayNotHasKey('android_channel', $payload);
    }

    public function test_the_payload_a_seller_receives(): void
    {
        $this->messageFor(userType: 'seller', notificationKey: 'new_order_message', text: 'A new order {orderId} is waiting');
        $customer = $this->makeCustomer();
        DB::table('sellers')->insert(['id' => 7, 'f_name' => 'Hana', 'status' => 'approved', 'cm_firebase_token' => 'seller-device']);

        event(new OrderStatusEvent(key: 'new_order_message', type: 'seller', order: $this->placeOrderOf($customer, sellerId: 7)));

        $payload = $this->theOnePayload();
        $this->assertSame('order', $payload['type']);
        $this->assertSame('new_order_message', $payload['message_key']);
        $this->assertSame((string) self::ORDER_ID, $payload['order_id']);
        $this->assertSame('', $payload['refund_id'], 'an order push is not a refund push');
        $this->assertSame('A new order 100001 is waiting', $payload['body']);
    }

    /** The branch nothing had pinned: the data naming a refund turns a seller's ORDER push into a REFUND push that carries the refund id. */
    public function test_a_seller_push_about_a_refund_changes_its_type_and_carries_the_refund_id(): void
    {
        $this->messageFor(userType: 'seller', notificationKey: 'refund_request_status_changed_by_admin', text: 'The refund of order {orderId} moved');
        $customer = $this->makeCustomer();
        DB::table('sellers')->insert(['id' => 7, 'f_name' => 'Hana', 'status' => 'approved', 'cm_firebase_token' => 'seller-device']);
        $order = $this->placeOrderOf($customer, sellerId: 7);

        // The refund stands in for the `RefundRequest` the listener is really handed: the trait reads it as `$data['refund']['id']`, which
        // a model and an array both answer, and the refund table is not part of this suite's world.
        event(new RefundEvent(status: 'approved', order: $order, refund: ['id' => 55], orderDetails: (object) ['id' => 9]));

        $payload = $this->theOnePayload();
        $this->assertSame('refund', $payload['type'], 'a refund push must not look like an order push');
        $this->assertSame('55', $payload['refund_id']);
        $this->assertSame('9', $payload['order_details_id'], 'a refund is of a LINE, so the line is named');
        $this->assertSame('refund_request_status_changed_by_admin', $payload['message_key']);
    }

    /** The delivery man's payload is a different set of fields, which is the whole reason this criterion says "per user type". */
    public function test_the_payload_a_delivery_man_receives_carries_the_charge_and_the_date_and_no_message_key(): void
    {
        $this->messageFor(userType: 'delivery_man', notificationKey: 'new_order_assigned_message', text: 'Order {orderId} is assigned to you');
        $customer = $this->makeCustomer();
        DB::table('delivery_men')->insert(['id' => 4, 'f_name' => 'Omar', 'l_name' => 'Rider', 'fcm_token' => 'rider-device', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('currencies')->insertOrIgnore(['id' => 1, 'name' => 'Saudi Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->insert([
            ['type' => 'currency_model', 'value' => json_encode('single_currency')],
            ['type' => 'system_default_currency', 'value' => json_encode(1)],
        ]);
        Cache::flush();
        $order = $this->placeOrderOf($customer, deliveryManId: 4, charge: 12.0, expected: '2026-12-25');

        event(new OrderStatusEvent(key: 'new_order_assigned_message', type: 'delivery_man', order: $order));

        $payload = $this->theOnePayload();
        $this->assertSame('order', $payload['type']);
        $this->assertSame('', $payload['message_key'], 'the rider branch sends no message key, and an app that switched on it would read nothing');
        $this->assertSame('2026-12-25', $payload['expected_delivery_date']);
        $this->assertNotSame('', $payload['deliveryman_charge'], 'the rider is told what the delivery pays');
        $this->assertSame('12', rtrim(rtrim($payload['deliveryman_charge'], '0'), '.'), 'the charge is the order\'s, converted to the store currency');
    }

    /**
     * The date above is read straight off the order -- `PushNotificationTrait` sends `$order['expected_delivery_date']` with no cast on
     * the model and no format -- so the string a rider's phone receives is whatever the column hands back, and the column's TYPE decides
     * it. Production declares `date` (`2022_10_18_084245_add_deliveryman_charge_and_expected_delivery_date`), which answers `2026-12-25`.
     *
     * The harness declared `dateTime`, and that is invisible on SQLite, which keeps the string it was given whatever the column says. On
     * MySQL 8 a DATETIME answers `2026-12-25 00:00:00`, so the assertion above went red on the real engine and nowhere else -- the test
     * was right about production and the fixture was wrong about the column. This is the guard that would have said so first, on either
     * engine, and it is here rather than in a static scan because only a built table can be asked what it actually is.
     */
    public function test_the_order_date_column_this_suite_builds_is_the_type_the_migrations_give_production(): void
    {
        $migration = (string) file_get_contents(database_path('migrations/2022_10_18_084245_add_deliveryman_charge_and_expected_delivery_date.php'));
        $this->assertSame(1, preg_match('/->(\w+)\(\x27expected_delivery_date\x27\)/', $migration, $declared), 'the migration no longer declares the column this way, so this guard is reading nothing');
        $this->assertSame('date', $declared[1], 'production stopped declaring the column a date, and the string a rider receives changes with it');

        $this->assertSame(
            'date',
            Schema::getColumnType('orders', 'expected_delivery_date'),
            'the harness builds the column as something production does not, so what a rider is told here is not what a rider is told in production',
        );
    }

    // ---------------------------------------------------------------- 3. deviceData's fixed key list

    public function test_a_device_is_sent_exactly_the_keys_the_payload_names(): void
    {
        $this->messageFor(userType: 'customer', notificationKey: 'order_pending_message', text: 'Order {orderId} is pending');
        $customer = $this->makeCustomer(['cm_firebase_token' => 'customer-device']);

        event(new OrderStatusEvent(key: 'pending', type: 'customer', order: $this->placeOrderOf($customer)));

        $keys = array_keys($this->theOnePayload());
        sort($keys);
        $expected = self::PAYLOAD_KEYS;
        sort($expected);

        $this->assertSame($expected, $keys, 'the set of keys a device receives changed. Every one is a field an app reads, so a change belongs in this list and in the apps.');
    }

    /**
     * Why the list above is pinned here and not at each sender: a push is FILTERED through it, so a key a sender adds and the list does
     * not name never leaves the server. It is a silent drop, which is the kind that is found in an app store review.
     */
    public function test_a_key_a_sender_adds_that_the_payload_does_not_name_never_leaves_the_server(): void
    {
        $sender = new class {
            use PushNotificationTrait;

            /** @param array<string, mixed> $data */
            public function send(string $token, array $data): void
            {
                $this->sendPushNotificationToDevice($token, $data);
            }
        };

        $sender->send('customer-device', [
            'title' => 'Order', 'description' => 'Something happened', 'image' => '', 'type' => 'order',
            'a_field_no_app_was_told_about' => 'this is dropped',
        ]);

        $payload = $this->theOnePayload();
        $this->assertArrayNotHasKey('a_field_no_app_was_told_about', $payload);
        $this->assertSame('Order', $payload['title'], 'and the named fields still arrive');
    }
}
