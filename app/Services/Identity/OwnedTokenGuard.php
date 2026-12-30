<?php

namespace App\Services\Identity;

use App\Services\Platform\Policy;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passport\Guards\TokenGuard;
use Laravel\Passport\Token;

/**
 * The guard of the customer API. Passport believes the customer a signed token names; this guard asks the shop's own record of that token
 * as well: it has to belong to that very customer, be neither revoked nor expired nor out of use for the days of the operating rule
 * ({@see SignInOfAnApp::DAYS_UNUSED}), and the customer has to be active.
 *
 * It reads the two rows Passport has read by then, so it costs no query but the note, once a day, that the sign-in is in use. A token it refuses is no token: `auth:api` answers its 401 and the
 * doors that also take a guest go on as for a caller without one.
 */
final class OwnedTokenGuard extends TokenGuard
{
    public const USED_AT = 'last_used_at';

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
            && (bool) $customer->is_active
            && $this->isInUse(token: $token);
    }

    /** One without a day is in use, and its days are counted from this request on: nobody is signed out by a day that was never written. */
    private function isInUse(Token $token): bool
    {
        if (!array_key_exists(self::USED_AT, $token->getAttributes())) {
            return true;
        }

        $lastUsed = $token->getAttribute(self::USED_AT);
        if ($lastUsed !== null && SignInOfAnApp::isOver(lastUsed: CarbonImmutable::parse($lastUsed), days: app(Policy::class)->int(SignInOfAnApp::DAYS_UNUSED))) {
            return false;
        }

        if (SignInOfAnApp::isToBeStamped($token->getAttribute(self::USED_AT))) {
            $token->newQueryWithoutScopes()->toBase()->where('id', $token->getKey())->update([self::USED_AT => now()]);
        }

        return true;
    }
}
