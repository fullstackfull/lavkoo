<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class ZenderSetting extends Model
{
    protected $fillable = [
        'enabled',
        'base_url',
        'secret',
        'type',
        'message',
        'expire',
        'priority',
        'account',
        'mode',
        'device',
        'gateway',
        'sim',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'expire' => 'integer',
        'priority' => 'integer',
        'sim' => 'integer',
    ];

    /** Null where the stored secret was sealed with an APP_KEY this shop no longer has: the page still opens and the other SMS sender is asked. */
    public function getSecretAttribute(?string $stored): ?string
    {
        if (blank($stored)) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            Log::warning('zender.secret_does_not_open');

            return null;
        }
    }

    /** Only a secret that is new is written; the stored one stays as it is. */
    public function setSecretAttribute(?string $secret): void
    {
        if (blank($secret) || $secret === $this->secret) {
            return;
        }

        $this->attributes['secret'] = Crypt::encryptString($secret);
    }

    public function hasASecretThatDoesNotOpen(): bool
    {
        return filled($this->getRawOriginal('secret')) && $this->secret === null;
    }
}