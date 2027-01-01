<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A parcel on its way back. It says nothing about the goods having arrived, been looked at or paid back. */
class OtoReturn extends Model
{
    public const ASKED = 'asked';
    public const MADE = 'made';
    public const REFUSED = 'refused';

    protected $table = 'oto_returns';

    protected $guarded = ['id'];

    public function units(): HasMany
    {
        return $this->hasMany(OtoReturnUnit::class, 'oto_return_id');
    }

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }
}
