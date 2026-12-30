<?php

namespace App\Services\Notification;

use App\Traits\PushNotificationTrait;

/** One push to one device, for a sender that has to know whether it left. */
final class PushToOneDevice
{
    use PushNotificationTrait;

    /** @param array<string, mixed> $data the title, description, image and type of the message, and what else the app is told */
    public function send(string $fcmToken, array $data): bool
    {
        return $this->leavesForTheDevice($fcmToken, $data);
    }
}
