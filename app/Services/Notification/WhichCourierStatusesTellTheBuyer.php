<?php

namespace App\Services\Notification;

/**
 * Which of the four statuses a courier's own app may set are told to the BUYER.
 *
 * Every other writer of an order's status tells the buyer whatever the status became: `Admin\Order\OrderController::updateStatus`,
 * `Vendor\Order\OrderController::updateStatus` and both seller APIs raise a `customer` event keyed on the status itself, so a buyer whose
 * order is cancelled or returned from a panel hears about it. The courier's own endpoint
 * (`RestAPI\v2\delivery_man\DeliveryManController::update_order_status`) does not: it tells the buyer about `out_for_delivery` and
 * `delivered`, tells the COURIER about `canceled` -- the person who just pressed the button -- and tells nobody at all about `returned`.
 * So the one surface where the parcel is in somebody's hand is the one where the buyer is not told that it is not coming.
 *
 * Both missing messages already exist and are already sent to buyers by the panels: `canceled` is `order_canceled` and `returned` is
 * `order_returned_message` in `PushNotificationTrait::pushNotificationMessage()`, each with its own `notification_messages` row per user
 * type. Nothing here writes a new message or a new wording; it sends the buyer the message the panels send them.
 *
 * It ships OFF, because turning it on starts sending a real customer a notification they do not receive today, and who is told what is the
 * owner's (D18, owner-decisions item 18 is the same shape for the vendor's two messages). With the switch off this class answers exactly
 * what the controller's old `if`/`elseif` chain answered, status for status.
 */
class WhichCourierStatusesTellTheBuyer
{
    public const SWITCH = 'gcc.notifications.courier_status_tells_the_buyer';

    /** Told to the buyer on every installation, as they have been since before this class. */
    private const ALWAYS = ['out_for_delivery', 'delivered'];

    /** Told to the buyer only where the operator has switched it on. */
    private const ONLY_ONCE_THE_OPERATOR_SWITCHES_IT_ON = ['canceled', 'returned'];

    public function tellsTheBuyer(string $status): bool
    {
        if (in_array($status, self::ALWAYS, true)) {
            return true;
        }

        return in_array($status, self::ONLY_ONCE_THE_OPERATOR_SWITCHES_IT_ON, true) && (bool) config(self::SWITCH);
    }
}
