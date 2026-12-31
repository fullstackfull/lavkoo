<?php

namespace App\Services\Notification;

/**
 * What only an Android phone reads of a push: the kind of notice it is, which its owner may silence one by one. Named for the app of the
 * customers alone, which makes these channels (`lib/push_notification/push_channels.dart`); a version without them shows the push all the
 * same, in the channel of its manifest.
 */
final class PartForAndroid
{
    /** The key of a payload by which a sender names the channel. It never leaves the server as data. */
    public const NAMED_BY = 'android_channel';

    public const ORDERS = 'orders';
    public const CHAT = 'chat';
    public const OFFERS = 'offers';

    /** @return array{android?: array{notification: array{channel_id: string}}} */
    public static function inTheChannel(?string $channel): array
    {
        return $channel === null ? [] : ['android' => ['notification' => ['channel_id' => $channel]]];
    }
}
