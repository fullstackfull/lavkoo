<?php

namespace App\Services\Identity;

use App\Models\SellerStaff;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

/** Under which password a session of the website or of the seller panel was opened: a keyed digest of the stored hash, kept in the session itself. */
final class PasswordBehindASession
{
    private const GUARDS = ['customer', 'seller', 'member'];

    private const STAFF = 'seller_staff';

    private const SIGNED_IN_AT = 'signed_in_at_';

    private const KEY = 'opened_under_password_of_';

    public function keep(string $guard, Authenticatable $person): void
    {
        if ($this->isAsked($guard)) {
            session()->put(self::KEY . $guard, self::digest(id: $person->getAuthIdentifier(), password: $person->getAuthPassword()));
        }
    }

    public function keepOfStaff(SellerStaff $staff): void
    {
        session()->put(self::KEY . self::STAFF, self::digest(id: $staff->getKey(), password: $staff->password));
    }

    /** As {@see isStillGood()}, for an employee of a shop. */
    public function isStillGoodForStaff(SellerStaff $staff): bool
    {
        $kept = session(self::KEY . self::STAFF);
        if (!is_string($kept) || !str_starts_with($kept, $staff->getKey() . ':')) {
            $this->keepOfStaff($staff);

            return true;
        }

        return hash_equals($kept, self::digest(id: $staff->getKey(), password: $staff->password));
    }

    /** When somebody signed in in this browser by themselves; nothing when the browser only remembered them. */
    public function noteTheSignIn(string $guard): void
    {
        if ($this->isAsked($guard) && !Auth::guard($guard)->viaRemember()) {
            session()->put(self::SIGNED_IN_AT . $guard, now()->timestamp);
        }
    }

    public function signedInAt(string $guard): ?CarbonImmutable
    {
        $at = request()->hasSession() ? session(self::SIGNED_IN_AT . $guard) : null;

        return is_int($at) ? CarbonImmutable::createFromTimestamp($at) : null;
    }

    /** A session from before this was asked, and one of somebody else than the digest names, takes the password it is found under. */
    public function isStillGood(string $guard, Authenticatable $person): bool
    {
        if (!$this->isAsked($guard)) {
            return true;
        }

        $kept = session(self::KEY . $guard);
        if (!is_string($kept) || !str_starts_with($kept, $person->getAuthIdentifier() . ':')) {
            $this->keep(guard: $guard, person: $person);

            return true;
        }

        return hash_equals($kept, self::digest(id: $person->getAuthIdentifier(), password: $person->getAuthPassword()));
    }

    /** An employee's session carries the guard of the shop but not its password; {@see \App\Http\Middleware\SellerStaffAccessMiddleware} asks theirs. */
    private function isAsked(string $guard): bool
    {
        return in_array($guard, self::GUARDS, true) && request()->hasSession() && !($guard === 'seller' && session('seller_staff_id'));
    }

    private static function digest(int|string $id, ?string $password): string
    {
        return $id . ':' . hash_hmac('sha256', (string) $password, (string) config('app.key'));
    }
}
