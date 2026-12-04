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
