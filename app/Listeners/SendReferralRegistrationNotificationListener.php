<?php

namespace App\Listeners;

use App\Events\CustomerRegisteredViaReferralEvent;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontMarketingStop;
use App\Traits\PushNotificationTrait;

class SendReferralRegistrationNotificationListener
{
    use PushNotificationTrait;

    /**
     * The type this push is, in the one place both the registry and the payload read it from: `NotificationTypeRegistry` classifies
     * `referral_code_used` as marketing, and the message below carries the same word to the device. They were two literals.
     */
    private const TYPE = 'referral_code_used';

    public function __construct(private readonly StorefrontMarketingStop $marketingStop)
    {
    }

    /**
     * Tells the referrer that their code was used -- unless the storefront the registration happened in may not sell (I1-07).
     *
     * This push is one of the two marketing sends that the registry already classified and nothing asked: its own docblock named this
     * listener as a type that was listed and not stopped. The message invites a purchase ("once an order is placed you will get your
     * rewards"), so in a market that may not sell it invites one nobody can make, which is the whole reason the stop exists.
     *
     * The market asked for is the one the REGISTRATION happened in, read from the request's own context. A customer has no market of their
     * own to read -- `users` carries no `storefront_country`, and a person may hold a balance in several markets -- while the referral, the
     * reward and the order it is waiting on all belong to the storefront where the code was used. Both callers are controllers and this
     * listener is not queued, so that context is the request's.
     *
     * The skip happens BEFORE `registered_notify` is written, which is what `StorefrontMarketingStop` prescribes: the flag records that the
     * referrer WAS told, so setting it after a skip would record a message nobody received. No job re-sends it today; leaving the flag at 0
     * is the honest state and is what a re-send would have to read.
     */
    public function handle(CustomerRegisteredViaReferralEvent $event): void
    {
        if ($this->marketingStop->skips(
            channel: NotificationTypeRegistry::PUSH,
            type: self::TYPE,
            country: StorefrontContext::current()->country,
        )) {
            return;
        }

        $referralCustomer = $event->referralCustomer;
        $referrer = $event->referredBy;
        $fcmToken = $referrer?->cm_firebase_token ?? '';

        $postData = [
            'title' => translate('Someone_registered_using_your_referral_code!'),
            'description' => translate('Someone_used_your_referral_code_once_order_is_placed_you_will_get_your_rewards'),
            'order_id' => '',
            'deliveryman_charge' => '',
            'expected_delivery_date' => '',
            'image' => '',
            'type' => self::TYPE,
        ];

        $this->sendPushNotificationToDevice(fcmToken: $fcmToken, data: $postData);
        $referralCustomer->registered_notify = 1;
        $referralCustomer->save();
    }
}
