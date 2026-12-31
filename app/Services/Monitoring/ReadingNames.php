<?php

namespace App\Services\Monitoring;

/** What a reading is called. The names come from the collectors and panels of the monitoring, a closed list; `disk@vda` is a reading of one part. */
final class ReadingNames
{
    public static function of(string $name): string
    {
        [$reading, $part] = explode('@', $name . '@');

        return trim(translate('reading_' . $reading) . ' ' . $part);
    }

    /** An address of the shop as it was asked for; one that no page answers is written without the mark it is counted under. */
    public static function address(string $route): string
    {
        return str_starts_with($route, '__unmatched__') ? (substr($route, strlen('__unmatched__')) ?: '/') : ($route === '__other__' ? translate('all_other_addresses') : $route);
    }

    /** Who or what sent a request: the client, the device, the person or the audience of an address. A word nobody here knows is shown as it was written down. */
    public static function sender(?string $name): string
    {
        return match ($name) {
            'android' => translate('sent_by_android'),
            'ios' => translate('sent_by_iphone'),
            'web' => translate('sent_by_a_browser'),
            'desktop' => translate('sent_by_a_computer'),
            'mobile' => translate('sent_by_a_phone'),
            'tablet' => translate('sent_by_a_tablet'),
            'bot' => translate('sent_by_a_robot'),
            'guest' => translate('sent_by_a_guest'),
            'customer' => translate('sent_by_a_customer'),
            'seller', 'vendor' => translate('sent_by_a_shop'),
            'admin' => translate('sent_by_the_team'),
            'customer_app' => translate('customer_app'),
            'vendor_app' => translate('vendor_app'),
            'delivery_app' => translate('sent_by_the_app_of_the_riders'),
            'partner' => translate('partner'),
            'public' => translate('sent_by_anybody'),
            null, '', 'unknown' => translate('sent_by_nobody_known'),
            default => $name,
        };
    }

    /** The part of the shop an address belongs to. */
    public static function channel(?string $channel): string
    {
        return match ($channel) {
            'web' => translate('channel_web'),
            'admin' => translate('channel_admin'),
            'vendor' => translate('channel_vendor'),
            'api' => translate('channel_api'),
            'customer_app' => translate('customer_app'),
            null, '' => translate('sent_by_nobody_known'),
            default => $channel,
        };
    }
}
