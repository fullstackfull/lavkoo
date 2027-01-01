<?php

namespace App\Models;

use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One account of OTO. Its keys are sealed in `credentials` and never leave through an array, a page or a log.
 *
 * @property int $id
 * @property string $name
 * @property OtoEnvironment $environment
 * @property bool $enabled
 * @property string $country
 * @property string $public_key
 * @property string|null $credentials
 * @property array<string, mixed>|null $settings
 * @property array<string, array<string, mixed>>|null $abilities
 * @property string|null $package_name
 */
class OtoAccount extends Model
{
    protected $table = 'oto_accounts';

    protected $fillable = ['name', 'environment', 'enabled', 'country', 'public_key', 'settings', 'abilities', 'package_name', 'checked_at', 'last_error_code', 'last_error_message'];

    protected $hidden = ['credentials'];

    protected $casts = [
        'environment' => OtoEnvironment::class,
        'enabled' => 'boolean',
        'settings' => 'array',
        'abilities' => 'array',
        'checked_at' => 'datetime',
    ];

    public function bindings(): HasMany
    {
        return $this->hasMany(OtoAccountBinding::class, 'oto_account_id');
    }

    public function scopeIn(Builder $query, OtoEnvironment $environment): Builder
    {
        return $query->where('environment', $environment->value);
    }
}
