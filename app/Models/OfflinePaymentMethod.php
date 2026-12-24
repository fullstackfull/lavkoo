<?php

namespace App\Models;

use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use App\Models\Scopes\OneMarketsSettingsRowScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OfflinePaymentMethod extends Model
{
    use HasFactory;
    use RecordsEveryChangeAsOneAction;

    protected $guarded = ['id'];

    /** Which market a row is of decides who reads it; it is no part of what an app or a page is answered. */
    protected $hidden = ['storefront_country'];

    protected $casts = [
        'method_fields' => 'array',
        'method_informations' => 'array',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new OneMarketsSettingsRowScope());
    }
}
