<?php

namespace App\Services\Identity;

use App\Models\User;

/**
 * The number a one-time code proves, and the account that number opens (A2-06).
 *
 * Typing a code back proves one thing: that the person reads the messages sent to one number. So the number stays the same from the moment the
 * code is sent to the moment an account is opened with it: it is sent to the canonical number and remembered under it ({@see sentTo()}), and
 * the only account it opens is the one that holds that number, whichever way the account spells it ({@see accountItOpens()}). A sign-in by
 * code is the one path that opens an existing account by its number; every other path that is given a number which is taken stops there.
 *
 * Off while `gcc.identity.canonical_phone.checked` is off, which is how it ships: a code is sent to the string that was typed, remembered
 * under it, and opens the account that is stored under that very string.
 */
final class OneTimeCodeNumber
{
    /**
     * Where a code goes, and what it is remembered under.
     *
     * A string that no market can read in the storefront being served may still be the string an account of ANOTHER storefront is stored
     * under. The code then goes to that account's number, so that nobody opens it with a code that was delivered somewhere else.
     */
    public static function sentTo(string $typed): string
    {
        if (!CustomerPhone::isChecked()) {
            return $typed;
        }

        return CustomerPhone::canonical($typed) ?? CustomerPhone::canonicalOfTheAccountStoredAs($typed) ?? $typed;
    }

    /**
     * The account that holds the number a code was just entered for, or null when there is none and when the switch is off.
     *
     * Only a number written with its country code answers. One without it is a different number in each storefront, and the code may have
     * been sent from another one: such a string opens the account that is stored under it, which is what a caller asks for next.
     *
     * `$typedAs` is how the number was typed, where a caller still has it. It chooses between two accounts that share the number, so that
     * each spelling goes on opening the account it opened before; it never brings in an account that does not hold the number.
     */
    public static function accountItOpens(string $number, ?string $typedAs = null): ?User
    {
        if (!CustomerPhone::isChecked() || CustomerPhone::canonical($number) !== $number) {
            return null;
        }

        $holder = app(CustomerPhone::class)->accountHoldingTheSameNumber(raw: $number, typedAs: $typedAs);

        return $holder === null ? null : User::query()->find($holder);
    }
}
