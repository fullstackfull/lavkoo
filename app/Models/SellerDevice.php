<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One phone or browser a person of a shop is alerted on.
 *
 * The push token is encrypted with the application key and hidden from every serialisation: it is a credential for sending to one person's phone,
 * and no answer, export or audit line carries it. The hash beside it is how the same device is recognised when it registers again.
 *
 * @property int $id
 * @property int $seller_id
 * @property int|null $staff_id empty for the shop's owner
 * @property string|null $platform empty for a phone that did not say
 * @property string|null $language what its holder reads, as the store files it
 * @property string|null $push_token
 * @property string $push_token_hash
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $ended_at
 */
class SellerDevice extends Model
{
    public const ANDROID = 'android';

    public const IOS = 'ios';

    public const WEB = 'web';

    /** What the seller app may say it runs on. A browser is registered by the vendor panel, which says so itself. */
    public const PHONES = [self::ANDROID, self::IOS];

    protected $fillable = ['seller_id', 'staff_id', 'platform', 'language', 'push_token', 'push_token_hash', 'last_seen_at', 'ended_at'];

    protected $casts = [
        'seller_id' => 'integer',
        'staff_id' => 'integer',
        'push_token' => 'encrypted',
        'last_seen_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    protected $hidden = ['push_token', 'push_token_hash'];

    /** How a device is recognised again: the hash of its push token, never the token itself, which is encrypted afresh on every write. */
    public static function hashOf(string $pushToken): string
    {
        return hash('sha256', $pushToken);
    }

    /** The push token, or null when the device has ended or its token cannot be read: it was encrypted with another application key. */
    public function pushToken(): ?string
    {
        try {
            $token = $this->push_token;
        } catch (DecryptException) {
            return null;
        }

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function isBrowser(): bool
    {
        return $this->platform === self::WEB;
    }

    /** Whether this shop's owner holds the device now. */
    public function isHeldByTheOwnerOf(int $sellerId): bool
    {
        return $this->ended_at === null && $this->staff_id === null && $this->seller_id === $sellerId;
    }

    /** The devices one person of a shop holds. The owner is the person with no staff id. */
    public function scopeHeldBy(Builder $query, int $sellerId, ?int $staffId): void
    {
        $query->where('seller_id', $sellerId)->where('staff_id', $staffId)->whereNull('ended_at');
    }

    /** The phones, and not the browsers: a session of the seller app ends without ending the vendor panel's. */
    public function scopeOfTheApp(Builder $query): void
    {
        $query->where(static fn (Builder $device): Builder => $device->whereNull('platform')->orWhere('platform', '!=', self::WEB));
    }
}
