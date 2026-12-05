<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The closed switch in front of the cross-border route rate screen (H1-07).
 *
 * The owner approved preparing the screen "behind a closed switch", and this is the switch. While `gcc.shipping.cross_border_rates.screen`
 * is off -- which is how the platform ships -- every route of the screen answers 404, so there is nothing to find, nothing to post to and
 * no rate anybody can enter by guessing a URL.
 *
 * **404 and not a redirect with a message**, because the question is whether this screen exists on this installation at all. A redirect
 * would tell whoever asked that it does and that they may not use it; the permission middleware behind this one is where that answer
 * belongs, for a screen that IS open.
 *
 * It is a different switch from `gcc.shipping.cross_border_rates.enabled`, which decides whether a rate is CHARGED. Both ship off; the
 * useful combination while this is being prepared is the screen open and the charging closed, so rates can be entered and reviewed while
 * every basket is charged exactly what it is charged today.
 */
class OnlyWhileTheRouteRateScreenIsOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('gcc.shipping.cross_border_rates.screen', false), 404);

        return $next($request);
    }
}
