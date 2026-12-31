<?php

namespace App\Models\Profile;

use App\Models\Seller;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person who looks after one public page, and what this person may change on it.
 *
 * @property int $id
 * @property int $seller_id
 * @property int $profile_id
 * @property list<string> $abilities
 * @property string $state
 * @property string|null $invitation the digest of the link; the link itself is kept nowhere
 * @property Carbon|null $invited_until
 * @property Carbon|null $joined_at
 * @property-read Seller|null $account
 * @property-read PublicProfile|null $profile
 */
class ProfileMember extends Model
{
    public const INVITED = 'invited';
    public const ACTIVE = 'active';
    public const STOPPED = 'stopped';

    protected $fillable = ['seller_id', 'profile_id', 'abilities', 'state', 'invitation', 'invited_until', 'joined_at', 'created_by'];

    protected $casts = ['seller_id' => 'integer', 'profile_id' => 'integer', 'abilities' => 'array', 'invited_until' => 'datetime', 'joined_at' => 'datetime'];

    protected $hidden = ['invitation'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class, 'profile_id');
    }
}
