<?php

namespace App\Services\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Writes what a person answered. The only class that writes a consent row.
 *
 * Every answer is an INSERT. Granting after a withdrawal writes a grant; withdrawing after a grant writes a
 * withdrawal; the grant row is left exactly as it was. Nothing here updates or deletes, and the model refuses both
 * anyway, so a mistake in a future caller cannot quietly rewrite history.
 *
 * WITHDRAWING IS IDEMPOTENT. A person who opens the unsubscribe link in an e-mail twice — or whose mail client
 * prefetches it and then they click it — has said one thing once, so the second call writes nothing and raises
 * nothing. That is read-then-insert inside a transaction, which is enough for a person clicking twice; two requests
 * arriving in the same instant can still write two withdrawal rows, and the answer in force is the same either way.
 *
 * EXCEPT AFTER A YES THAT TOOK IT BACK. An account's yes answers the refusal of its address without a row that says so under
 * the address as a decision ({@see MarketingAddressRefusal}), so a no said there afterwards is a new one and is written.
 *
 * EVERY ROW IS SCOPED, and no caller has to remember to do it. The shop the decision is about and the company that sells
 * there are filled by {@see MarketingConsentScope} from the market it is filed under, so a form, a sender or a future
 * writer cannot file a decision under nobody by forgetting an argument (A2-13, M-556). A WITHDRAWAL names the grant's own
 * pair, because where the grant was given is a recorded fact and the click that withdraws it is a guess at one.
 *
 * A PERSON ANSWERS FOR A CHANNEL, AND EVERY SENDER ASKS FOR A PURPOSE. A box on a form and the unsubscribe link of a
 * message both say "marketing on this channel", so {@see grantTheChannel()} and {@see withdrawFromTheChannel()} file one
 * row for each purpose of MarketingConsent::PURPOSES: what was agreed to can then be sent, and what was refused is
 * refused whichever message comes next. The newsletter form is the exception, and asks for the newsletter by name.
 */
final class MarketingConsentRecorder
{
    public function grantForCustomer(
        int $customerId,
        string $market,
        string $channel,
        string $purpose,
        string $source,
        ?string $textVersion = null,
        ?string $textHash = null,
        ?string $storefront = null,
        ?int $legalEntityId = null,
    ): CustomerMarketingConsent {
        $this->answerTheRefusalOfItsAddress(
            customerId: $customerId,
            market: $market,
            channel: $channel,
            purpose: $purpose,
            source: $source,
            textVersion: $textVersion,
            textHash: $textHash,
        );

        return $this->record(
            decision: CustomerMarketingConsent::DECISION_GRANTED,
            customerId: $customerId,
            subjectHash: MarketingSubject::forCustomer(customerId: $customerId),
            market: $market,
            channel: $channel,
            purpose: $purpose,
            source: $source,
            textVersion: $textVersion,
            textHash: $textHash,
            storefront: $storefront,
            legalEntityId: $legalEntityId,
        );
    }

    public function grantForEmail(
        string $email,
        string $market,
        string $channel,
        string $purpose,
        string $source,
        ?string $textVersion = null,
        ?string $textHash = null,
        ?string $storefront = null,
        ?int $legalEntityId = null,
    ): CustomerMarketingConsent {
        return $this->record(
            decision: CustomerMarketingConsent::DECISION_GRANTED,
            customerId: null,
            subjectHash: MarketingSubject::forEmail(email: $email),
            market: $market,
            channel: $channel,
            purpose: $purpose,
            source: $source,
            textVersion: $textVersion,
            textHash: $textHash,
            storefront: $storefront,
            legalEntityId: $legalEntityId,
        );
    }

    /**
     * Records that an address was typed into a form by somebody who was not signed in.
     *
     * NOT A GRANT. The newsletter box takes an address and asks nothing of whoever typed it, so a visitor can enter a
     * stranger's address; an independent review drove that through the real route and watched the gate's answer turn
     * from refuse to allow. A legal record that any passer-by can create for somebody else is not evidence of
     * consent, so what is written is a claim that the gate does not read as permission. Confirming a claim (a
     * double-opt-in e-mail) is a sender and a screen this branch does not add — see the PR's open list.
     */
    public function claimForEmail(
        string $email,
        string $market,
        string $channel,
        string $purpose,
        string $source,
        ?string $textVersion = null,
        ?string $textHash = null,
    ): CustomerMarketingConsent {
        return $this->record(
            decision: CustomerMarketingConsent::DECISION_PENDING,
            customerId: null,
            subjectHash: MarketingSubject::forEmail(email: $email),
            market: $market,
            channel: $channel,
            purpose: $purpose,
            source: $source,
            textVersion: $textVersion,
            textHash: $textHash,
        );
    }

    /**
     * A yes to a whole channel at one shop: a grant for each marketing purpose that has none in force, and an answer to each refusal the
     * customer's address has recorded since.
     *
     * @return int how many purposes it wrote an answer about, which is none when everything was granted already
     */
    public function grantTheChannel(
        int $customerId,
        string $market,
        string $channel,
        string $source,
        ?string $textVersion = null,
        ?string $textHash = null,
    ): int {
        return DB::transaction(function () use ($customerId, $market, $channel, $source, $textVersion, $textHash): int {
            $subjectHash = MarketingSubject::forCustomer(customerId: $customerId);
            $written = 0;

            foreach (MarketingConsent::PURPOSES as $purpose) {
                $answer = [
                    'customerId' => $customerId,
                    'market' => $market,
                    'channel' => $channel,
                    'purpose' => $purpose,
                    'source' => $source,
                    'textVersion' => $textVersion,
                    'textHash' => $textHash,
                ];

                if (CustomerMarketingConsent::latestDecision(subjectHash: $subjectHash, market: $market, channel: $channel, purpose: $purpose)?->granted()) {
                    $written += $this->answerTheRefusalOfItsAddress(...$answer) ? 1 : 0;

                    continue;
                }

                $this->grantForCustomer(...$answer);
                $written++;
            }

            return $written;
        });
    }

