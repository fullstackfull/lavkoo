<?php

namespace App\Listeners;

use App\Events\WithdrawStatusUpdateEvent;
use App\Listeners\Concerns\QueuedPushDelivery;
use App\Listeners\Concerns\RunsInTheDispatchingStorefront;
use App\Services\Notification\MessageLanguage;
use App\Traits\PushNotificationTrait;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/** Queued: a phone that cannot be reached holds nobody who pressed the button. */
class WithdrawStatusUpdateListener implements ShouldQueueAfterCommit
{
    use PushNotificationTrait, QueuedPushDelivery, RunsInTheDispatchingStorefront;

    /**
     * Handle the event.
     */
    public function handle(WithdrawStatusUpdateEvent $event): void
    {
        app(MessageLanguage::class)->write(language: $event->lang, callback: fn () => $this->sendNotification($event));
    }

    public function sendNotification($event): void
    {
        $key = $event->key;
        $type = $event->type;
        $lang = $event->lang;
        $status = $event->status;
        $fcmToken = $event->fcmToken;
        $this->withdrawStatusUpdateNotification(key: $key, type: $type, lang: $lang, status: $status, fcmToken: $fcmToken);
    }
}
