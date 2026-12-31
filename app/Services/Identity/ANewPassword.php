<?php

namespace App\Services\Identity;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * What a new password ends, on every path that stores one: the sign-ins of the apps, the "remember me" of every browser, and the sessions of the other
 * browsers ({@see PasswordBehindASession}). The phone or the browser the password was changed on goes on.
 */
final readonly class ANewPassword
{
    private const REMEMBERED_FOR_MINUTES = 576000;

    public function __construct(private CustomerRepositoryInterface $customers, private PasswordBehindASession $sessions)
    {
    }

    /** @param int|string|null $keptToken the sign-in of the app the customer has just changed it in */
    public function ofCustomer(int|string $id, int|string|null $keptToken = null): void
    {
        $this->customers->deleteAuthAccessTokens(id: $id, exceptTokenId: $keptToken);
        $this->endTheRemembered(person: User::query()->find($id), guard: 'customer');
    }

    /** The one sign-in a seller has in the app ends too; an app that changed the password itself is given a new one by its own controller. */
    public function ofSeller(int|string $id): void
    {
        $this->endTheRemembered(person: Seller::query()->find($id), guard: 'seller', signInOfTheApp: ['auth_token' => null]);
    }

    /** Somebody who looks after their own public page, in a browser or in the app of the sellers. */
    public function ofMember(Seller $account): void
    {
        $this->endTheRemembered(person: $account, guard: 'member', signInOfTheApp: ['auth_token' => null]);
    }

    /** @param array<string, null> $signInOfTheApp where the row of the person keeps it */
    private function endTheRemembered((Model&Authenticatable)|null $person, string $guard, array $signInOfTheApp = []): void
    {
        if ($person === null) {
            return;
        }

        $token = Str::random(60);
        $person->newQueryWithoutScopes()->toBase()->where($person->getKeyName(), $person->getKey())
            ->update(array_intersect_key([$person->getRememberTokenName() => $token] + $signInOfTheApp, $person->getAttributes()));

        if (request()->hasSession() && (string) Auth::guard($guard)->id() === (string) $person->getKey()) {
            $this->sessions->keep(guard: $guard, person: $person);
            $this->rememberThisBrowserAgain(person: $person, guard: $guard, token: $token);
        }
    }

    private function rememberThisBrowserAgain(Authenticatable $person, string $guard, string $token): void
    {
        $door = Auth::guard($guard);
        $cookie = $door->getRecallerName();

        if (request()->cookies->has($cookie)) {
            $value = implode('|', [$person->getAuthIdentifier(), $token, $door->hashPasswordForCookie($person->getAuthPassword())]);
            Cookie::queue(Cookie::make($cookie, $value, self::REMEMBERED_FOR_MINUTES));
        }
    }
}
