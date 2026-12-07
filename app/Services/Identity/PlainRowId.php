<?php

namespace App\Services\Identity;

/**
 * The row id a value names, or null when it does not name one.
 *
 * Ids reach the platform from devices, in request fields and query strings, and the columns they are compared against are
 * `bigInteger`. A value that is not a plain whole number is not an id: on a strict server it is an error, on a lenient one it is
 * silently `0`, which is a real row of several tables, and `'7 OR 1=1'` casts to `7`. So the question "is this an id at all" is asked
 * before any query is built, and a value that is not one simply finds nothing.
 *
 * It is deliberately narrower than `(int)`: no leading zero, no sign, no spaces, no float, nothing past the digits -- one way of
 * writing a number, so two spellings of the same id cannot behave differently.
 *
 * `OrderAddressService::plainId()` and `GuestIdentifier::isAnIdentifierShape()` each hold a copy of this rule, written before it had a
 * home; the guest one also carries the range it mints in, which is its own business. They are left as they are because both are proved
 * where they stand, and this exists so that nothing new adds a fourth copy.
 */
final class PlainRowId
{
    private const ONE_WAY_TO_WRITE_A_NUMBER = '/^[1-9]\d{0,17}$/';

    public static function in(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return is_string($value) && preg_match(self::ONE_WAY_TO_WRITE_A_NUMBER, $value) === 1 ? (int) $value : null;
    }
}
