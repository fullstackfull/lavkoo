<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Profile\ProfileLink;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\CampaignService;
use App\Services\Analytics\Support\AttributionEngine;
use App\Services\Analytics\Support\BotDetector;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Profiles\Credit\OpenedLink;
use App\Services\Profiles\Credit\ProfileLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The short link a campaign hands out.
 *
 * The security shape matters more than the feature. This endpoint never redirects to a URL from
 * the request: it looks up a row an administrator created, re-validates that row's destination
 * against the allow-list, and only then sends the visitor. A code that does not exist, is
 * inactive, has expired, or whose destination no longer passes is not followed — the visitor goes
 * to the shop's home page instead of anywhere an attacker chose.
 *
 * Everything analytics-related here is best-effort. A printed QR on a shop window has to work when
 * the analytics database does not.
 */
class CampaignRedirectController extends Controller
{
    public function __construct(
        private readonly CampaignService $campaigns,
        private readonly VisitorContext $context,
        private readonly BotDetector $bots,
        private readonly AttributionEngine $attribution,
        private readonly Analytics $analytics,
        private readonly PrivacyGate $privacy,
        private readonly ProfileLinks $links,
        private readonly OpenedLink $opened,
    ) {
    }

    public function __invoke(Request $request, string $code): RedirectResponse
    {
        $resolved = $this->campaigns->resolve($code);

        if (!$resolved['ok']) {
            // Deliberately quiet: a 404 page for a mistyped code on a poster is a worse outcome
            // than the home page, and telling a prober which codes exist is worse than either.
            return redirect()->to('/');
        }

        if ($this->links->isOfSomebody($resolved['campaign']) && ($link = $this->links->find($resolved['campaign']->code)) !== null) {
            return redirect()->to($this->openTheLinkOf($request, $link, $resolved['campaign']));
        }

        $this->remember($request, $code);
        $this->record($request, $resolved['campaign']);

        // 302, not 301: a permanently-cached redirect cannot be retired, retargeted or counted
        // again, and a campaign link's whole purpose is to be measured.
        return redirect()->away($resolved['url'], 302);
    }

    /**
     * The link of a person leads to its page whatever else is true. It is counted and remembered only for a person who may be measured; for one who has not been
     * asked yet the code goes along in the address, and the page opens the link again after a yes.
     */
    private function openTheLinkOf(Request $request, ProfileLink $link, object $campaign): string
    {
        $address = $this->links->leadsTo($link, $campaign);

        try {
            if ($this->links->credits($link)) {
                if ($this->opened->mayBeCounted($request)) {
                    $this->opened->remember($request, $link);
                    $this->remember($request, $link->code);
                    $this->record($request, $campaign);
                } elseif ($this->opened->waitsForAnAnswer($request)) {
                    return $this->links->withItsCode($address, $link);
                }
            }
        } catch (\Throwable) {
            // A link that cannot be counted still has to arrive.
        }

        return $address;
    }

    /**
     * Leave the campaign code where the visit that follows can find it.
     *
     * The redirect lands the visitor on a page carrying the campaign's UTM parameters, so the
     * attribution engine would resolve it anyway — but a customer who edits the URL, or a link
     * that lands on a page that strips its query, would lose it. The cookie is short-lived because
     * it should only survive the redirect itself.
     */
    private function remember(Request $request, string $code): void
    {
        try {
            $request->attributes->set('analytics_campaign_code', $code);

            // Nobody is known by a cookie before they said yes where they are asked first. What the address carries still says where they came from.
            if (!$this->privacy->allows($request)) {
                return;
            }

            cookie()->queue(cookie(
                VisitorContext::CAMPAIGN_COOKIE,
                $code,
                30,          // minutes
                null, null, null,
                false,
            ));
        } catch (\Throwable) {
            // The UTM parameters on the destination still carry the attribution.
        }
    }

    private function record(Request $request, object $campaign): void
    {
        try {
            $this->context->resolve($request);

            $this->campaigns->recordClick($campaign, [
                'visitor_id' => $this->context->visitorId($request),
                'device' => $this->bots->device($request),
                'country' => $this->context->country($request),
                'referrer_domain' => $this->attribution->referrerDomain($request),
                'is_bot' => $this->bots->isBot($request),
                'ip_hash' => null,
            ]);

            // The click table answers "how is this link performing"; the event stream answers "what
            // did the person who clicked it go on to do". Writing only the first left campaign_clicked
            // in the catalogue as an event nothing produced, so every journey through a short link
            // started at the destination page with no visible arrival.
            $this->analytics->campaignClicked(campaignId: (int) $campaign->id, code: (string) $campaign->code);
        } catch (\Throwable) {
            // A click that cannot be counted still has to arrive.
        }
    }
}
