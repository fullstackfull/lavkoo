<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Class LoginSetup
 *
 * @property int $id
 * @property string|null $key
 * @property string|null $value
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class LoginSetup extends Model
{
    use HasFactory;

    /** What a customer signs in with while nobody has chosen, which is what the installer chooses: without it a shop shows a sign-in page with nothing on it. */
    public const WAYS_UNTIL_SOMEBODY_CHOOSES = ['manual_login' => 1, 'otp_login' => 0, 'social_login' => 0];

    protected $table = 'login_setups';

    protected $fillable = [
        'key',
        'value',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'key' => 'string',
        'value' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::saved(function ($model) {
            cacheRemoveByType(type: 'login_setups');
        });

        static::deleted(function ($model) {
            cacheRemoveByType(type: 'login_setups');
        });
    }
}
