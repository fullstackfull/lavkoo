<?php

namespace App\Services\Identity;

use App\Models\User;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One customer's phone number as an identity: which market it belongs to, and whether an account already holds it (A2-06).
 *
 * Two different things were missing, and they are two criteria of that card.
 *
 * **A number with no country code was read as Saudi** -- `SaudiPhone::normalize()` prefixes 966 and judges it by the Kingdom's pattern.
 * For a platform serving one country that is not a guess, it is the fact; for six it is the wrong answer five times out of six, and it
 * would reject a Kuwaiti customer's own eight-digit number at the one place that decides whether they can have an account at all. A
 * number that names no country belongs to the country the REQUEST is served in, and to the DEFAULT storefront's where a request names none
 * -- the same rule every market-owning row of this platform is read by ({@see StorefrontMarketRows}), so a Saudi installation answers Saudi
 * Arabia exactly as it always has. Two shops of one country read a number alike, because the numbering plan is the country's.
 *
 * **A second account for the same number was refused only by an exact string.** `unique:users` compares what was typed, so `05XX XXX XXX`,
 * `+9665XX XXX XXX` and `00966 5X XXX XXX` were three different customers with one phone, and whichever row a later sign-in found first
 * decided which account the person got. The canonical key is the one spelling of a number -- `+` then the market's dialling code then the
 * national digits with no trunk zero -- and {@see accountHoldingTheSameNumber()} looks for an account by it.
 *
 * **The key is stored, so that it can be looked up.** `users.canonical_phone` holds it for every account that has been read (D5), written on
 * every save of a customer whatever the switch says ({@see writeBeside()}), and a number is found by it whatever it was stored with --
 * separators, leading zeros, Arabic digits. An account whose column is still empty -- the migration has run and the backfill has not, or the
 * migration has not run at all -- is looked for by the SPELLINGS its number could have been stored in, an exact `whereIn` that uses the
 * index `users.phone` has. That half has one limit, and it ends the day `gcc:identity:backfill-canonical-phone` has run: a number stored with
 * separators in it is none of the spellings.
 *
 * **An account nobody has read yet is judged in the DEFAULT storefront**, by the lookup exactly as by the backfill, because its number was
 * typed when that was the only storefront there was. So the day the backfill runs changes no answer.
 */
class CustomerPhone
{
    /** How many accounts are confirmed in PHP: a list of exact spellings of one number cannot honestly match more than a handful. */
    private const CANDIDATE_LIMIT = 50;

    /** Off as it ships: a creation path refuses a second account for a number exactly as it does today, by the string that was typed. */
    public static function isChecked(): bool
    {
        return (bool) config('gcc.identity.canonical_phone.checked');
    }

    /**
     * The market a number belongs to: the one its own country code names, and the market being served when it names none.
     *
     * A number that carries a country code no market of ours has belongs to no market of ours, and null says exactly that rather than
     * inventing one: with a plus or `00` in front of it, `+50 1234567` is another country's number and not a Saudi one that lost its code. A
     * market is only recognised by its code when the rest of the digits are a number of that market, so the digits of a Saudi number are not
     * read as a Kuwaiti one that happens to start the same way.
     */
    public static function marketOf(?string $raw, ?string $servedMarket = null): ?string
    {
        if (trim((string) $raw) === '') {
            return null;
        }

        foreach (self::marketsByLongestDiallingCode() as $market => $diallingCode) {
            if (self::namesItsOwnCountryCode($raw, $diallingCode) && MarketPhone::nationalNumberFor($market, $raw) !== null) {
                return $market;
            }
        }

        return self::isWrittenInternationally($raw) ? null : self::marketBeingServed($servedMarket);
    }

    /**
     * The one spelling of this number: `+` the market's dialling code and the national digits without a trunk zero.
     *
     * Null when no market can judge it -- a number of a country the platform has no numbering plan for, one that is not a mobile number of
     * its own market, or one that holds a digit no reader here knows. A caller that gets null falls back to what it did before, because a
     * key nobody can compute must not become a refusal.
     */
    public static function canonical(?string $raw, ?string $servedMarket = null): ?string
    {
        $number = self::numberOf($raw, $servedMarket);

        return $number === null ? null : '+' . $number['dialling_code'] . $number['national'];
    }

    /**
     * What is stored beside a phone number, or nothing at all while the column is not there yet.
     *
     * An empty column means "nobody has read this number", and that is what a number no market can judge is given as well.
     *
     * @return array<string, ?string>
     */
    public static function columnBeside(mixed $phone, ?string $servedMarket = null): array
    {
        if (!app(CustomerColumns::class)->has(CustomerColumns::CANONICAL_PHONE)) {
            return [];
        }

        return [CustomerColumns::CANONICAL_PHONE => is_scalar($phone) ? self::canonical((string) $phone, $servedMarket) : null];
    }