    /**
     * A no to a whole channel at one shop: a withdrawal for each marketing purpose that has none in force, the ones nobody ever asked about
     * included. In a market whose policy is opt-out a purpose without a row is a purpose that is sent, so the no has to be written down.
     *
     * @return int how many rows were written, which is none when everything was refused already
     */
    public function withdrawFromTheChannel(string $subjectHash, string $market, string $channel, string $source, ?int $customerId = null): int
    {
        return DB::transaction(function () use ($subjectHash, $market, $channel, $source, $customerId): int {
            $written = 0;

            foreach (MarketingConsent::PURPOSES as $purpose) {
                $inForce = $this->withdraw(
                    subjectHash: $subjectHash,
                    market: $market,
                    channel: $channel,
                    purpose: $purpose,
                    source: $source,
                    customerId: $customerId,
                );
                $written += $inForce->wasRecentlyCreated ? 1 : 0;
            }

            return $written;
        });
    }

    /**
     * Records that this subject no longer wants this channel and purpose in this market.
     *
     * Returns the row in force afterwards: the withdrawal this call wrote, or the withdrawal that was already there.
     */
    public function withdraw(
        string $subjectHash,
        string $market,
        string $channel,
        string $purpose,
        string $source,
        ?int $customerId = null,
        ?string $storefront = null,
        ?int $legalEntityId = null,
    ): CustomerMarketingConsent {
        return DB::transaction(function () use ($subjectHash, $market, $channel, $purpose, $source, $customerId, $storefront, $legalEntityId): CustomerMarketingConsent {
            $latest = CustomerMarketingConsent::latestDecision(subjectHash: $subjectHash, market: $market, channel: $channel, purpose: $purpose);

            if ($latest?->granted() === false
                && !$this->hasToBeSaidAgain(refusal: $latest, market: $market, purpose: $purpose, customerId: $customerId)) {
                return $latest;
            }

            $grant = $latest?->granted() ? $latest : null;

            return $this->record(
                decision: CustomerMarketingConsent::DECISION_WITHDRAWN,
                customerId: $customerId ?? $grant?->customer_id,
                subjectHash: $subjectHash,
                market: $market,
                channel: $channel,
                purpose: $purpose,
                source: $source,
                textVersion: $grant?->text_version,
                textHash: $grant?->text_hash,
                storefront: $storefront ?? $grant?->storefront,
                legalEntityId: $legalEntityId ?? $grant?->legal_entity_id,
            );
        });
    }

    /**
     * Whether a no is news although the newest decision is a no already: an account has claimed the subject since, or the address says for itself
     * what it had said through a message to an account, and that account may take back its own refusals only.
     */
    private function hasToBeSaidAgain(CustomerMarketingConsent $refusal, string $market, string $purpose, ?int $customerId): bool
    {
        $wasSaidThroughAnAccount = $refusal->customer_id !== null
            && $refusal->subject_hash !== MarketingSubject::forCustomer(customerId: $refusal->customer_id);

        return ($customerId === null && $wasSaidThroughAnAccount) || $refusal->wasClaimedSince(market: $market, purpose: $purpose);
    }

    /** Files a customer's yes under their address as well, where that address refused and they have not answered it since. */
    private function answerTheRefusalOfItsAddress(
        int $customerId,
        string $market,
        string $channel,
        string $purpose,
        string $source,
        ?string $textVersion,
        ?string $textHash,
    ): bool {
        $customer = User::query()->find($customerId);
        $refusal = $customer === null
            ? null
            : MarketingAddressRefusal::unanswered(customer: $customer, market: $market, channel: $channel, purpose: $purpose);

        if ($refusal === null) {
            return false;
        }

        $this->record(
            decision: CustomerMarketingConsent::DECISION_PENDING,
            customerId: $customerId,
            subjectHash: $refusal->subject_hash,
            market: $market,
            channel: $channel,
            purpose: $purpose,
            source: $source,
            textVersion: $textVersion,
            textHash: $textHash,
        );

        return true;
    }

    private function record(
        string $decision,
        ?int $customerId,
        string $subjectHash,
        string $market,
        string $channel,
        string $purpose,
        string $source,
        ?string $textVersion,
        ?string $textHash,
        ?string $storefront = null,
        ?int $legalEntityId = null,
    ): CustomerMarketingConsent {
        $market = MarketingConsent::market($market);
        $storefront = $storefront === null ? MarketingConsentScope::storefrontOf(market: $market) : MarketingConsent::market($storefront);

        return CustomerMarketingConsent::create([
            'customer_id' => $customerId,
            'subject_hash' => $subjectHash,
            'market' => $market,
            'storefront' => $storefront,
            'legal_entity_id' => $legalEntityId ?? MarketingConsentScope::sellingCompanyId(country: $storefront ?? $market),
            'channel' => $channel,
            'purpose' => $purpose,
            'decision' => $decision,
            'text_version' => $textVersion,
            'text_hash' => $textHash,
            'source' => $source,
            'recorded_at' => now(),
        ]);
    }
}
