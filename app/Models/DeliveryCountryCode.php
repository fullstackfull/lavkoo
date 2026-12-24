<?php

namespace App\Models;

use App\Models\Scopes\OneMarketsSettingsRowScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class DeliveryCountryCode
 *
 * @package App\Models
 * @property int $id
 * @property string $country_code
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */

class DeliveryCountryCode extends Model
{
    use HasFactory;

    protected $fillable = ['country_code', 'storefront_country'];

    /** Which market a row is of decides who reads it; it is no part of what an app or a page is answered. */
    protected $hidden = ['storefront_country'];

    protected $casts = [
        'id' => 'integer',
        'country_code' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new OneMarketsSettingsRowScope());
    }
}
