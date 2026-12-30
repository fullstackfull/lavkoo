<?php

namespace App\Services\Identity;

use App\Services\Platform\Policy;
use Illuminate\Support\Facades\Cache;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * The sign-in a seller, an employee of a shop or a rider holds in their app: one token on their own row (`auth_token`).
 *
 * The row keeps its digest and the day it was last used, and a sign-in nobody used for {@see DAYS_UNUSED} is over. A token that was kept as it was
 * given is good once more and is a digest from then on, so nobody is signed out by the change. Until the migration that adds {@see USED_AT} has run,
 * a row is read and written as before.
 */
#[Scoped]
final class SignInOfAnApp
{
    /** The owner's rule: after how many days without a request a sign-in is over. The customers' sign-ins are held to it too. */
    public const DAYS_UNUSED = 'days_a_sign_in_of_an_app_lasts_without_being_used';

    public const USED_AT = 'auth_token_used_at';

    private const TOKEN = 'auth_token';

    private const DIGEST = 'sha256:';

    /** @var list<array{Model, string}> who was asked about in this request, and with which token */
    private array $used = [];

    public function __construct(private readonly Policy $policy)
    {
    }

    /** Signs this person in, which ends the sign-in they had, and answers the token: the only time it can be read. */
    public function begin(Model $person): string
    {
        $token = Str::random(50);
        $this->write(person: $person, values: self::keepsDigests($person)
            ? [self::TOKEN => self::digestOf($token), self::USED_AT => now()]
            : [self::TOKEN => $token]);
        Cache::put(self::keyOf($person), self::digestOf($token), now()->addMinutes(ProofBeforeAWeightyChange::MINUTES_A_SIGN_IN_COUNTS));

        return $token;
    }

    /** Whether the sign-in this person holds was given to them a moment ago. */
    public function hasJustBegun(Model $person): bool
    {
        $kept = (string) $person->getAttribute(self::TOKEN);
        $given = Cache::get(self::keyOf($person));

        return $kept !== '' && is_string($given) && hash_equals($given, self::isADigest($kept) ? $kept : self::digestOf($kept));
    }

    private static function keyOf(Model $person): string
    {
        return 'signed_in_a_moment_ago|' . $person->getTable() . '|' . $person->getKey();
    }

    /** Whoever holds this token among the people asked about, or nobody. */
    public function holderOf(Builder $people, #[SensitiveParameter] string $token): ?Model
    {
        return $this->holderAmong($token, static fn (string $kept): Builder => (clone $people)->where([self::TOKEN => $kept]));
    }

    /** @param Closure(string): ?Builder ...$people who holds what a row keeps, asked one after the other: first for the token as it was given, then for its digest */
    public function holderAmong(#[SensitiveParameter] string $token, Closure ...$people): ?Model
    {
        // What the row keeps of a token is not a token, so a digest is never looked up as it stands.
        $person = $token === '' || self::isADigest($token) ? null : self::firstOf($people, kept: $token);
        $person ??= $token === '' ? null : self::firstOf($people, kept: self::digestOf($token));

        if ($person === null || !self::keepsDigests($person)) {
            return $person;
        }

        if (!$this->isHeldBy($person)) {
            return null;
        }

        $this->used[] = [$person, $token];

        return $person;
    }

    /** Writes down that the sign-ins this request came with are in use. For the middleware that let the request in: whoever only reads writes nothing. */
    public function noteTheUse(): void
    {
        foreach ($this->used as [$person, $token]) {
            $values = array_filter([
                self::TOKEN => $person->getAttribute(self::TOKEN) === $token ? self::digestOf($token) : null,
                self::USED_AT => self::isToBeStamped($person->getAttribute(self::USED_AT)) ? now() : null,
            ]);
            $values === [] ?: $this->write(person: $person, values: $values);
        }
        $this->used = [];
    }

    /** Whether this person is signed in to their app now. */
    public function isHeldBy(Model $person): bool
    {
        $usedAt = $person->getAttribute(self::USED_AT);

        return !empty($person->getAttribute(self::TOKEN))
            && ($usedAt === null || !self::isOver(lastUsed: CarbonImmutable::parse($usedAt), days: $this->policy->int(self::DAYS_UNUSED)));
    }

    /** What the row keeps of a token, for the migration that turns the ones that are there into digests. */
    public static function digestOf(#[SensitiveParameter] string $token): string
    {
        return self::DIGEST . hash('sha256', $token);
    }

    public static function isADigest(?string $kept): bool
    {
        return $kept !== null && str_starts_with($kept, self::DIGEST);
    }

    public static function isOver(CarbonImmutable $lastUsed, int $days): bool
    {
        return $lastUsed->lt(now()->subDays($days));
    }

    /** Once a day is enough to tell a sign-in that is used from one that is not, and spares the row a write for every request. */
    public static function isToBeStamped(mixed $usedAt): bool
    {
        return $usedAt === null || CarbonImmutable::parse($usedAt)->lt(now()->subDay());
    }

    /** @param array<Closure(string): ?Builder> $people */
    private static function firstOf(array $people, #[SensitiveParameter] string $kept): ?Model
    {
        foreach ($people as $asked) {
            $person = $asked($kept)?->first();
            if ($person !== null) {
                return $person;
            }
        }

        return null;
    }

    private static function keepsDigests(Model $person): bool
    {
        return array_key_exists(self::USED_AT, $person->getAttributes());
    }

    /** Past the model on purpose: being signed in is no change of the person's account. */
    private function write(Model $person, array $values): void
    {
        $person->newQueryWithoutScopes()->toBase()->where($person->getKeyName(), $person->getKey())->update($values);
        $person->setRawAttributes(array_merge($person->getAttributes(), $values), true);
    }
}
