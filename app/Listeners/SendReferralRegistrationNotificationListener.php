<?php

namespace App\Listeners;

use App\Events\CustomerRegisteredViaReferralEvent;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingMarket;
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

    public function __construct(
        private readonly StorefrontMarketingStop $marketingStop,
        private readonly MarketingConsentGate $consentGate,
    ) {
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
     *
     * AND THE REFERRER'S OWN CONSENT, which is a different question from the stop above and is asked second (i:181). The stop asks whether
     * that STOREFRONT may market at all; this asks whether this PERSON agreed to be marketed to. This is the only per-customer marketing push
     * there is -- the registry's other marketing push is the admin's topic broadcast, which has no recipient to ask about -- so until now the
     * push channel asked nobody, while the e-mail and WhatsApp senders both asked.
     *
     * THE MARKET ASKED ABOUT HERE IS THE REFERRER'S OWN, not the registration's. A consent decision is filed under the market of the subject's
     * own address ({@see MarketingMarket::forCustomer}), which is what the two gated senders ask under and what an unsubscribe link records
     * against; asking under the registration's market instead would look a referrer up under a market they may hold no row in, so a recorded
     * withdrawal would not be found. Asked about BY BOTH NAMES for the reason AbandonedCartService gives: one person may be a customer subject
     * and an address subject, and a recorded no under either is a no.
     *
     * WHILE THE CONSENT FEATURE IS OFF -- which is as shipped -- `allowsPerson` returns true without reading anything, so this push is byte for
     * byte the push it was before this paragraph existed.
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

        if (!$this->consentGate->allowsPerson(
            customerId: (int) $referrer->id,
            email: $referrer->email,
            market: MarketingMarket::forCustomer(customerId: (int) $referrer->id),
            channel: MarketingConsent::CHANNEL_PUSH,
            purpose: MarketingConsent::PURPOSE_REFERRAL,
        )) {
            return;
        }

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
