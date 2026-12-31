<?php

namespace App\Models\Profile;

use App\Models\Seller;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a member wants their page to say. It stands beside the page and changes nothing of it before it is approved.
 *
 * @property int $id
 * @property int $profile_id
 * @property int $seller_id
 * @property string $state
 * @property array<string, mixed> $content only the parts that were written: words, pictures, look, goods
 * @property string|null $reason why it was sent back
 * @property Carbon|null $sent_at
 * @property Carbon|null $decided_at
 * @property-read PublicProfile $profile
 */
class ProfileChangeRequest extends Model
{
    public const DRAFT = 'draft';
    public const WAITING = 'waiting';
    public const SENT_BACK = 'sent_back';
    public const APPROVED = 'approved';

    protected $fillable = ['profile_id', 'seller_id', 'state', 'content', 'reason', 'sent_at', 'decided_at', 'decided_by'];

    protected $attributes = ['state' => self::DRAFT, 'content' => '[]'];

    protected $casts = ['profile_id' => 'integer', 'seller_id' => 'integer', 'content' => 'array', 'sent_at' => 'datetime', 'decided_at' => 'datetime'];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class, 'profile_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Seller::class, 'seller_id');
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('state', self::WAITING);
    }
}
