<?php

namespace App\Models\Profile;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What one step of the settings says otherwise than the step above it.
 *
 * @property int $id
 * @property string $scope
 * @property int $scope_id
 * @property string $storefront_country
 * @property array<string, mixed> $live
 * @property array<string, mixed>|null $draft
 * @property int $revision
 * @property Carbon|null $publish_at
 */
class ProfileSettingSheet extends Model
{
    protected $fillable = ['scope', 'scope_id', 'storefront_country', 'live', 'draft', 'revision', 'publish_at', 'updated_by'];

    protected $attributes = ['live' => '[]', 'revision' => 0, 'storefront_country' => '', 'scope_id' => 0];

    protected $casts = ['scope_id' => 'integer', 'live' => 'array', 'draft' => 'array', 'revision' => 'integer', 'publish_at' => 'datetime'];

    public function revisions(): HasMany
    {
        return $this->hasMany(ProfileSettingRevision::class, 'sheet_id');
    }
}
