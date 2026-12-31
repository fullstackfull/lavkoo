<?php

namespace App\Models;

use App\Models\Scopes\OneMarketsSettingsRowScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class AnalyticScript
 *
 * @property int $id
 * @property string $name
 * @property string|null $type
 * @property string|null $script_id
 * @property string|null $script
 * @property string|null $server_key encrypted, for {@see \App\Services\Advertising\AdKeys} alone
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AnalyticScript extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'script_id',
        'script',
        'is_active',
        'storefront_country',
        'created_at',
        'updated_at',
    ];

    /** Which market a row is of decides who reads it; it is no part of what an app or a page is answered. */
    protected $hidden = ['storefront_country', 'server_key'];

    protected $casts = [
        'name' => 'string',
        'type' => 'string',
        'script_id' => 'string',
        'script' => 'string',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new OneMarketsSettingsRowScope());

        static::saved(function ($model) {
            cacheRemoveByType(type: 'analytic_script');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'analytic_script');
        });
    }
}
