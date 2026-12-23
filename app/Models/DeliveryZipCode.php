<?php

namespace App\Models;

use App\Models\Scopes\OneMarketsSettingsRowScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Zipcode
 *
 * @property int $id Primary
 * @property string $zipcode
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class DeliveryZipCode extends Model
{
    use HasFactory;

    /** Which market a row is of decides who reads it; it is no part of what an app or a page is answered. */
    protected $hidden = ['storefront_country'];

    protected $casts = [
        'id' => 'integer',
        'zipcode' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $fillable = [
        'zipcode',
        'storefront_country',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new OneMarketsSettingsRowScope());
    }
}
