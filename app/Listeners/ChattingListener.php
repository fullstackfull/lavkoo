<?php

namespace App\Listeners;

use App\Events\ChattingEvent;
use App\Listeners\Concerns\QueuedPushDelivery;
use App\Listeners\Concerns\RunsInTheDispatchingStorefront;
use App\Traits\PushNotificationTrait;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/** Queued: a phone that cannot be reached holds nobody who pressed the button. */
class ChattingListener implements ShouldQueueAfterCommit
{
    use PushNotificationTrait, QueuedPushDelivery, RunsInTheDispatchingStorefront;

    /**
     * Handle the event.
     */
    public function handle(ChattingEvent $event): void
    {
        $this->sendNotification($event);
    }

    private function sendNotification(ChattingEvent $event): void
    {
        $key = $event->key;
        $type = $event->type;
        $userData = $event->userData;
        $messageForm = $event->messageForm;
        $this->chattingNotification(key: $key, type: $type, userData: $userData, messageForm: $messageForm);
    }
}
