<?php

namespace App\Services\Identity;

use App\Models\GuestUser;
use App\Services\Platform\Policy;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use SensitiveParameter;

/**
 * The identifier a guest of the mobile API is known by, and the secret that proves a caller is that guest (A2-07).
 *
 * A guest has no password and no token. Everything it owns is scoped by one integer, `guest_users.id`, which `GET /api/v1/get-guest-id` hands
 * to the app and the app sends back, and which is written into `carts.customer_id`, `orders.customer_id` and `shipping_addresses.customer_id`
 * beside `is_guest`. So the rule this class holds is that a guest's order, cart and address are reached neither by GUESSING that id nor by
 * KNOWING it (`docs/address/README.md` decision 9).
 *
 * **How far a guest is protected is the owner's, on the page of operating rules** ({@see THE_RULE}), and it ships on. The first half is
 * that the identifier cannot be GUESSED, which no app build has to change for: it is still one integer, still the primary key, still what
 * every `customer_id` column holds; only its VALUE stops being predictable (`unguessable`), and an installation can add that a value
 * nobody was given is nobody (`must_be_issued`). The second is that KNOWING it is not enough: a guest can hold a
 * SECRET beside its id, which an app asks for with the id and sends back in one header, and `proof` says whom the shop asks for it. The
 * customer app is the only one with guests, so it is the only one that needs a release. The question does not wait for that release to reach
 * everybody: it can be asked of the guests who hold a secret while older builds are in use, because those builds never hold one.
 *
 * The number stays a number on purpose. A signed or encrypted identifier would carry its own proof, and it fits neither the `bigInteger` of
 * every `customer_id` column nor the integer every app build reads.
 *
 * The ceiling is fifteen digits, which is what `orders.customer_id` and `shipping_addresses.customer_id` hold: they are `varchar(15)`, and a
 * longer id could be given a cart and never an order. It is below 2^53 too, above which a JavaScript client reads a JSON number as a
 * DIFFERENT guest's. That is a quadrillion ids against the thousands a shop issues.
 *
 * The collision is CAUGHT and not checked for: a check followed by an insert is two statements with a gap, and two requests choosing the
 * same id would both pass the check. After a bounded number of attempts it throws rather than handing back an id it could not prove free --
 * `random_int` failing that often means the entropy source is broken, and a guest id nobody can prove unique is the fault this closes.
 */
#[Singleton]
final class GuestIdentifier
{
    /** The proof is asked of nobody: every id works as it did before guests were protected. */
    public const NOT_ASKED = 'not_asked';

    /** A guest who was given a secret is reached only with it, a guest without one as before. */
    public const ASKED_OF_GUESTS_WHO_HOLD_ONE = 'asked_of_guests_who_hold_one';

    /** An id without its secret is nobody. */
    public const ASKED_OF_EVERY_GUEST = 'asked_of_every_guest';

    /**
     * The shipped reading. A guest who was given a secret is reached only with it. One without, whom an older build knows by a number alone, still
     * fills a basket and buys, and reads back only what that very phone has just written ({@see WhatAGuestReadsBack}).
     */
    public const A_NUMBER_ALONE_OPENS_LITTLE = 'a_number_alone_opens_little';

    /** The rule of the owner that closes the shop to a guest who proves nothing, once the old releases of the app are out of use. */
    public const THE_RULE = 'guests_on_an_old_release_of_the_app_may_buy';

    /** The one header an app sends the secret of its guest back in. */
    public const HEADER_OF_THE_PROOF = 'X-Guest-Secret';

    /** The longest number every `customer_id` column holds, and one a JavaScript client reads exactly. */
    public const CEILING = 999999999999999;

    /** No counter has come this far, so an id from here on was drawn. */
    private const BEYOND_ANY_COUNTER = 1000000000000;

    /** The smallest id minted: 1, like the counter's, so nothing reads a guest id as absent. */
    private const FLOOR = 1;

    /** The id older app builds send where a route asks for a guest and they mean nobody in particular. */
    public const PLACEHOLDER = 1;

    private const ATTEMPTS = 5;

    private const SECRET_BYTES = 32;

    /** Learnt once and never unlearnt, so a process that outlives the migration notices the column the first time it is asked after it. */
    private bool $keepsSecrets = false;

    /** Whether a new guest is given an unguessable id, or the counter's next value as before. */
    public function isUnguessable(): bool
    {
        return (bool) config('gcc.identity.guest_id.unguessable', false)
            || in_array($this->reading(), [self::A_NUMBER_ALONE_OPENS_LITTLE, self::ASKED_OF_EVERY_GUEST], true);
    }

    /** Whether a guest id a caller names has to be one this shop actually issued, rather than any number. */
    public function mustBeIssued(): bool
    {
        return (bool) config('gcc.identity.guest_id.must_be_issued', false);
    }

    /** Whom the shop asks to prove that they are the guest they name. Nobody, until there is a column that could hold the answer. */
    public function proofAsked(): string
    {
        $reading = $this->reading();

        return $reading !== self::NOT_ASKED && $this->keepsSecrets() ? $reading : self::NOT_ASKED;
    }

