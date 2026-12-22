<?php

namespace App\Http\Middleware;

use App\Services\Identity\GuestIdentifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GuestMiddleware
{
    public function __construct(private readonly GuestIdentifier $identifiers)
    {
    }

    /**
     * Gives a visitor who is not signed in a guest identity, kept in their session.
     *
     * It mints through `GuestIdentifier` rather than inserting here, because this is the SECOND creation path of a guest id and a guessable
     * id issued by either one is guessable (A2-07): the website's id goes into the same `customer_id` columns the mobile API reads by. One
     * place decides what an identifier is, and that the guest of a session is proven by the session and by nothing else.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (!Auth::guard('customer')->check()) {
            if (!session('guest_id')) {
                $guest = $this->identifiers->createForASession([
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);

                session()->put('guest_id', $guest->id);
            }
        }
        return $next($request);
    }
}
