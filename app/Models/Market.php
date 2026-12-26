<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One market of the register. What it lays over the configuration, and what it may never change, is App\Services\Markets\MarketRegister's to say. */
class Market extends Model
{
    protected $table = 'markets';

    protected $fillable = [
        'code',
        'country',
        'path',
        'currency',
        'decimals',
        'name',
        'names',
        'timezone',
        'default_language',
        'languages',
        'phone',
        'postal_code_pattern',
        'address_places',
        'retired_at',
        'retired_by',
        'retired_reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'decimals' => 'integer',
        'names' => 'array',
        'languages' => 'array',
        'phone' => 'array',
        'retired_at' => 'datetime',
    ];

    public function isRetired(): bool
    {
        return $this->retired_at !== null;
    }
}
