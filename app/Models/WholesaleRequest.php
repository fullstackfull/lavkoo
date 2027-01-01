<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryMarketRowScope;
use App\Traits\HidesCustomerBalances;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer who asks to buy at the prices of a group.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $waiting_for the customer again while the request waits, and nothing once it is answered
 * @property string $business_name
 * @property string $business_number
 * @property string|null $note
 * @property string $status
 * @property int|null $group_id
 * @property string|null $answer
 */
#[ScopedBy(StaffCountryMarketRowScope::class)]
class WholesaleRequest extends Model
{
    use HidesCustomerBalances;

    public const WAITING = 'waiting';
    public const ACCEPTED = 'accepted';
    public const REFUSED = 'refused';
    public const STATUSES = [self::WAITING, self::ACCEPTED, self::REFUSED];

    protected $fillable = ['user_id', 'waiting_for', 'storefront_country', 'business_name', 'business_number', 'note', 'status', 'group_id', 'answer', 'answered_by', 'answered_at'];

    protected $casts = ['user_id' => 'integer', 'waiting_for' => 'integer', 'group_id' => 'integer', 'answered_by' => 'integer', 'answered_at' => 'datetime'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(WholesaleGroup::class, 'group_id');
    }
}
