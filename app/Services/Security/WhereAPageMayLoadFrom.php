<?php

namespace App\Services\Security;

use App\Services\Platform\Policy;
use App\Services\Settings\SettingsInHand;
use Illuminate\Http\Request;
use Illuminate\Support\Lottery;
use Symfony\Component\HttpFoundation\Response;

/**
 * The content policy of a page, which is WATCHED and never enforced: a browser says which script it would have refused and loads it all the same. A shop's
 * own additions (a pixel, a chat, a gateway's script) are learnt this way before anything may be refused.
 *
 * A page of a panel is always watched, a page of the shop one time in twenty, because every report is a request of its own. An answer that is no page (an
 * error, an address that is closed) is left as it is, and nothing is read for it. Nor does the database get a question for this
 * alone: a page that is made while the settings of the shop are not at hand is not watched.
 */
final class WhereAPageMayLoadFrom
{
    public const SWITCH = 'security_watch_page_sources';

    public const REPORT_PATH = 'page-sources/report';

    private const ONE_SHOP_PAGE_IN = 20;

    /** Who serves the scripts this platform and its themes load by themselves: maps, sign-in, measuring, sharing, chat and the payment windows. */
    private const KNOWN_SCRIPTS = [
        'https://*.googleapis.com', 'https://*.gstatic.com', 'https://*.google.com', 'https://*.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.recaptcha.net',
        'https://connect.facebook.net', 'https://appleid.cdn-apple.com', 'https://analytics.tiktok.com', 'https://sc-static.net', 'https://static.ads-twitter.com',
        'https://snap.licdn.com', 'https://s.pinimg.com', 'https://*.sharethis.com', 'https://cdn.jsdelivr.net', 'https://embed.tawk.to',
        'https://js.stripe.com', 'https://checkout.razorpay.com', 'https://sdk.mercadopago.com', 'https://*.paypal.com', 'https://*.myfatoorah.com', 'https://*.paymob.com', 'https://js.paystack.co',
    ];

    public function __construct(private readonly Policy $policy)
    {
    }

    public function sayOn(Response $response, Request $request, bool $isAPanel): void
    {
        if ($response->headers->has('Content-Security-Policy') || !$this->isAPage(response: $response) || !$this->isWatched(isAPanel: $isAPanel)) {
            return;
        }

        $response->headers->set('Content-Security-Policy-Report-Only', implode('; ', [
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' blob: " . implode(' ', self::KNOWN_SCRIPTS),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self' https:",
            'report-uri ' . $request->getBaseUrl() . '/' . self::REPORT_PATH,
        ]));
    }

    private function isWatched(bool $isAPanel): bool
    {
        return ($isAPanel || Lottery::odds(1, self::ONE_SHOP_PAGE_IN)->choose()) && app(SettingsInHand::class)->areThere() && (bool) $this->policy->get(self::SWITCH);
    }

    private function isAPage(Response $response): bool
    {
        return $response->isSuccessful() && str_starts_with(strtolower((string) $response->headers->get('Content-Type', 'text/html')), 'text/html');
    }
}
