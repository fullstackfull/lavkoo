<?php

namespace Tests\Feature\Notifications;

use App\Events\CashCollectEvent;
use App\Events\ChattingEvent;
use App\Events\ProductRequestStatusUpdateEvent;
use App\Events\WithdrawStatusUpdateEvent;
use App\Jobs\SendPushToDevices;
use App\Listeners\CashCollectListener;
use App\Listeners\ChattingListener;
use App\Listeners\ProductRequestStatusUpdateListener;
use App\Listeners\WithdrawStatusUpdateListener;
use App\Models\NotificationMessage;
use App\Models\User;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Storefront\OrderNotificationTestCase;

/** A message, a cash hand-over, a payout and an answer about a product are told to a phone from the queue, after what they are about is saved. */
class WhatIsSaidToAPhoneNeverHoldsARequestTest extends OrderNotificationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        NotificationMessage::create(['user_type' => 'customer', 'key' => 'message_from_admin', 'message' => 'You have a message', 'status' => 1]);
        NotificationMessage::create(['user_type' => 'seller', 'key' => 'withdraw_request_status_message', 'message' => 'Your payout was looked at', 'status' => 1]);
    }

    private function theFourEvents(User $customer): array
    {
        return [
            ChattingListener::class => new ChattingEvent(key: 'message_from_admin', type: 'customer', userData: $customer, messageForm: (object) ['f_name' => 'admin', 'shop' => null]),
            CashCollectListener::class => new CashCollectEvent(key: 'cash_collect_by_admin_message', type: 'delivery_man', lang: 'en', amount: 5.0, fcmToken: 'rider-device'),
            WithdrawStatusUpdateListener::class => new WithdrawStatusUpdateEvent(key: 'withdraw_request_status_message', type: 'seller', lang: 'sa', status: 1, fcmToken: 'seller-device'),
            ProductRequestStatusUpdateListener::class => new ProductRequestStatusUpdateEvent(key: 'product_request_approved_message', type: 'seller', lang: 'en', fcmToken: 'seller-device'),
        ];
    }

    /** @return list<string> the phones the push service was asked for, in order */
    private function phonesAsked(): array
    {
        return array_map(static fn (Request $push): string => $push['message']['token'], $this->pushesSent());
    }

    public function test_each_of_the_four_waits_on_the_queue_and_leaves_after_the_save(): void
    {
        Queue::fake();
        foreach ($this->theFourEvents($this->customerWhoReadsArabic()) as $event) {
            event($event);
        }

        $this->assertSame([], $this->pushesSent());
        foreach (array_keys($this->theFourEvents($this->customerWhoReadsArabic())) as $listener) {
            Queue::assertPushed(CallQueuedListener::class, static fn (CallQueuedListener $job): bool => $job->class === $listener && $job->afterCommit && $job->tries === 1);
        }
    }

    public function test_the_worker_says_a_message_in_the_words_of_the_one_who_reads_it(): void
    {
        event($this->theFourEvents($this->customerWhoReadsArabic())[ChattingListener::class]);

        $push = $this->theOnePushSent();
        $this->assertSame(['customer-device', 'You have a message', 'chatting'], [$push['message']['token'], $push['message']['notification']['body'], $push['message']['data']['type']]);
        $this->assertSame((include resource_path('lang/sa/messages.php'))['message'] ?? (include resource_path('lang/sa/new-messages.php'))['message'], $push['message']['notification']['title']);
    }

    public function test_what_was_rolled_back_is_told_to_nobody(): void
    {
        $event = $this->theFourEvents($this->customerWhoReadsArabic())[ChattingListener::class];
        DB::beginTransaction();
        event($event);
        DB::rollBack();

        $this->assertSame([], $this->pushesSent());
    }

    public function test_a_notice_to_many_phones_leaves_in_parts_and_each_phone_is_told_once(): void
    {
        $phones = array_map(static fn (int $number): string => 'phone-' . $number, range(1, 45));
        SendPushToDevices::tell(tokens: [...$phones, null, 'phone-1'], data: ['title' => 'Sale', 'description' => 'Today', 'image' => '', 'type' => 'notification']);

        $this->assertSame($phones, $this->phonesAsked());

        Queue::fake();
        SendPushToDevices::tell(tokens: $phones, data: ['title' => 'Sale', 'description' => 'Today', 'image' => '', 'type' => 'notification']);
        Queue::assertPushed(SendPushToDevices::class, 2);
    }

    public function test_a_phone_that_cannot_be_reached_does_not_keep_the_next_from_being_told(): void
    {
        Http::fake(static fn (Request $request) => ($request['message']['token'] ?? '') === 'phone-2' ? throw new ConnectionException('timed out') : Http::response(['name' => 'x', 'access_token' => 'token']));
        SendPushToDevices::tell(tokens: ['phone-1', 'phone-2', 'phone-3'], data: ['title' => 'Sale', 'description' => 'Today', 'image' => '', 'type' => 'notification']);

        $this->assertContains('phone-3', $this->phonesAsked());
    }
}
