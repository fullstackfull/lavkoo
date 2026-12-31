<?php

namespace App\Listeners;

use App\Events\CashCollectEvent;
use App\Listeners\Concerns\QueuedPushDelivery;
use App\Listeners\Concerns\RunsInTheDispatchingStorefront;
use App\Services\Notification\MessageLanguage;
use App\Traits\PushNotificationTrait;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/** Queued: a phone that cannot be reached holds nobody who pressed the button. */
class CashCollectListener implements ShouldQueueAfterCommit
{
    use PushNotificationTrait, QueuedPushDelivery, RunsInTheDispatchingStorefront;

    /**
     * Handle the event.
     */
    public function handle(CashCollectEvent $event): void
    {
        app(MessageLanguage::class)->write(language: $event->lang, callback: fn () => $this->sendNotification($event));
    }

    public function sendNotification($event): void
    {
        $key = $event->key;
        $type = $event->type;
        $lang = $event->lang;
        $amount = $event->amount;
        $fcmToken = $event->fcmToken;
        $this->cashCollectNotification(
            key: $key,
            type: $type,
            lang: $lang,
            amount: $amount,
            fcmToken: $fcmToken,
            currencyCode: $event->currencyCode,
        );
    }
}
