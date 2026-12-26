<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NotificationSeen extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    /** The first reading writes the line and a later one moves its hour; a number no broadcast of this audience has writes nothing. */
    public static function record(string $audience, string $column, int $readerId, mixed $notificationId): void
    {
        $broadcast = Notification::where('sent_to', $audience)->find((int) $notificationId);
        if ($broadcast === null) {
            return;
        }

        self::updateOrInsert([$column => $readerId, 'notification_id' => $broadcast->id], ['created_at' => now()]);
    }
}