    /**
     * Writes the canonical number beside the phone of a customer who is about to be saved, whatever the switch says.
     *
     * A number that is being typed now belongs to the storefront it is typed in. One that is only saved again with the rest of the row is
     * left as it was read: judged anew on every save, a number with no country code would follow its customer from the Saudi storefront to
     * the Emirati one and become another number. If nobody has read it yet it is read as the backfill would read it.
     *
     * The stored attribute is read and not the accessor, which masks a number on a demo panel.
     */
    public static function writeBeside(User $customer): void
    {
        $stored = $customer->getAttributes();

        if ($customer->isDirty('phone')) {
            $customer->forceFill(self::columnBeside(phone: $stored['phone']));

            return;
        }

        $nobodyHasReadIt = array_key_exists(CustomerColumns::CANONICAL_PHONE, $stored) && $stored[CustomerColumns::CANONICAL_PHONE] === null;

        if ($nobodyHasReadIt && isset($stored['phone'])) {
            $customer->forceFill(self::columnBeside(phone: $stored['phone'], servedMarket: self::marketOfTheAccountsNobodyHasRead()));
        }
    }

    /**
     * The account a path has to stop for before it gives somebody this number, or null when nobody else holds it. Always null while the
     * switch is off, so a path asks this beside the comparison it already makes and answers what it answers today.
     *
     * The string is compared as well as the number: a sign-in still looks an account up by what was typed, so two accounts may not hold the
     * same string either, whatever countries it was typed in; and it is all that can be compared of a number no market can judge.
     *
     * `$exceptId` is the account the number is being written to. One that holds the number already claims nothing by keeping it, even where
     * another account holds it too: those pairs are merged by hand, and neither of the two is kept out of its own profile until then.
     */
    public static function takenBy(mixed $raw, int|string|null $exceptId = null): ?int
    {
        $number = is_scalar($raw) ? trim((string) $raw) : '';

        if (!self::isChecked() || $number === '' || ($exceptId !== null && self::isAlreadyHeldBy(accountId: $exceptId, number: $number))) {
            return null;
        }

        return app(self::class)->accountHoldingTheSameNumber(raw: $number, exceptId: $exceptId)
            ?? self::accountsWhere(column: 'phone', values: [$number], exceptId: $exceptId)->keys()->first();
    }

    /**
     * The id of an account that already holds this number in any spelling, or null when none does.
     *
     * Where several accounts share one number -- the live duplicates nobody has merged yet -- it is the one stored in the very spelling that
     * was typed, which is the account today's string comparison answers, and the oldest one otherwise. A caller that has already turned what
     * was typed into the number names that spelling in `$typedAs`.
     *
     * `$exceptId` is the account being edited, which holds its own number and is not a duplicate of itself.
     */
    public function accountHoldingTheSameNumber(
        ?string $raw,
        ?string $servedMarket = null,
        int|string|null $exceptId = null,
        ?string $typedAs = null,
    ): ?int {
        $canonical = self::canonical($raw, $servedMarket);

        if ($canonical === null) {
            return null;
        }

        $columnIsThere = app(CustomerColumns::class)->has(CustomerColumns::CANONICAL_PHONE);
        $holders = $columnIsThere
            ? self::accountsWhere(column: CustomerColumns::CANONICAL_PHONE, values: [$canonical], exceptId: $exceptId)
            : collect();

        if ($holders->isEmpty()) {
            $holders = self::accountsWhere(
                column: 'phone',
                values: self::spellingsOf($raw, $servedMarket),
                exceptId: $exceptId,
                onlyThoseNobodyHasRead: $columnIsThere,
            )->filter(static fn (?string $stored): bool => self::isTheSameNumber(stored: (string) $stored, raw: (string) $raw, canonical: $canonical));
        }

        $holder = $holders->search($typedAs ?? (string) $raw, strict: true);
        $holder = $holder === false ? $holders->keys()->first() : $holder;

        return $holder === null ? null : (int) $holder;
    }

    /**
     * Every spelling of this number a row could have been written in: the national form with and without a trunk zero, and the
     * international form with `+`, `00`, the bare code, and each of those followed by a trunk zero.
     *
     * @return list<string>
     */
    public static function spellingsOf(?string $raw, ?string $servedMarket = null): array
    {
        $number = self::numberOf($raw, $servedMarket);

        if ($number === null) {
            return [];
        }

        ['dialling_code' => $diallingCode, 'national' => $bare] = $number;
        $spellings = [$bare, '0' . $bare];

        foreach (['+' . $diallingCode, '00' . $diallingCode, $diallingCode] as $prefix) {
            $spellings[] = $prefix . $bare;
            $spellings[] = $prefix . '0' . $bare;
        }

        return array_values(array_unique($spellings));
    }

    /**
     * The canonical number of the account stored under this very string, for a string that is not a number in the storefront being served and
     * may be one in the storefront the account was opened in. Null when there is no such account, or nobody has read its number.
     */
    public static function canonicalOfTheAccountStoredAs(string $stored): ?string
    {
        if (!app(CustomerColumns::class)->has(CustomerColumns::CANONICAL_PHONE)) {
            return null;
        }

        return DB::table(CustomerColumns::TABLE)
            ->where('phone', $stored)
            ->whereNotNull(CustomerColumns::CANONICAL_PHONE)
            ->orderBy('id')
            ->value(CustomerColumns::CANONICAL_PHONE);
    }

