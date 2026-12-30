<?php

namespace App\Services\Orders;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * The address a letter gives its reader to follow an order. It is signed for that one order and names nobody: a telephone number in an address travels
 * into the history of the browser, the logs of the server and whatever counts the visits.
 */
final class LinkOfAnOrder
{
    private const ROUTE = 'track-order.result';

    private const DAYS = 180;

    /** What the signature is about. Whatever a letter or its reader's mail program adds to an address does not break it. */
    private const SIGNED = ['order_id', 'expires', 'signature'];

    public function to(int|string $orderId): string
    {
        return url(URL::temporarySignedRoute(name: self::ROUTE, expiration: now()->addDays(self::DAYS), parameters: ['order_id' => $orderId], absolute: false));
    }

    /** Whether this request came by such an address, for the very order it names. */
    public function isFollowedBy(Request $request): bool
    {
        return $request->isMethodSafe()
            && $request->query->has('signature')
            && URL::hasValidSignature($request, absolute: false, ignoreQuery: array_values(array_diff(array_keys($request->query->all()), self::SIGNED)));
    }
}
