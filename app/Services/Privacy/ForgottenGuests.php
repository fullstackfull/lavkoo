<?php

namespace App\Services\Privacy;

use App\Models\GuestUser;
use App\Services\Platform\Policy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a shop keeps of a visitor who never signed in. The network address goes after some days; it is asked for by nothing.
 *
 * The visitor himself goes only when the owner has said after how many days: an installed app keeps the number it was given for as long as it is
 * installed, and a number the shop no longer knows may be turned away. Whoever has a cart, an order, an address, a reminder or a phone that is sent
 * messages is never taken for forgotten.
 */
final class ForgottenGuests
{
    public const ADDRESS_DAYS = 'guest_network_address_kept_days';

    public const GUEST_DAYS = 'guest_without_anything_kept_days';

    private const AT_ONCE = 1000;

    private const WHAT_A_GUEST_MAY_HAVE = ['carts', 'orders', 'shipping_addresses', 'abandoned_cart_reminders'];

    public function __construct(private readonly Policy $policy)
    {
    }

    /** @return int how many addresses were, or would be, taken off */
    public function takeOffTheAddresses(bool $apply): int
    {
        return $this->eachPart(
            guests: GuestUser::query()->whereNotNull('ip_address')->where('ip_address', '!=', '')->where('created_at', '<', now()->subDays($this->policy->int(self::ADDRESS_DAYS))),
            change: static fn (Builder $part): int => $part->toBase()->update(['ip_address' => null]),
            apply: $apply,
        );
    }

    /** @return int|null how many guests were, or would be, taken away, or null while the owner has named no days */
    public function takeAwayThoseWithNothing(bool $apply): ?int
    {
        $days = $this->policy->int(self::GUEST_DAYS);
        if ($days === 0) {
            return null;
        }

        $guests = GuestUser::query()->where('created_at', '<', now()->subDays($days))->where(static fn (Builder $guest): Builder => $guest->whereNull('fcm_token')->orWhere('fcm_token', ''));
        foreach (array_filter(self::WHAT_A_GUEST_MAY_HAVE, static fn (string $table): bool => Schema::hasTable($table)) as $table) {
            $guests->whereNotExists(static fn ($held) => $held->select(DB::raw(1))->from($table)->whereColumn("$table.customer_id", 'guest_users.id')->where("$table.is_guest", 1));
        }

        return $this->eachPart(guests: $guests, change: static fn (Builder $part): int => $part->toBase()->delete(), apply: $apply);
    }

    /** @param callable(Builder): int $change a thousand at a time, so that a shop with many visitors is not held up */
    private function eachPart(Builder $guests, callable $change, bool $apply): int
    {
        if (!$apply) {
            return $guests->count();
        }

        $done = 0;
        $after = 0;
        while (($ids = $guests->clone()->where('guest_users.id', '>', $after)->orderBy('guest_users.id')->limit(self::AT_ONCE)->pluck('guest_users.id'))->isNotEmpty()) {
            $done += $change($guests->clone()->whereIn('guest_users.id', $ids));
            $after = $ids->last();
        }

        return $done;
    }
}
