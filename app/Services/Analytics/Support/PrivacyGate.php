<?php

namespace App\Services\Analytics\Support;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\Privacy\ConsentRules;
use Illuminate\Http\Request;

/**
 * Whether this visit may be measured, and whether an advertising tag may be loaded on its pages: the one answer both read.
 *
 * It is made of three things: the signal of the browser, where the operator honours it; what the visitor answered; and, while they have answered nothing, the
 * rule of the shop's country ({@see ConsentRules}). A no is kept under every rule.
 *
 * The website answers with the cookie its banner writes, an app with the header {@see APP_HEADER}, because an app holds no cookie.
 *
 * WHAT MAY NOT BE MEASURED IS NOT ALWAYS SILENT. An order, a payment and what a seller does in their own panel are facts of the shop's own books, so they are
 * counted without saying who. An app that was built before it could answer is counted the same way: how much, and never who.
 */
class PrivacyGate
{
    /** The cookie the storefront's own consent banner writes. */
    public const CONSENT_COOKIE = '6valley_cookie_consent';

    /** What an app says for its customer: `accepted` or `refused`, and nothing while they have not been asked. */
    public const APP_HEADER = 'X-Privacy-Consent';

    public const ACCEPTED = 'accepted';

    /** The word the banner has always written for a no. */
    public const REFUSED = 'reject';

    public const REFUSED_BY_AN_APP = 'refused';

    /** How long an answer is kept, a no as long as a yes. */
    public const DAYS_AN_ANSWER_IS_KEPT = 180;

    private const REFUSALS = [self::REFUSED, self::REFUSED_BY_AN_APP, 'rejected', 'denied'];

    private ?bool $allowed = null;

    public function allows(Request $request): bool
    {
        return $this->allowed ??= $this->decide($request);
    }

    /** Why a visit was not measured, for the data-quality screen. Null when it was. */
    public function reason(Request $request): ?string
    {
        if ($this->allows($request)) {
            return null;
        }

        return $this->isAskedNotToTrack($request) ? 'do_not_track' : 'consent_not_given';
    }

    /** What the visitor answered: yes, no, or null while they have not. */
    public function answer(Request $request): ?bool
    {
        $said = $request->headers->get(self::APP_HEADER) ?? $request->cookie(self::CONSENT_COOKIE);
        $said = is_string($said) ? strtolower(trim($said)) : '';

        return match (true) {
            $said === self::ACCEPTED => true,
            in_array($said, self::REFUSALS, true) => false,
            default => null,
        };
    }

    /** Whether a page leaves the tags of other companies out altogether: the visitor said no, or their browser says it for them. */
    public function keepsTagsBack(Request $request): bool
    {
        return $this->reason($request) === 'do_not_track' || $this->answer($request) === false;
    }

    /** Whether an event of a visit that may not be measured is counted all the same, with nothing on it that says whose it was. */
    public function countsWithoutSayingWho(Request $request, AnalyticsEvent $event): bool
    {
        return $event->isOfTheShopsOwnBooks() || ($this->isAnAppThatSaysNothing($request) && !$this->isAskedNotToTrack($request));
    }

    /** Forget the decision — for tests and long-running workers, which serve many requests. */
    public function forget(): void
    {
        $this->allowed = null;
    }

    private function decide(Request $request): bool
    {
        return !$this->isAskedNotToTrack($request)
            && ($this->answer($request) ?? app(ConsentRules::class)->ofThisShop() !== ConsentRules::ASK_FIRST);
    }

    private function isAnAppThatSaysNothing(Request $request): bool
    {
        return $this->answer($request) === null && ($request->is('api/*') || $request->headers->has('X-App-Version'));
    }

    /**
     * DNT is the old header and Sec-GPC the one that carries legal weight in several places. Both
     * mean the same thing to this shop, so both are honoured.
     */
    private function isAskedNotToTrack(Request $request): bool
    {
        return app(AnalyticsPolicy::class)->respectDoNotTrack()
            && ($request->headers->get('DNT') === '1' || $request->headers->get('Sec-GPC') === '1');
    }
}
