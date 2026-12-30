<?php

namespace App\Services\Identity;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passport\Guards\TokenGuard;
use Laravel\Passport\Token;

/**
 * The guard of the customer API. Passport believes the customer a signed token names; this guard asks the shop's own record of that token
 * as well: it has to belong to that very customer, be neither revoked nor expired, and the customer has to be active.
 *
 * It reads the two rows Passport has read by then, so it costs no query. A token it refuses is no token: `auth:api` answers its 401 and the
 * doors that also take a guest go on as for a caller without one.
 */
final class OwnedTokenGuard extends TokenGuard
{
    protected function authenticateViaBearerToken($request): ?Authenticatable
    {
        $customer = parent::authenticateViaBearerToken($request);

        return $customer !== null && $this->isTheCustomersOwn(token: $customer->token(), customer: $customer) ? $customer : null;
    }

    /** No customer of this shop is given the cookie Passport can put a token in, so one is not taken either. */
    protected function authenticateViaCookie($request): ?Authenticatable
    {
        return null;
    }

    private function isTheCustomersOwn(Token $token, Authenticatable $customer): bool
    {
        return (string) $token->user_id === (string) $customer->getAuthIdentifier()
            && !$token->revoked
            && $token->expires_at?->isFuture() === true
            && (bool) $customer->is_active;
    }
}
