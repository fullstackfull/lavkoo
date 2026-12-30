<?php

namespace App\Services\Identity;

use App\Jobs\TellTheFormerAddress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Before the password of a customer is replaced, or the e-mail address or the number their account is reached by, whoever asks proves that they are the
 * customer: with the present password, or by having signed in a moment ago. The second one is the way of an account whose password nobody knows
 * ({@see PasswordOfAProviderAccount}) and of a release of the app that has no field for the first. An open session alone is no proof. A seller who
 * replaces the password of the shop proves the same.
 */
final readonly class ProofBeforeAWeightyChange
{
    /** The field of the account page and of the app: the password the customer has now. */
    public const FIELD = 'current_password';

    public const MINUTES_A_SIGN_IN_COUNTS = 15;

    private const WRONG_PASSWORDS = 5;

    public function __construct(private PasswordBehindASession $sessions, private SignInOfAnApp $signIns)
    {
    }

    public function isMissing(Model $customer, Request $request): bool
    {
        return $this->isWeighty(customer: $customer, request: $request) && !$this->hasJustSignedIn(request: $request) && !$this->isGiven(person: $customer, request: $request);
    }

    /** For a request that replaces the password of this seller. */
    public function isMissingForSeller(Model $seller, Request $request): bool
    {
        $hasJustSignedIn = $request->is('api/*')
            ? $this->signIns->hasJustBegun(person: $seller)
            : self::isAMomentAgo($this->sessions->signedInAt(guard: 'seller'));

        return !$hasJustSignedIn && !$this->isGiven(person: $seller, request: $request);
    }

    /** Tells the address the account was reached by until now, so that a change its owner did not make is seen by them. The change is made already: a letter that cannot be sent is reported and spoils nothing. */
    public function tellTheFormerAddress(?string $former, ?string $new): void
    {
        if (blank($former) || self::isTheSame($former, $new)) {
            return;
        }

        rescue(static function () use ($former): void {
            TellTheFormerAddress::dispatch(
                $former,
                translate('the_email_address_of_your_account_was_changed'),
                translate('this_address_no_longer_belongs_to_your_account_if_it_was_not_you_choose_a_new_password_and_write_to_us_at_once'),
            );
        });
    }

    /** What whoever is refused is told: after too many wrong passwords the right one is not looked at either, so they are told to wait and for how long. */
    public function refusalFor(Model $person): string
    {
        $tries = self::triesOf($person);

        return !RateLimiter::tooManyAttempts($tries, self::WRONG_PASSWORDS)
            ? self::sentence()
            : strtr(translate('too_many_wrong_passwords_wait_:minutes_minutes_and_try_again'), [':minutes' => (string) max(1, (int) ceil(RateLimiter::availableIn($tries) / 60))]);
    }

    /**
     * The refusal in the shape every release of the apps reads: a sentence, and a list that names the field.
     *
     * @return array{message: string, errors: list<array{error_code: string, message: string}>}
     */
    public function answerFor(Model $person): array
    {
        $sentence = $this->refusalFor(person: $person);

        return ['message' => $sentence, 'errors' => [['error_code' => self::FIELD, 'message' => $sentence]]];
    }

    public static function sentence(): string
    {
        return strtr(translate('write_your_present_password_too_or_sign_in_again_and_change_it_within_:minutes_minutes'), [':minutes' => (string) self::MINUTES_A_SIGN_IN_COUNTS]);
    }

    /** A first address and a first number are weighty like another one, because an account is opened by either. */
    private function isWeighty(Model $customer, Request $request): bool
    {
        return filled($request['password'])
            || (filled($request['email']) && !self::isTheSame($customer['email'], $request['email']))
            || (blank($request['email']) && filled($customer['email']))
            || (!$customer['is_phone_verified'] && !self::isTheSameNumber($customer['phone'], $request['phone']));
    }

    private function hasJustSignedIn(Request $request): bool
    {
        return self::isAMomentAgo($request->is('api/*') ? $request->user()?->token()?->created_at : $this->sessions->signedInAt(guard: 'customer'));
    }

    private static function isAMomentAgo(mixed $since): bool
    {
        return $since !== null && Carbon::parse($since)->gt(now()->subMinutes(self::MINUTES_A_SIGN_IN_COUNTS));
    }

    private function isGiven(Model $person, Request $request): bool
    {
        $typed = $request[self::FIELD];
        $tries = self::triesOf($person);
        if (!is_string($typed) || $typed === '' || RateLimiter::tooManyAttempts($tries, self::WRONG_PASSWORDS)) {
            return false;
        }

        if (Hash::check($typed, (string) $person['password'])) {
            RateLimiter::clear($tries);

            return true;
        }
        RateLimiter::hit($tries, self::MINUTES_A_SIGN_IN_COUNTS * 60);

        return false;
    }

    private static function triesOf(Model $person): string
    {
        return 'present-password|' . $person->getTable() . '|' . $person->getKey();
    }

    /** However it is written: an app sends with a plus, or with blanks, what the account page sends without. */
    private static function isTheSameNumber(?string $one, ?string $other): bool
    {
        $number = CustomerPhone::canonical($one);

        return self::isTheSame($one, $other) || ($number !== null && $number === CustomerPhone::canonical($other));
    }

    private static function isTheSame(?string $one, ?string $other): bool
    {
        return mb_strtolower(trim((string) $one)) === mb_strtolower(trim((string) $other));
    }
}
