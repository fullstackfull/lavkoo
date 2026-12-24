<?php

namespace App\Rules;

use App\Services\Identity\CustomerPhone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * One account per phone NUMBER, not per spelling of it (A2-06).
 *
 * `unique:users` compares the string that was typed, so `05XX XXX XXX`, `+9665XX XXX XXX` and `00966 5X XXX XXX` are three customers with
 * one phone -- and whichever row a later sign-in finds first decides which account the person gets. This rule asks
 * {@see CustomerPhone::takenBy()}, which compares the number.
 *
 * It sits BESIDE `unique:users` rather than replacing it: the exact-string key is the cheap and indexed half, and a rule that replaced it
 * would turn one query into two for the commonest case. A field whose refusal has to read the same whichever half refused puts this one
 * first ({@see before()}).
 *
 * The sentence is the one the path already refuses a taken number with, and it never says whose the number is.
 *
 * Off while `gcc.identity.canonical_phone.checked` is off, which is how it ships: not one query is made and every path refuses exactly
 * what it refuses today.
 */
final class OneAccountPerPhone implements ValidationRule
{
    public const MESSAGE = 'phone_number_already_has_been_taken';

    /** What a seller's screen, a provider's sign-in and the checkout say: that the number is registered, and nothing about whose it is. */
    public const ALREADY_REGISTERED = 'Already_registered';

    /** The same sentence, for a path that refuses without a validator. */
    public static function alreadyRegistered(): string
    {
        return translate('Already_registered');
    }

    /**
     * @param int|string|null $exceptAccountId the account being edited, which holds its own number and is not a duplicate of itself
     * @param string $message the language key of the refusal
     */
    public function __construct(private readonly int|string|null $exceptAccountId = null, private readonly string $message = self::MESSAGE)
    {
    }

    /**
     * The rules of a phone field with this one asked first, so that a number that is taken is refused in one sentence, whether it was typed
     * as it is stored or not. While the switch is off they are the field's own rules and nothing else.
     *
     * @param list<string|ValidationRule> $rules
     * @return list<string|ValidationRule>
     */
    public function before(array $rules): array
    {
        return CustomerPhone::isChecked() ? ['bail', $this, ...$rules] : $rules;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (CustomerPhone::takenBy($value, exceptId: $this->exceptAccountId) !== null) {
            $fail(translate($this->message));
        }
    }
}
