<?php

namespace App\Models\Profile;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A short link of a person of the shop. It names a page of the shop and holds no address.
 *
 * @property int $id
 * @property int $profile_id
 * @property int $campaign_id the row of `analytics_campaigns` that made the code
 * @property string $code
 * @property string $opens
 * @property int $opens_id
 * @property bool $is_active
 * @property Carbon $created_at
 * @property-read PublicProfile|null $profile
 */
class ProfileLink extends Model
{
    public const PAGE = 'page';
    public const SHOP = 'shop';
    public const LIST = 'list';
    public const PRODUCT = 'product';

    protected $fillable = ['profile_id', 'campaign_id', 'code', 'opens', 'opens_id', 'is_active', 'created_by'];

    protected $casts = ['profile_id' => 'integer', 'campaign_id' => 'integer', 'opens_id' => 'integer', 'is_active' => 'boolean'];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class, 'profile_id');
    }

    /** What is chosen in the form for it. */
    public function choice(): string
    {
        return "$this->opens-$this->opens_id";
    }
}