    /** What stands until the owner decides: an old release may buy, unless the installation asks every guest in its environment. */
    public static function anOldReleaseMayBuyUntilTheOwnerDecides(): bool
    {
        return config('gcc.identity.guest_id.proof') !== self::ASKED_OF_EVERY_GUEST;
    }

    /** Whether nothing but its number says who this guest is, so that what it wrote before is not to be read back to whoever names that number. */
    public function isKnownByItsNumberAlone(mixed $guestId): bool
    {
        return $this->proofAsked() === self::A_NUMBER_ALONE_OPENS_LITTLE
            && !$this->isTheSessionsOwn((string) $guestId)
            && ($this->isAnIdentifierShape($guestId) ? $this->guestIssued((int) $guestId)?->secret_hash : null) === null;
    }

    /** Whether nobody arrives at this id by counting, so that naming it says more than naming a low number does. */
    public function isBeyondGuessing(mixed $guestId): bool
    {
        return $this->isUnguessable() && $this->isAnIdentifierShape($guestId) && (int) $guestId >= self::BEYOND_ANY_COUNTER;
    }

    /** The reading that stands, whether or not there is a column for a secret yet. */
    private function reading(): string
    {
        if (!app(Policy::class)->get(self::THE_RULE)) {
            return self::ASKED_OF_EVERY_GUEST;
        }

        $named = config('gcc.identity.guest_id.proof');

        return in_array($named, [self::ASKED_OF_GUESTS_WHO_HOLD_ONE, self::NOT_ASKED], true) ? $named : self::A_NUMBER_ALONE_OPENS_LITTLE;
    }

    /**
     * Whether this is a guest identity this shop issued, which is the only thing a guest route may be scoped to.
     *
     * Two questions, and the first is not a policy: the value has to be a shape a `customer_id` column can hold. That column is a
     * `bigInteger` in `carts` and a `varchar(15)` in `orders` and `shipping_addresses`, so a value like `guest-1` is refused outright by a strict server
     * (MySQL 1366, a 500 to the caller) and SILENTLY TURNED INTO 0 by a lenient one -- and every caller who sends a non-numeric id then
     * shares the cart of customer 0. Digits only, no sign and no decimal point, between the floor and the ceiling this class mints
     * between: `(int)` casting would read `1e3`, ` 1 ` and `9e99` as ids, and a value above the ceiling fits no
     * order. An installation that drew longer ones answers those guests like nobody, and the app then asks for a new id by itself.
     *
     * The second is the one the unguessable id is worth having for, and it is a setting because it changes what a caller holding an old
     * id is answered: with `gcc.identity.guest_id.must_be_issued` on, the guest has to EXIST, so a wrong guess is `Unauthorized` rather
     * than an empty cart to keep guessing from. One indexed lookup on a primary key. {@see PLACEHOLDER} passes whether or not the shop has
     * such a guest: older builds name that id with their calls for the catalogue, and the shop would close to them.
     *
     * It says nothing about WHO is asking: that is {@see belongsToTheCaller}, which every door asks instead.
     */
    public function isIssued(mixed $guestId): bool
    {
        if (!$this->isAnIdentifierShape($guestId)) {
            return false;
        }

        return !$this->mustBeIssued() || (int) $guestId === self::PLACEHOLDER || $this->guestIssued((int) $guestId) !== null;
    }

    /**
     * Whether the caller of this request may be read and written as this guest. The one question every door asks of an id a caller names,
     * whatever the parameter that carries it is called.
     *
     * The shop has to have issued the id, and the caller has to hold it in one of two ways. The website's visitor IS its session, which a
     * caller cannot write, so the guest of the session is never asked for a secret -- a payment that settles without a browser included,
     * because the settlement pins its guest into the session. Everybody else proves it with the secret, where the setting asks for one.
     */
    public function belongsToTheCaller(mixed $guestId): bool
    {
        return $this->isIssued($guestId) && ($this->isTheSessionsOwn($guestId) || $this->isProvenBySecret((int) $guestId));
    }

    /**
     * The guest a caller may be read and written as, where they name one themselves: the id when it is theirs, nobody otherwise.
     *
     * The website's shopper is its SESSION, which a caller cannot write, and a dozen of its cart, checkout and order-edit reads fall back
     * to `guest_id` in the request when the session holds none -- `session('guest_id') ?? ($request->guest_id ?? 0)`. That fallback is
     * never taken by a browser, which always has the session the storefront minted; it is taken by a request made without one, and then it
     * is the caller who says whose rows are read and, in `update_cart_qty()` and the summary's shipping writer, whose rows are written.
     *
     * So those reads ask here instead of taking the value. 0 is what they already fall back to and no guest is ever issued it (the floor is
     * 1), so a value that is not the caller's scopes the read to nobody rather than to whoever was named. The shape alone cannot refuse a
     * NUMBER belonging to another guest: `must_be_issued` refuses one nobody holds and `proof` one somebody else does.
     */
    public function idNamedByTheCaller(mixed $named): int
    {
        return $this->belongsToTheCaller($named) ? (int) $named : 0;
    }

