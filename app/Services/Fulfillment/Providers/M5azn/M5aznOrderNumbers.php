<?php

namespace App\Services\Fulfillment\Providers\M5azn;

use App\Models\M5aznOrderNumber;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The one number M5AZN knows a parcel by. Its interface has a single numeric reference and does not say what it does with one it has seen before,
 * so two parcels of one account are never sent under the same.
 *
 * The first parcel of an order has the order's own number, as every parcel always had. A later one has a number made of it, and where that is
 * taken, the next. A number is taken before the request leaves and kept for good: a second attempt, and the search for an answer that never
 * came, use the same one.
 *
 * Two installations that share one account count their orders from the same beginning, which nothing here can see. A person sets one of them
 * further on with `order_number_offset`.
 */
class M5aznOrderNumbers
{
    private const PARCELS_OF_AN_ORDER = 100;

    /** A further account always keeps them. The account that stood before sends the order's number until somebody switches this on. */
    public const SWITCH = 'lasting_order_numbers';

    public const OFFSET = 'order_number_offset';

    public static function areKeptFor(ProviderConfig $account): bool
    {
        return $account->isFurther() || $account->bool(self::SWITCH);
    }

    /** The number this parcel was sent under, or null for one that was never given any. */
    public function of(ProviderFulfillment $parcel, ProviderConfig $account): ?int
    {
        return self::areKeptFor($account) ? M5aznOrderNumber::where('provider_fulfillment_id', $parcel->id)->first()?->number : null;
    }

    /** What it would be sent under now. It takes nothing, so a rehearsal uses no number up. */
    public function wouldBe(ProviderFulfillment $parcel, ProviderConfig $account): ?int
    {
        return self::areKeptFor($account) ? $this->of($parcel, $account) ?? $this->firstFree($parcel, $account) : null;
    }

    /** Takes the number this parcel is sent under, once. Null where none is free, and then it waits for a person. */
    public function take(ProviderFulfillment $parcel, ProviderConfig $account): ?int
    {
        if (!self::areKeptFor($account)) {
            return null;
        }

        for ($attempt = 0; $attempt < self::PARCELS_OF_AN_ORDER; $attempt++) {
            $number = $this->of($parcel, $account);
            $free = $number === null ? $this->firstFree($parcel, $account) : null;
            if ($free === null) {
                return $number;
            }

            try {
                M5aznOrderNumber::create(['account_id' => (int) $account->accountId, 'number' => $free, 'order_id' => $parcel->order_id, 'provider_fulfillment_id' => $parcel->id]);

                return $free;
            } catch (UniqueConstraintViolationException) {
                // Another worker took it between the question and the row; the next one is asked for.
            }
        }

        return null;
    }

    private function firstFree(ProviderFulfillment $parcel, ProviderConfig $account): ?int
    {
        $offset = max(0, $account->int(self::OFFSET, 0));
        $ofTheOrder = $offset + (int) $parcel->order_id;
        $derived = range($ofTheOrder * self::PARCELS_OF_AN_ORDER + 1, $ofTheOrder * self::PARCELS_OF_AN_ORDER + self::PARCELS_OF_AN_ORDER - 1);
        $taken = M5aznOrderNumber::where('account_id', (int) $account->accountId)->whereIn('number', [$ofTheOrder, ...$derived])->pluck('number')->all();

        if ((int) $parcel->generation === 1 && !in_array($ofTheOrder, $taken, true)) {
            return $ofTheOrder;
        }

        // A number made here is never one an order has: that order's own first parcel may have gone out under it before numbers were kept.
        $orders = Order::whereIn('id', array_map(static fn (int $number): int => $number - $offset, $derived))->pluck('id')->map(static fn (mixed $id): int => (int) $id + $offset)->all();

        return array_values(array_diff($derived, $taken, $orders))[0] ?? null;
    }
}
