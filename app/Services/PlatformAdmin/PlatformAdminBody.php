<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminApiException;
use Illuminate\Http\Request;

/**
 * What a request of the platform admin API sent, read as the type the action needs or refused (GCC-20 level 2).
 *
 * The reads of this API take nothing but a `market`, a window and a page, so each controller could ask for its own field and say its own refusal. The
 * ACTS take a body, six of them, and a field read six times in six ways is six chances for one of them to accept a word where a number was meant --
 * which is the defect family this repository has closed at more than ninety sites. So the body is read HERE, once, and a field that is not what the
 * action needs is a 422 naming the field, whichever action asked for it.
 *
 * It is deliberately not a Laravel validator. The refusals of this API are its own shape -- an error code, a message and the members that explain it --
 * and a validator would answer the framework's, which is a second error body on one API. Every other refusal of this API is built the same way.
 */
final class PlatformAdminBody
{
    /** The longest a line of text one of these actions takes may be: a note, a reason, a setting's value. Longer is refused rather than clipped. */
    public const TEXT_LIMIT = 2000;

    /**
     * A field that must be the id of a row: a whole number above zero, sent as a number or as the digits of one.
     *
     * @throws PlatformAdminApiException
     */
    public static function id(Request $request, string $field): int
    {
        $given = $request->input($field);

        if (is_int($given) && $given > 0) {
            return $given;
        }

        if (is_string($given) && preg_match('/^[1-9][0-9]*$/', trim($given)) === 1) {
            return (int) trim($given);
        }

        throw PlatformAdminApiException::invalidField(field: $field, expected: 'the id of a row: a whole number above zero');
    }

    /**
     * A field that must be a line of text somebody wrote: not empty once trimmed, and within {@see TEXT_LIMIT}.
     *
     * The value is returned trimmed and otherwise exactly as it was sent. Nothing is stripped, escaped or rewritten: a note is stored as the person
     * typed it, and the one place a value of this API is made safe is where it is rendered.
     *
     * @throws PlatformAdminApiException
     */
    public static function text(Request $request, string $field, int $limit = self::TEXT_LIMIT): string
    {
        $given = $request->input($field);

        if (is_string($given)) {
            $trimmed = trim($given);

            if ($trimmed !== '' && mb_strlen($trimmed) <= $limit) {
                return $trimmed;
            }
        }

        throw PlatformAdminApiException::invalidField(field: $field, expected: "a line of text of at most {$limit} characters");
    }

    /**
     * An amount: zero or more, with no more decimals than what it is counted in has. More are refused rather than rounded, because the figure a person
     * confirmed is the figure that is written.
     *
     * @return string the amount with exactly those decimals, which is how two of them are compared
     *
     * @throws PlatformAdminApiException
     */
    public static function amount(mixed $given, string $field, int $decimals): string
    {
        $written = is_int($given) || is_float($given) ? (string) $given : (is_string($given) ? trim($given) : '');
        $fraction = $decimals > 0 ? "(\\.[0-9]{1,{$decimals}})?" : '';

        return preg_match("/^[0-9]{1,12}{$fraction}$/", $written) === 1
            ? number_format((float) $written, $decimals, '.', '')
            : throw PlatformAdminApiException::invalidField(field: $field, expected: "an amount of zero or more with at most {$decimals} decimals");
    }

    /**
     * A field that must be a count: a whole number of zero or more.
     *
     * @throws PlatformAdminApiException
     */
    public static function count(Request $request, string $field): int
    {
        $given = $request->input($field);

        return (is_int($given) || is_string($given)) && preg_match('/^[0-9]{1,9}$/', trim((string) $given)) === 1
            ? (int) $given
            : throw PlatformAdminApiException::invalidField(field: $field, expected: 'a whole number of zero or more');
    }

    /**
     * What a person saw of the row they are about to change, null where nothing stood. It has to be SENT: a request that leaves it out has not shown
     * anybody what it replaces.
     *
     * @throws PlatformAdminApiException
     */
    public static function seenId(Request $request, string $field): ?int
    {
        return $request->exists($field) && $request->input($field) === null ? null : self::id(request: $request, field: $field);
    }

    /**
     * A field that must be one of a named set of words, compared exactly as the set spells them.
     *
     * @param list<string> $allowed
     *
     * @throws PlatformAdminApiException
     */
    public static function oneOf(Request $request, string $field, array $allowed): string
    {
        $given = $request->input($field);

        if (is_string($given) && in_array($given, $allowed, true)) {
            return $given;
        }

        throw PlatformAdminApiException::invalidField(field: $field, expected: 'one of: ' . implode(', ', $allowed), extra: ['allowed' => $allowed]);
    }
}
