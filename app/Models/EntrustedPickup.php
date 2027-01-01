<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