    /**
     * Takes a guest the caller cannot prove out of the request, so that everything after it is answered as though nobody had been named.
     *
     * For a caller who is somebody already: a signed-in customer, whose builds send a `guest_id` with nearly every request, and the shopper
     * of the website, whose payment form carries ids beside its session. Refusing the request would refuse them their own cart over a
     * parameter they do not know they send. Nothing is taken out while the proof is asked of nobody.
     *
     * Both places input is read from are cleared: `$request[...]` falls back to the query string when the body does not hold the name.
     */
    public function forgetAGuestTheCallerCannotProve(Request $request, string $namedIn = 'guest_id'): void
    {
        if ($this->proofAsked() === self::NOT_ASKED || $this->belongsToTheCaller($request[$namedIn])) {
            return;
        }

        $request->offsetUnset($namedIn);
        $request->query->remove($namedIn);
    }

    /**
     * A secret for a guest that is about to be created, to be told once to whoever asked and to nobody again.
     *
     * Null while there is no column to keep its hash in: a guest told a secret the shop did not record could never prove itself with it.
     */
    public function newSecret(): ?string
    {
        return $this->keepsSecrets() ? bin2hex(random_bytes(self::SECRET_BYTES)) : null;
    }

    /**
     * A new guest, with the identifier this installation issues.
     *
     * A guest who holds a secret is never given {@see PLACEHOLDER}: older builds send that id where they mean nobody in particular, and
     * those calls would be refused for want of a secret they know nothing about. The row the counter gave it stays behind, holding none.
     *
     * @param array<string, mixed> $attributes what the caller records about the guest (its address, its push token)
     * @param string|null $secret what {@see newSecret} answered, for a guest who is to hold one; only its hash is kept
     */
    public function create(array $attributes, #[SensitiveParameter] ?string $secret = null): GuestUser
    {
        $guest = new GuestUser($attributes);

        if ($secret !== null) {
            $guest->forceFill(['secret_hash' => self::hashOf($secret)]);
        }

        $this->isUnguessable() ? $this->saveUnderARandomId($guest) : $guest->save();

        if ($secret !== null && $guest->id === self::PLACEHOLDER) {
            $guest->forceFill(['secret_hash' => null])->save();

            return $this->create(attributes: $attributes, secret: $secret);
        }

        return $guest;
    }

    /**
     * The guest a visitor of the website becomes, kept in their session and proven by it.
     *
     * Its id opens nothing anywhere else: while the proof is asked of anybody, the guest holds a secret that nobody is told.
     *
     * @param array<string, mixed> $attributes
     */
    public function createForASession(array $attributes): GuestUser
    {
        return $this->create(attributes: $attributes, secret: $this->proofAsked() === self::NOT_ASKED ? null : $this->newSecret());
    }

    /** Whether the value is a whole number in the range this class mints in, written the one way such a number is written. */
    private function isAnIdentifierShape(mixed $guestId): bool
    {
        if (!is_int($guestId) && (!is_string($guestId) || preg_match('/^\d+$/', $guestId) !== 1)) {
            return false;
        }

        $id = (int) $guestId;

        return (string) $id === (string) $guestId && $id >= self::FLOOR && $id <= self::CEILING;
    }

    /** Whether this is the guest the shop put into the session this request came with. */
    private function isTheSessionsOwn(int|string $guestId): bool
    {
        return (string) $guestId !== '' && (string) session('guest_id') === (string) $guestId;
    }

    /** Whether the request carries this guest's secret, or is not asked for one. */
    private function isProvenBySecret(int $guestId): bool
    {
        $asked = $this->proofAsked();

        if ($asked === self::NOT_ASKED) {
            return true;
        }

        $hash = $this->guestIssued($guestId)?->secret_hash;

        if ($hash === null) {
            return $asked !== self::ASKED_OF_EVERY_GUEST;
        }

        return hash_equals($hash, self::hashOf((string) request()->header(self::HEADER_OF_THE_PROOF)));
    }

    /** The guest who was given this identifier, read once for the request being served: a cart asks whose it is for every line it holds. */
    private function guestIssued(int $guestId): ?GuestUser
    {
        $read = request()->attributes->get(self::class, []);

        if (!array_key_exists($guestId, $read)) {
            $read[$guestId] = GuestUser::query()->find($guestId);
            request()->attributes->set(self::class, $read);
        }

        return $read[$guestId];
    }

    private function keepsSecrets(): bool
    {
        return $this->keepsSecrets = $this->keepsSecrets || Schema::hasColumn('guest_users', 'secret_hash');
    }

    private static function hashOf(#[SensitiveParameter] string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** Saves the guest under a random identifier that no other guest holds. */
    private function saveUnderARandomId(GuestUser $guest): void
    {
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            try {
                $guest->forceFill(['id' => random_int(self::FLOOR, self::CEILING)])->save();

                return;
            } catch (UniqueConstraintViolationException) {
                // Taken. Mint another rather than guess what took it.
            }
        }

        throw new RuntimeException('A guest identifier could not be minted: ' . self::ATTEMPTS . ' random ids were all taken, which means the entropy source is not random.');
    }
}
