<?php

namespace App\Services\Address;

use App\Models\ShippingAddress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The one saved address a customer wants to be offered first. */
final class DefaultAddress
{
    private const COLUMN = 'is_default';

    public function isKept(): bool
    {
        return Schema::hasColumn('shipping_addresses', self::COLUMN);
    }

    /** The chosen address stands first, whatever order the others are in. */
    public function first(Builder $addresses): Builder
    {
        return $addresses->when($this->isKept(), static fn (Builder $query): Builder => $query->orderByDesc(self::COLUMN));
    }

    /** `owned` holds the addresses of the caller alone, so no other's address can be named. */
    public function choose(Builder $owned, mixed $addressId): bool
    {
        if (!$this->isKept() || !is_scalar($addressId)) {
            return false;
        }

        return DB::transaction(static function () use ($owned, $addressId): bool {
            $chosen = (clone $owned)->whereKey($addressId)->lockForUpdate()->first();
            if (!$chosen instanceof ShippingAddress) {
                return false;
            }
            (clone $owned)->whereKeyNot($chosen->getKey())->where(self::COLUMN, true)->update([self::COLUMN => false]);

            return $chosen->forceFill([self::COLUMN => true])->save();
        });
    }
}