    /** The one spelling of the number a row of `users` holds: as it was read when it was typed, or as the backfill would read it. */
    public static function canonicalOfAccount(object $account): ?string
    {
        return $account->{CustomerColumns::CANONICAL_PHONE}
            ?? self::canonical(isset($account->phone) ? (string) $account->phone : null, self::marketOfTheAccountsNobodyHasRead());
    }

    private static function isAlreadyHeldBy(int|string $accountId, string $number): bool
    {
        $account = User::query()->find($accountId)?->getAttributes() ?? [];
        $stored = (string) ($account['phone'] ?? '');
        $read = self::canonicalOfAccount((object) $account);

        return $stored === $number || ($read !== null && $read === self::canonical($number));
    }

    /** @return array{dialling_code: string, national: string}|null the number's own two halves, or null when no market can judge it */
    private static function numberOf(?string $raw, ?string $servedMarket): ?array
    {
        $market = self::holdsADigitNobodyReads((string) $raw) ? null : self::marketOf($raw, $servedMarket);

        if ($market === null) {
            return null;
        }

        $national = MarketPhone::nationalNumberFor($market, $raw);
        $diallingCode = MarketPhone::diallingCodeOf($market);

        return $national === null || $diallingCode === null ? null : ['dialling_code' => $diallingCode, 'national' => ltrim($national, '0')];
    }

    /**
     * The phones of the accounts whose column holds one of these values, by account id and the oldest account first.
     *
     * @param list<string> $values
     * @return Collection<int, ?string>
     */
    private static function accountsWhere(string $column, array $values, int|string|null $exceptId, bool $onlyThoseNobodyHasRead = false): Collection
    {
        return DB::table(CustomerColumns::TABLE)
            ->whereIn($column, $values)
            ->when($onlyThoseNobodyHasRead, static fn ($query) => $query->whereNull(CustomerColumns::CANONICAL_PHONE))
            ->when($exceptId !== null, static fn ($query) => $query->where('id', '!=', $exceptId))
            ->orderBy('id')
            ->limit(self::CANDIDATE_LIMIT)
            ->pluck('phone', 'id');
    }

    /**
     * Whether an account nobody has read yet holds this number. It is judged in the default storefront, as the backfill will judge it; a
     * number that storefront cannot read is compared as the string it is, which is how it is compared today.
     */
    private static function isTheSameNumber(string $stored, string $raw, string $canonical): bool
    {
        $read = self::canonical($stored, self::marketOfTheAccountsNobodyHasRead());

        return $read === null ? $stored === $raw : $read === $canonical;
    }

    /** Whether the raw number itself names this dialling code, so a market is only tried on a number that says it belongs to it. */
    private static function namesItsOwnCountryCode(string $raw, string $diallingCode): bool
    {
        $digits = MarketPhone::asciiDigits($raw);
        $digits = str_starts_with($digits, '00') ? substr($digits, 2) : $digits;

        return str_starts_with($digits, $diallingCode);
    }

    /** Whether the number says it starts with a country code: a plus before its first digit, or `00`. */
    private static function isWrittenInternationally(string $raw): bool
    {
        return preg_match('/^[^\p{Nd}]*[+\x{FF0B}]/u', $raw) === 1 || str_starts_with(MarketPhone::asciiDigits($raw), '00');
    }

    /**
     * Whether the spelling holds a digit of a script that is not converted (Bengali, Devanagari, Thai...). Leaving it out would leave a
     * shorter number, which is somebody else's.
     */
    private static function holdsADigitNobodyReads(string $raw): bool
    {
        return preg_match('/(?![0-9\x{0660}-\x{0669}\x{06F0}-\x{06F9}\x{FF10}-\x{FF19}])\p{Nd}/u', $raw) === 1;
    }

    /**
     * The markets of the configured phone table, longest dialling code first, so a longer code is never shadowed by a shorter one it
     * begins with.
     *
     * @return array<string, string>
     */
    private static function marketsByLongestDiallingCode(): array
    {
        $codes = [];
        foreach (array_keys((array) config('gcc.storefronts.phone', [])) as $market) {
            $code = MarketPhone::diallingCodeOf((string) $market);

            if ($code !== null) {
                $codes[(string) $market] = $code;
            }
        }
        uasort($codes, static fn (string $first, string $second): int => strlen($second) <=> strlen($first));

        return $codes;
    }

    /** The country a number with no country code is attached to: the one the storefront being served stands in, or the default storefront's. */
    private static function marketBeingServed(?string $servedMarket): string
    {
        $named = StorefrontCountry::of((string) ($servedMarket ?? StorefrontCatalog::country()));

        return $named === '' ? app(StorefrontMarketRows::class)->defaultCountry() : $named;
    }

    /** The storefront an account's number was typed in when nothing recorded which: the default one. */
    private static function marketOfTheAccountsNobodyHasRead(): string
    {
        return app(StorefrontMarketRows::class)->defaultCountry();
    }
}
