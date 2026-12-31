<?php

namespace App\Http\Middleware;

use App\Services\Platform\Policy;
use App\Services\Security\BrowserConnection;
use App\Services\Security\WhereAPageMayLoadFrom;
use App\Utils\RequestArea;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a browser is told of every answer: it is what it says it is, and another site is not given the full address a person came from.
 *
 * A page of a panel may be framed by the panel itself and by nobody else. The shop may be framed: the theme editor shows it from another address of
 * the platform, and a card provider may bring a customer back to it inside a frame of its own.
 *
 * A file the application hands out (an export, an invoice, a bought file) is for the one who asked. The framework calls every such answer public, and
 * a store between the shop and the browser would keep it. One that says how long it may be kept was meant to be shared and stays as it is.
 *
 * The devices nothing here uses are closed to every page and to whatever it frames. The camera, the microphone and the place of a person are kept to the panel's
 * own pages in a panel, and are left alone in the shop, where a chat or a map in a frame may ask for them. Paying from inside a frame is never touched.
 *
 * For how many days a browser keeps to https by itself is the operator's figure and ships at none: a browser holds to it even when the certificate has lapsed.
 */
class SayHowAPageMayBeUsed
{
    public const HTTPS_DAYS = 'security_https_remembered_for_days';

    private const UNUSED_DEVICES = 'usb=(), serial=(), hid=(), midi=()';

    private const OWN_PAGES_ONLY = 'camera=(self), microphone=(self), geolocation=(self)';

    public function __construct(private readonly Policy $policy, private readonly WhereAPageMayLoadFrom $sources)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $isAPanel = RequestArea::isWebPanel() || $request->is('login/*');
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if (!$response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        if ($response instanceof BinaryFileResponse && !$response->headers->hasCacheControlDirective('max-age') && !$response->headers->hasCacheControlDirective('s-maxage')) {
            $response->setPrivate();
        }
        if ($isAPanel) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        if (!$response->headers->has('Permissions-Policy')) {
            $response->headers->set('Permissions-Policy', $isAPanel ? self::UNUSED_DEVICES . ', ' . self::OWN_PAGES_ONLY : self::UNUSED_DEVICES);
        }
        $this->sources->sayOn(response: $response, request: $request, isAPanel: $isAPanel);
        $this->keepToHttps(response: $response, request: $request);
        headers_sent() || header_remove('X-Powered-By');

        return $response;
    }

    private function keepToHttps(Response $response, Request $request): void
    {
        // An address that is refused, or closed, reads no setting.
        if ($response->isClientError() || $response->headers->has('Strict-Transport-Security') || !BrowserConnection::isHttps(request: $request)) {
            return;
        }

        $days = $this->policy->int(self::HTTPS_DAYS);
        if ($days > 0) {
            $response->headers->set('Strict-Transport-Security', 'max-age=' . $days * 86400);
        }
    }
}
