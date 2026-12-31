<?php

namespace App\Listeners;

use App\Events\ProductRequestStatusUpdateEvent;
use App\Listeners\Concerns\QueuedPushDelivery;
use App\Listeners\Concerns\RunsInTheDispatchingStorefront;
use App\Services\Notification\MessageLanguage;
use App\Traits\PushNotificationTrait;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/** Queued: a phone that cannot be reached holds nobody who pressed the button. */
class ProductRequestStatusUpdateListener implements ShouldQueueAfterCommit
{
    use PushNotificationTrait, QueuedPushDelivery, RunsInTheDispatchingStorefront;

    /**
     * Handle the event.
     */
    public function handle(ProductRequestStatusUpdateEvent $event): void
    {
        app(MessageLanguage::class)->write(language: $event->lang, callback: fn () => $this->sendNotification($event));
    }

    private function sendNotification(ProductRequestStatusUpdateEvent $event):void{
        $key = $event->key;
        $type = $event->type;
        $lang = $event->lang;
        $fcmToken = $event->fcmToken;
        $this->productRequestStatusUpdateNotification(key: $key, type: $type, lang: $lang,fcmToken: $fcmToken);
    }
}
