<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One visit of a courier asked for at a place of the shop. */
class EntrustedPickup extends Model
{
    public const ASKED = 'asked';
    public const MADE = 'made';
    public const REFUSED = 'refused';
    public const CANCELLED = 'cancelled';

    protected $table = 'entrusted_pickups';

    protected $guarded = ['id'];

    protected $casts = ['wanted_on' => 'date'];

    /** The parcels the courier comes for; the column `parcels` keeps how many they were when it was asked. */
    public function waybills(): HasMany
    {
        return $this->hasMany(EntrustedParcel::class, 'pickup_id');
    }
}
