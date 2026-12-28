<?php

namespace App\Services\Notification;

use App\Models\NotificationSeen;

/** How many customers opened a message of the shop in the app. How many phones rang is known to nobody: the push service answers for a topic and not for its phones. */
final class ReadersOfABroadcast
{
    /**
     * @param list<int> $notificationIds
     * @return array<int, int> the number of the message => how many customers opened it; one nobody opened is left out
     */
    public function countsOf(array $notificationIds): array
    {
        return NotificationSeen::query()
            ->whereIn('notification_id', $notificationIds)
            ->whereNotNull('user_id')
            ->groupBy('notification_id')
            ->selectRaw('notification_id, COUNT(DISTINCT user_id) AS readers')
            ->pluck('readers', 'notification_id')
            ->map(static fn (mixed $readers): int => (int) $readers)
            ->all();
    }
}
