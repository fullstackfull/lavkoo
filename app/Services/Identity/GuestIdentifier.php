<?php

namespace App\Services\Identity;

use App\Models\GuestUser;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

/**
 * The identifier a guest of the mobile API is known by (A2-07).
 *
 * `GET /api/v1/get-guest-id` inserted a row and handed back `guest_users.id`, an auto-increment counter. That number is the WHOLE of a
 * guest's identity: the app sends it back, it is written into `carts.customer_id`, `orders.customer_id` and `shipping_addresses.customer_id`
 * beside `is_guest`, and every guest route is scoped to it and to nothing else. So a guessed id -- the number before it plus one -- lists,
 * edits and deletes that guest's saved addresses, the National Address among them, and a signed-in customer who names one in a request can
 * have an order delivered to it. `docs/address/README.md` decision 9 records it as the one hole that branch could not close.
 *
 * **The identifier itself becomes the secret, and that is why no app build has to change.** It is still one integer, still the primary key,
 * still what every `customer_id` column holds; only its VALUE stops being predictable. The per-guest secret those notes propose would have
 * needed a release of both apps before it could be enforced, and the hole would have stayed open until then.
 *
 * The ceiling is 2^52 and not `PHP_INT_MAX`: a JSON number above 2^53 cannot be read back exactly by a JavaScript client, and the website's
 * own scripts read this value, so a larger id would be rounded to a DIFFERENT guest's. 52 bits is four and a half quadrillion ids against
 * the thousands a shop issues.
 *
 * The collision is CAUGHT and not checked for: a check followed by an insert is two statements with a gap, and two requests choosing the
 * same id would both pass the check. After a bounded number of attempts it throws rather than handing back an id it could not prove free --
 * `random_int` failing that often means the entropy source is broken, and a guest id nobody can prove unique is the fault this closes.
 */
final class GuestIdentifier
{
    /** Below 2^53, so a JSON number survives a JavaScript client exactly. */
    public const CEILING = 4503599627370496;

    /** The smallest id minted: 1, like the counter's, so nothing reads a guest id as absent. */
    private const FLOOR = 1;

    private const ATTEMPTS = 5;

    /** Whether a new guest is given an unguessable id, or the counter's next value as before. */
    public function isUnguessable(): bool
    {
        return (bool) config('gcc.identity.guest_id.unguessable', false);
    }

    /** Whether a guest id a caller names has to be one this shop actually issued, rather than any number. */
    public function mustBeIssued(): bool
    {
        return (bool) config('gcc.identity.guest_id.must_be_issued', false);
    }

    /**
     * Whether this is a guest identity this shop issued, which is the only thing a guest route may be scoped to.
     *
     * Two questions, and the first is not a policy: the value has to be a shape a `customer_id` column can hold. That column is a
     * `bigInteger` in `carts`, `orders` and `shipping_addresses`, so a value like `guest-1` is refused outright by a strict server
     * (MySQL 1366, a 500 to the caller) and SILENTLY TURNED INTO 0 by a lenient one -- and every caller who sends a non-numeric id then
     * shares the cart of customer 0. Digits only, no sign and no decimal point, between the floor and the ceiling this class mints
     * between: `(int)` casting would read `1e3`, ` 1 ` and `9e99` as ids, and a value above the ceiling cannot be read back exactly by a
     * JavaScript client, so it is not an id anybody could have been given.
     *
     * The second is the one the unguessable id is worth having for, and it is a setting because it changes what a caller holding an old
     * id is answered: with `gcc.identity.guest_id.must_be_issued` on, the guest has to EXIST, so a wrong guess is `Unauthorized` rather
     * than an empty cart to keep guessing from. One indexed lookup on a primary key. It ships off, like the unguessable minting it goes
     * with, so this method's answer is today's answer for every id a shop ever handed out.
     */
    public function isIssued(mixed $guestId): bool
    {
        if (!$this->isAnIdentifierShape($guestId)) {
            return false;
        }

        return !$this->mustBeIssued() || GuestUser::query()->whereKey((int) $guestId)->exists();
    }

    /**
     * The guest a caller may be read and written as, where they name one themselves: the id when the shop issued it, nobody otherwise.
     *
     * The website's shopper is its SESSION, which a caller cannot write, and a dozen of its cart, checkout and order-edit reads fall back
     * to `guest_id` in the request when the session holds none -- `session('guest_id') ?? ($request->guest_id ?? 0)`. That fallback is
     * never taken by a browser, which always has the session the storefront minted; it is taken by a request made without one, and then it
     * is the caller who says whose rows are read and, in `update_cart_qty()` and the summary's shipping writer, whose rows are written.
     *
     * So those reads ask here instead of taking the value. 0 is what they already fall back to and no guest is ever issued it (the floor is
     * 1), so a value the shop did not issue scopes the read to nobody rather than to whoever was named. What the shape check alone cannot
     * refuse is a NUMBER belonging to another guest; `must_be_issued` is what closes that, and it is one setting away in both directions.
     */
    public function idNamedByTheCaller(mixed $named): int
    {
        return $this->isIssued($named) ? (int) $named : 0;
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

    /**
     * A new guest, with the identifier this installation issues.
     *
     * @param array<string, mixed> $attributes what the caller records about the guest (its address, its push token)
     */
    public function create(array $attributes): GuestUser
    {
        if (!$this->isUnguessable()) {
            return GuestUser::create($attributes);
        }

        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            try {
                $guest = new GuestUser($attributes);
                $guest->forceFill(['id' => random_int(self::FLOOR, self::CEILING)])->save();

                return $guest;
            } catch (UniqueConstraintViolationException) {
                // Taken. Mint another rather than guess what took it.
            }
        }

        throw new RuntimeException('A guest identifier could not be minted: ' . self::ATTEMPTS . ' random ids were all taken, which means the entropy source is not random.');
    }
}
