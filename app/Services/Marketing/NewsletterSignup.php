<?php

namespace App\Services\Marketing;

use App\Models\Subscription;
use App\Services\Notification\NewsletterMarkets;

/** Somebody asks for the newsletter, on the website or in the app: one list, one rule for who is already on it, and one record of what they agreed to. */
final class NewsletterSignup
{
    public function __construct(
        private readonly NewsletterMarkets $markets,
        private readonly MarketingConsentGate $gate,
        private readonly MarketingConsentRecorder $recorder,
    ) {
    }

    /**
     * The list belongs to the market the visitor is on (I1-04), and so does the check for an address that is already there: a global check told a
     * Kuwaiti visitor whose address was on the Saudi list that they had subscribed, and the Kuwaiti list never held them. While storefronts are off
     * the check is the global one and the row is the row this site has always written.
     *
     * @return bool whether the address was added, or false when it was already on the list
     */
    public function signUp(string $email, ?int $customerId): bool
    {
        $isNew = !$this->markets->alreadySubscribed($email);

        if ($isNew) {
            $subscription = new Subscription;
            $subscription->email = $email;
            $subscription->forceFill($this->markets->columnForThisSignup());
            $subscription->save();
        }
        $this->recordConsent(email: $email, customerId: $customerId);

        return $isNew;
    }

    /**
     * Where a customer states a marketing choice of their own: the newsletter box.
     *
     * `subscriptions` holds an e-mail address and nothing else — no customer, no market, no text, no way to withdraw —
     * so while the consent gate is on the choice is ALSO written as a consent decision, which does carry all of those.
     * The `subscriptions` row is still written exactly as before, so nothing that reads that table changes.
     *
     * CALLED FOR AN ADDRESS THAT IS ALREADY SUBSCRIBED TOO, which it was not before: the duplicate check on
     * `subscriptions` meant that somebody who had unsubscribed through the link could never state a choice again, in
     * the only form that exists — an independent review drove three real POSTs and measured the second and third
     * writing nothing. The `subscriptions` row and the answer the visitor sees are untouched either way;
     * what changes is that a signed-in customer can now agree again after withdrawing.
     *
     * Nothing is written when the answer in force is already a grant, so subscribing twice still records once.
     *
     * A SIGNED-IN CUSTOMER'S CHOICE IS A GRANT; AN ANONYMOUS VISITOR'S IS A CLAIM. The form asks nothing of whoever
     * types the address, so a stranger can enter somebody else's — see MarketingConsentRecorder::claimForEmail.
     *
     * With the gate off this writes nothing at all.
     */
    private function recordConsent(string $email, ?int $customerId): void
    {
        if (!$this->gate->enabled()) {
            return;
        }

        $market = MarketingMarket::ofTheShopBeingServed(customerId: $customerId);

        $alreadyAnswered = $this->gate->choiceAlreadyRecorded(
            customerId: $customerId,
            email: $customerId ? null : $email,
            market: $market,
            channel: MarketingConsent::CHANNEL_EMAIL,
            purpose: MarketingConsent::PURPOSE_NEWSLETTER,
        );

        if ($alreadyAnswered) {
            return;
        }

        if ($customerId) {
            $this->recorder->grantForCustomer(
                customerId: $customerId,
                market: $market,
                channel: MarketingConsent::CHANNEL_EMAIL,
                purpose: MarketingConsent::PURPOSE_NEWSLETTER,
                source: MarketingConsent::SOURCE_NEWSLETTER_FORM,
            );

            return;
        }

        $this->recorder->claimForEmail(
            email: $email,
            market: $market,
            channel: MarketingConsent::CHANNEL_EMAIL,
            purpose: MarketingConsent::PURPOSE_NEWSLETTER,
            source: MarketingConsent::SOURCE_NEWSLETTER_FORM,
        );
    }
}
