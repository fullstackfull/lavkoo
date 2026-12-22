<?php

namespace App\Http\Middleware;

use App\Services\Identity\GuestIdentifier;
use Closure;
use Illuminate\Http\Request;

class APIGuestMiddleware
{
    public function __construct(private readonly GuestIdentifier $identifiers)
    {
    }

    /**
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        // Previously: `if ($request->header('Authorization') && app('auth')->guard('api'))`.
        // app('auth')->guard('api') returns a guard OBJECT and is always truthy, so the condition
        // reduced to "is an Authorization header present?" — the token was never validated. Validate the token for real instead.
        // The customer the token names becomes the request's user. It is never written into the input: input is what the
        // caller sends, so a "user" field there is not an identity and must not be read as one.
        if ($request->header('Authorization') && auth('api')->check()) {
            $tokenCustomer = auth('api')->user();
            $request->setUserResolver(static fn (?string $guard = null) => $guard === null ? $tokenCustomer : auth($guard)->user());

            // The handlers behind this gate read a guest's addresses for a customer who names one, which is how an address saved before
            // signing in is ordered with afterwards. So the guest has to be theirs, and one that is not is a guest nobody named.
            $this->identifiers->forgetAGuestTheCallerCannotProve(request: $request);

            return $next($request);
        }

        // Previously `if ($request->guest_id)`, which is true of ANY non-empty string a caller sends. The value is then written into
        // `carts.customer_id`, `orders.customer_id` and `shipping_addresses.customer_id`, all declared `bigInteger`, and every guest
        // route is scoped to it and to nothing else (A2-07). So `guest-1` was a 500 on a strict server and customer 0 -- one cart shared
        // by every caller who sent a word -- on a lenient one, and the number after a real id was a guessing attempt answered with an
        // empty cart to keep guessing from. `GuestIdentifier` is the one place that decides what an identifier is, on both ends: what is
        // minted, and what is accepted -- and from whom.
        if ($this->identifiers->belongsToTheCaller($request->guest_id)) {
            return $next($request);
        }

        // Previously `response()->json(['Unauthorized', 401])` — the 401 was passed as part of the
        // BODY, not as the status, so a failed authorization returned HTTP 200 and clients that
        // trust status codes read it as success.
        return response()->json(['message' => 'Unauthorized'], 401);
    }
}
