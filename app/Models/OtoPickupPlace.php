<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A warehouse or a branch as it is registered at OTO. Linking it says where a parcel is collected; it proves no goods lie there. */
class OtoPickupPlace extends Model
{
    public const SOURCE_MODES = ['own_warehouse', 'branch_sends', 'branch_handover', 'outside_warehouse', 'warehouse_system'];

    protected $table = 'oto_pickup_places';

    protected $guarded = ['id'];

    protected $casts = ['hours' => 'array', 'is_used' => 'boolean', 'seen_at' => 'datetime', 'missing_since' => 'datetime'];
}
