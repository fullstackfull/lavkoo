<?php

namespace App\Services\Identity;

use App\Models\Order;
use App\Models\ShippingAddress;
use App\Models\GuestUser;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The addresses and orders a guest of the mobile API may have answered.
 *
 * A guest who proves itself has everything it owns. A guest known by its number alone ({@see GuestIdentifier::isKnownByItsNumberAlone()}) has what
 * the same phone wrote during the last hours: that is what a release from before the secret needs to finish a purchase, and it is nothing to
 * whoever goes through the numbers. "The same phone" is the network the request comes from; an app of that age sends nothing better. Where the
 * number was drawn and not counted, naming it is enough during those hours: nobody goes through such numbers, and a phone that leaves its wireless
 * network in the middle of a purchase keeps the address it has just typed.
 */
#[Singleton]
final class WhatAGuestReadsBack
{
    public const HOURS = 6;

    private const TABLE = 'guest_users';

    private const NOTES = 'read_back';

    private const NOTES_OF_A_GUEST = 40;

    private const ADDRESS = 'address';

    private const ORDER = 'order';

    private bool $isKept = false;

    public function __construct(private readonly GuestIdentifier $identifiers)
    {
    }

    /** @param Builder<ShippingAddress> $query */
    public function savedAddressesOf(Builder $query, mixed $guestId): Builder
    {
        $query->where(['customer_id' => $guestId, 'is_guest' => 1]);

        return $this->isLimited($guestId) ? $query->whereIn($query->getModel()->getQualifiedKeyName(), $this->written(guestId: $guestId, kind: self::ADDRESS)) : $query;
    }

    /** An order is one of these when it was tracked with its telephone number, or was sent to an address that is. @param Builder<Order> $query */
    public function ordersOf(Builder $query, mixed $guestId): Builder
    {
        $query->where(['customer_id' => $guestId, 'is_guest' => 1]);
        if (!$this->isLimited($guestId)) {
            return $query;
        }

        $addresses = array_map(strval(...), $this->written(guestId: $guestId, kind: self::ADDRESS));

        return $query->where(fn (Builder $own): Builder => $own
            ->whereIn($own->getModel()->getQualifiedKeyName(), $this->written(guestId: $guestId, kind: self::ORDER))
            ->orWhereIn('shipping_address', $addresses)
            ->orWhereIn('billing_address', $addresses));
    }

    /** Whether the caller may use this saved address of a guest: every one but that of a guest known by its number alone, written before or elsewhere. */
    public function mayUse(ShippingAddress $address): bool
    {
        return !$address->is_guest
            || !$this->isLimited($address->customer_id)
            || in_array((int) $address->getKey(), $this->written(guestId: $address->customer_id, kind: self::ADDRESS), true);
    }

    public function rememberAddress(mixed $guestId, int $addressId): void
    {
        $this->remember(guestId: $guestId, kind: self::ADDRESS, rowId: $addressId);
    }

    /** For an order its caller has just named the telephone number of. */
    public function rememberOrder(Order $order): void
    {
        $this->remember(guestId: $order->customer_id, kind: self::ORDER, rowId: (int) $order->getKey());
    }

    /**
     * Whether a caller may say which phone this guest is told on. Whoever is known by a number alone may for a guest who has no phone yet and owns
     * nothing that would not be read back to them: the messages tell of the orders.
     */
    public function mayMoveThePhoneOf(GuestUser $guest): bool
    {
        if (!$this->isLimited($guest->id)) {
            return true;
        }
        $owns = Order::query()->where(['customer_id' => $guest->id, 'is_guest' => 1])->count();

        return blank($guest->fcm_token) && $owns === $this->ordersOf(query: Order::query(), guestId: $guest->id)->count();
    }

    private function remember(mixed $guestId, string $kind, int $rowId): void
    {
        if (!$this->isLimited($guestId)) {
            return;
        }

        DB::transaction(function () use ($guestId, $kind, $rowId): void {
            if ((int) $guestId === GuestIdentifier::PLACEHOLDER) {
                DB::table(self::TABLE)->insertOrIgnore(['id' => GuestIdentifier::PLACEHOLDER, 'created_at' => now(), 'updated_at' => now()]);
            }
            $guest = DB::table(self::TABLE)->where('id', (int) $guestId);
            $notes = self::notesIn((clone $guest)->lockForUpdate()->value(self::NOTES));
            $notes[] = [$kind, $rowId, $this->connection(), now()->getTimestamp()];
            $guest->update([self::NOTES => json_encode(array_slice($notes, -self::NOTES_OF_A_GUEST))]);
        });
    }

    /** @return list<int> */
    private function written(mixed $guestId, string $kind): array
    {
        $notes = self::notesIn(DB::table(self::TABLE)->where('id', (int) $guestId)->value(self::NOTES));
        $here = $this->connection();
        $isDrawn = $this->identifiers->isBeyondGuessing($guestId);

        return array_values(array_unique(array_map(
            static fn (array $note): int => (int) $note[1],
            array_filter($notes, static fn (array $note): bool => $note[0] === $kind && ($isDrawn || hash_equals((string) $note[2], $here))),
        )));
    }

    /** @return list<array{0: string, 1: int, 2: string, 3: int}> the notes that are not too old yet */
    private static function notesIn(?string $kept): array
    {
        $notes = json_decode((string) $kept, true);
        $since = now()->subHours(self::HOURS)->getTimestamp();

        return array_values(array_filter(
            is_array($notes) ? $notes : [],
            static fn (mixed $note): bool => is_array($note) && count($note) === 4 && $note[3] >= $since,
        ));
    }

    /** Until the column is there nobody could be told apart, and guests are answered as before. */
    private function isLimited(mixed $guestId): bool
    {
        return $this->identifiers->isKnownByItsNumberAlone($guestId) && ($this->isKept = $this->isKept || Schema::hasColumn(self::TABLE, self::NOTES));
    }

    /**
     * The network a request comes from, hashed. It is compared with itself and proves no more than that whoever asks knows it, so what a server in
     * front of the shop writes about its visitor is taken as it stands. A network and not one address, because a phone changes the last part.
     */
    private function connection(): string
    {
        $request = request();
        $named = trim((string) ($request->headers->get('CF-Connecting-IP') ?: strtok((string) $request->headers->get('X-Forwarded-For'), ',')));
        $address = filter_var($named, FILTER_VALIDATE_IP) ? $named : (string) $request->ip();
        $packed = (string) @inet_pton($address);

        return hash_hmac('sha256', substr($packed, 0, strlen($packed) === 4 ? 3 : 8), (string) config('app.key'));
    }
}
