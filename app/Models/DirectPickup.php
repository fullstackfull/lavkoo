<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A courier asked to come for parcels that have their waybills already. Calling it off calls off no parcel. */
class DirectPickup extends Model
{
    protected $table = 'direct_pickups';

    protected $guarded = ['id'];

    protected $casts = ['ready_at' => 'datetime', 'latest_at' => 'datetime', 'closes_at' => 'datetime'];

    public function parcels(): HasMany
    {
        return $this->hasMany(DirectParcel::class, 'pickup_id');
    }

    public function step(string $column, string $from, string $to): bool
    {
        $moved = self::whereKey($this->id)->where($column, $from)->update([$column => $to]) === 1;
        $this->refresh();

        return $moved;
    }
}
