<?php

namespace App\Services\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Models\User;

/**
 * The no an address said for itself, and when a yes in the account of that address takes it back (I1-08).
 *
 * A guest's reminder and a visitor's newsletter are sent to an address and to no account, so the no their link records is the address's. A sender
 * asks about a person by both names and a no under either one stops the message, which left somebody who refused as a guest and says yes in an
 * account with no way back: a form writes under the account, and nothing wrote under the address.
 *
 * So a yes given in an account is also filed under its address, where that address holds a refusal, as a CLAIM that names the account. It takes
 * the refusal back, for the purposes it was given for and at that shop, while both of these hold:
 *
 *  - **it is the newer of the two**. A no said after it is in force again, from the same link as well;
 *  - **the address is shown to be the account's**: its owner has verified it, or the refusal itself came from a message sent to this account.
 *    Anybody can open an account under somebody else's address, and that is not the mailbox changing its mind.
 *
 * Both are read when a message is about to be sent and nothing is rewritten, so a yes given before the address was verified counts from the day it
 * is, and an account that moves to another address takes no refusal of the old one with it.
 */
final class MarketingAddressRefusal
{
    /** The refusal this account's address holds for a purpose, that the account has said nothing about since, or null. */
    public static function unanswered(User $customer, string $market, string $channel, string $purpose): ?CustomerMarketingConsent
    {
        $refusal = self::inForce(customer: $customer, market: $market, channel: $channel, purpose: $purpose);

        return $refusal?->wasClaimedSince(market: $market, purpose: $purpose, customerId: (int) $customer->id) === false ? $refusal : null;
    }

    /** Whether the address of this account still refuses any of what a channel sends, whatever the account said. */
    public static function standsAgainstTheChannel(User $customer, string $market, string $channel): bool
    {
        foreach (MarketingConsent::PURPOSES as $purpose) {
            $refusal = self::inForce(customer: $customer, market: $market, channel: $channel, purpose: $purpose);

            if ($refusal !== null && !self::isTakenBack(refusal: $refusal, customerId: (int) $customer->id, market: $market, purpose: $purpose)) {
                return true;
            }
        }

        return false;
    }

    /** Whether this account has taken back a refusal that was recorded under its address. */
    public static function isTakenBack(CustomerMarketingConsent $refusal, int $customerId, string $market, string $purpose): bool
    {
        if (!$refusal->wasClaimedSince(market: $market, purpose: $purpose, customerId: $customerId)) {
            return false;
        }

        $customer = User::query()->find($customerId);

        return $customer !== null
            && $refusal->subject_hash === MarketingSubject::forEmail(email: (string) $customer->email)
            && ($customer->is_email_verified || $refusal->customer_id === $customerId);
    }

    private static function inForce(User $customer, string $market, string $channel, string $purpose): ?CustomerMarketingConsent
    {
        $answer = blank($customer->email) ? null : CustomerMarketingConsent::answerInForce(
            subjectHash: MarketingSubject::forEmail(email: (string) $customer->email),
            market: $market,
            channel: $channel,
            purpose: $purpose,
        );

        return $answer?->granted() === false ? $answer : null;
    }
}
