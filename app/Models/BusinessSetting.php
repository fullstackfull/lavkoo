<?php

namespace App\Models;

use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use App\Services\Settings\StoredCredentials;
use App\Traits\CacheManagerTrait;
use Illuminate\Database\Eloquent\Model;

class BusinessSetting extends Model
{
    use CacheManagerTrait;
    use RecordsEveryChangeAsOneAction;

    protected $fillable = ['type', 'value', 'created_at', 'updated_at'];

    protected $casts = [
        'id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::saving(static fn (self $setting) => $setting->keepItsKeysAsTheShopChose());

        static::saved(function ($model) {
            cacheRemoveByType(type: 'business_settings');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'business_settings');
        });
    }

    /** A row that holds a key of a provider is readable to whoever asks the model, in whichever form it is stored. */
    public function getValueAttribute(mixed $value): mixed
    {
        return is_string($value) ? app(StoredCredentials::class)->opened(text: $value, named: $this->attributes['type'] ?? null) : $value;
    }

    private function keepItsKeysAsTheShopChose(): void
    {
        [$type, $value] = [$this->attributes['type'] ?? null, $this->attributes['value'] ?? null];

        if (!is_string($value) || !in_array($type, StoredCredentials::SETTINGS, true) || !$this->isDirty('value')) {
            return;
        }

        $credentials = app(StoredCredentials::class);
        $kept = $credentials->sealed(text: $value, named: $type);
        $stored = $this->getRawOriginal('value');
        $this->attributes['value'] = is_string($stored) && $credentials->isTheSame(stored: $stored, asked: $kept) ? $stored : $kept;
    }
}
