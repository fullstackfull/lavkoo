<?php

namespace App\Listeners;

use App\Events\CustomerRegisteredViaReferralEvent;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingMarket;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Notification\PartForAndroid;
use App\Services\Storefront\StorefrontCatalog;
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
        private readonly MarketingConsentChoice $consentChoice,
    ) {
    }

    /**
     * Tells the referrer that their code was used -- unless the storefront the registration happened in may not sell (I1-07).
     *
     * This push is one of the two marketing sends that the registry already classified and nothing asked: its own docblock named this
     * listener as a type that was listed and not stopped. The message invites a purchase ("once an order is placed you will get your
     * rewards"), so in a market that may not sell it invites one nobody can make, which is the whole reason the stop exists.
     *
     * The market asked for is the one the REGISTRATION happened in, read from the request: the shop the website bound, or, for the app, whose
     * registration route binds none, the shop its header names. A customer has no market of their own to read -- `users` carries no
     * `storefront_country`, and a person may hold a balance in several markets -- while the referral, the reward and the order it is waiting on
     * all belong to the storefront where the code was used. Both callers are controllers and this listener is not queued, so that request is
     * the registration's own.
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
     * THE MARKET ASKED ABOUT IS THE ONE THE REGISTRATION CAME THROUGH, the same one the stop asks about: the message speaks for the shop where the
     * code was used, so it needs the consent given to that shop ({@see MarketingMarket}), whatever country the referrer last had something
     * delivered to. Asked about BY BOTH NAMES for the reason AbandonedCartService gives: one person may be a customer subject and an address
     * subject, and a recorded no under either is a no.
     *
     * A PUSH CARRIES NO LINK, SO ITS WAY OUT IS THE BOX. An e-mail and a WhatsApp message carry an unsubscribe link and are not sent without one;
     * what stops this message is the push box of the account page, on the website and in the app. While that box is not shown nobody could refuse
     * the next one, so nobody is sent this one.
     *
     * WHILE THE CONSENT FEATURE IS OFF -- which is as shipped -- neither question reads anything, so this push is byte for byte the push it was
     * before these paragraphs existed.
     */
    public function handle(CustomerRegisteredViaReferralEvent $event): void
    {
        if ($this->marketingStop->skips(
            channel: NotificationTypeRegistry::PUSH,
            type: self::TYPE,
            country: StorefrontCatalog::storefront() ?? StorefrontContext::current()->storefront,
        )) {
            return;
        }

        $referralCustomer = $event->referralCustomer;
        $referrer = $event->referredBy;

        if ($this->consentGate->enabled() && !$this->mayBeSentTo(referrer: $referrer)) {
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
            PartForAndroid::NAMED_BY => PartForAndroid::OFFERS,
        ];

        $this->sendPushNotificationToDevice(fcmToken: $fcmToken, data: $postData);
        $referralCustomer->registered_notify = 1;
        $referralCustomer->save();
    }

    private function mayBeSentTo(User $referrer): bool
    {
        return $this->consentChoice->asksAbout(channel: MarketingConsent::CHANNEL_PUSH) && $this->consentGate->allowsPerson(
            customerId: (int) $referrer->id,
            email: $referrer->email,
            market: MarketingMarket::ofTheShopBeingServed(customerId: (int) $referrer->id),
            channel: MarketingConsent::CHANNEL_PUSH,
            purpose: MarketingConsent::PURPOSE_REFERRAL,
        );
    }
}
