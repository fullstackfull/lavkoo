<?php

namespace App\Services\Identity;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** An account opened through Google, Facebook or Apple is entered through them, or with a password its owner has set. */
final class PasswordOfAProviderAccount
{
    public static function nobodyKnows(): string
    {
        return Hash::make(Str::random(64));
    }

    /** @return Closure(Authenticatable): bool what a sign-in with a password asks after the password itself was right */
    public static function isOneItsOwnerSet(?string $password): Closure
    {
        return static fn (Authenticatable $user): bool => blank($user->getAttribute('social_id'))
            || !in_array(mb_strtolower(trim((string) $password)), [mb_strtolower((string) $user->getAttribute('email')), mb_strtolower((string) $user->getAttribute('social_id'))], true);
    }
}
