<?php

namespace App\Services\Identity;

use App\Models\User;

/**
 * The account that "create an account" at a checkout would double: the one registered under the e-mail or under the phone that was typed.
 *
 * Every checkout of the website and of the app asks this before it registers a guest, and the settlement of a payment asks it again when the
 * money has arrived. The first half is the lookup they have always made, by the strings that were typed. The second half knows the phone
 * whichever way it was spelled ({@see CustomerPhone::takenBy()}), and the address as well ({@see CustomerEmail::takenBy()}); each answers
 * nothing while its own switch is off.
 *
 * What was left empty names nobody: an account that has no e-mail address is not the account of everybody who types none.
 *
 * What it finds is only ever used to refuse, or to file an order that is already paid. It never signs anybody in: typing a number at a
 * checkout does not prove that it is yours.
 */
final class RegisteredCustomer
{
    public static function under(mixed $email, mixed $phone): ?User
    {
        $typed = array_filter(['email' => $email, 'phone' => $phone], filled(...));
        $registered = $typed === [] ? null : self::accountUnderAnyOf($typed);
        $holder = $registered === null ? CustomerPhone::takenBy($phone) ?? CustomerEmail::takenBy($email) : null;

        return $holder === null ? $registered : User::find($holder);
    }

    /** @param non-empty-array<string, mixed> $typed what was typed, by the column it would be stored in */
    private static function accountUnderAnyOf(array $typed): ?User
    {
        $accounts = User::query();
        foreach ($typed as $column => $value) {
            $accounts->orWhere($column, $value);
        }

        return $accounts->first();
    }
}
