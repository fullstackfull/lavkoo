<?php

namespace App\Models\Profile;

use App\Models\Coupon;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whose a coupon of the shop is. The coupon itself, its discount, limits and countries stay an ordinary coupon.
 *
 * @property int $id
 * @property int $profile_id
 * @property int $coupon_id
 * @property Carbon $created_at
 * @property-read Coupon|null $coupon
 */
class ProfileCoupon extends Model
{
    protected $fillable = ['profile_id', 'coupon_id', 'created_by'];

    protected $casts = ['profile_id' => 'integer', 'coupon_id' => 'integer'];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'coupon_id');
    }
}
