<?php

namespace App\Models\Profile;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What a public profile is called and where it is listed. It decides what is shown and never what somebody may do.
 *
 * @property int $id
 * @property string $key
 * @property string $prefix
 * @property string|null $icon
 * @property bool $is_shipped
 * @property bool $is_active
 * @property int $sort
 */
class ProfileType extends Model
{
    protected $fillable = ['key', 'prefix', 'icon', 'is_shipped', 'is_active', 'sort'];

    protected $casts = ['is_shipped' => 'boolean', 'is_active' => 'boolean', 'sort' => 'integer'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_active'), true);
    }
}
