<?php

namespace App\Http\Middleware;

use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request that browses a storefront that a person has put in maintenance (I2-14), with the answer an app reads (503, the message and the end of the stop) or, on the website, the
 * maintenance page with the same words and a way to the storefronts that are open. It runs after the storefront middleware, so it judges the storefront the request was bound to, and it is
 * adopted only by the routes that browse a storefront: the catalogue, the cart and the theme. The routes that serve what a customer already has (the orders, their
 * tracking, refund requests, payment callbacks, webhooks), the pages that say how to reach the shop and the admin panel do not carry it, so an earlier order is always served (I2-16). A signed-in
 * administrator goes on seeing the website, as in the platform's own maintenance. One storefront in maintenance does not
 * touch another, and while storefronts are off nothing is refused.
 */
class EnsureStorefrontIsAvailable
{
    public function __construct(private readonly StorefrontChoice $choice)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!StorefrontResolver::fromConfig()->isEnabled()) {
            return $next($request);
        }

        $lifecycle = app(StorefrontLifecycle::class);
        $country = StorefrontContext::current()->storefront;

        if ($lifecycle->stopModeOf($country) !== StorefrontLifecycle::MAINTENANCE) {
            return $next($request);
        }

        if (!isApiRequest() && auth('admin')->check()) {
            return $next($request);
        }

        $status = $lifecycle->statusOf($country);
        $message = $status['message'] ?? translate('storefront_is_in_maintenance');

        return isApiRequest() || $request->expectsJson()
            ? response()->json(['code' => 'storefront_maintenance', 'message' => $message, 'until' => $status['until']], 503)
            : $this->page(message: $message, until: $status['until']);
    }

    /** The platform's own maintenance page, in this storefront's words. A visitor whose storefront is remembered has no other page to leave it from. */
    private function page(string $message, ?string $until): Response
    {
        return response()->view(VIEW_FILE_NAMES['maintenance_mode'], [
            'maintenanceMessages' => [
                'business_number' => 0,
                'business_email' => 0,
                ...(array) getWebConfig(name: 'maintenance_message_setup'),
                'maintenance_message' => $message,
                'message_body' => '',
            ],
            'until' => $until,
            'openStorefronts' => array_filter($this->choice->offered(), static fn (array $storefront): bool => !$storefront['chosen']),
        ], 503);
    }
}
