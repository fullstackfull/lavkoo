<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What of a transfer is for which parcel. A transfer has many, and a parcel may be in several. */
class CarrierTransferPart extends Model
{
    protected $table = 'carrier_transfer_parts';

    protected $guarded = [];

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CarrierCashMovement::class, 'carrier_cash_movement_id');
    }
}
