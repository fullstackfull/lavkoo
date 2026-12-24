<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingConsentRecorder;
use App\Services\Marketing\MarketingUnsubscribeLink;
use Illuminate\Contracts\View\View;

/**
 * The unsubscribe link inside a marketing message.
 *
 * IT STOPS THE CHANNEL, NOT ONE KIND OF MESSAGE. A person who opens it is asking to be left alone by e-mail, or on WhatsApp,
 * by the shop that wrote to them, so every marketing purpose of that channel is withdrawn in that market; another channel
 * and another market are untouched, and so is every necessary message. It is withdrawn under every name the message was sent
 * to, the account and the address, and what the link says of both is MarketingUnsubscribeLink's to read.
 *
 * NO LOGIN. That is the whole point of the link: the person reading the message is in their mail client, not signed
 * in to the store, and often on a different device. The route carries Laravel's `signed` middleware instead, which is
 * what makes the token safe to act on.
 *
 * The answer is the same page whatever the token said — recorded, already recorded, or not a token this store wrote —
 * so the page cannot be used to find out whether an address is on file. THAT INCLUDES THE TABLE NOT BEING THERE: this
 * route is reachable before the migration has run and after a rollback, and an independent review measured it raising
 * a QueryException on both engines instead of answering. It asks the gate whether a decision can be recorded at all.
 *
 * It asks `recordable()`, NOT `enabled()`: a link that is already in somebody's inbox has to keep working after an
 * operator switches the feature off, because it can only ever REMOVE consent. MarketingConsentGate::recordable gives
 * the reason in full.
 */
class MarketingUnsubscribeController extends Controller
{
    public function __construct(
        private readonly MarketingConsentRecorder $recorder,
        private readonly MarketingConsentGate $gate,
    ) {
    }

    public function unsubscribe(string $token): View
    {
        $link = MarketingUnsubscribeLink::read(token: $token);

        if ($link !== null && $this->gate->recordable()) {
            $this->withdraw(link: $link);
        }

        return view('web-views.marketing.unsubscribed');
    }

    /** @param array{subject_hash: string, address_hash: string|null, markets: list<string>, channel: string, customer_id: int|null} $link */
    private function withdraw(array $link): void
    {
        foreach ($link['markets'] as $market) {
            foreach (array_filter([$link['subject_hash'], $link['address_hash']]) as $subjectHash) {
                $this->recorder->withdrawFromTheChannel(
                    subjectHash: $subjectHash,
                    market: $market,
                    channel: $link['channel'],
                    source: MarketingConsent::SOURCE_UNSUBSCRIBE_LINK,
                    customerId: $link['customer_id'],
                );
            }
        }
    }
}
