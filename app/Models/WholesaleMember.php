<?php

namespace App\Models;

use App\Traits\HidesCustomerBalances;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $group_id
 * @property string|null $business_name
 * @property string|null $business_number
 * @property int|null $added_by the employee
 */
class WholesaleMember extends Model
{
    use HidesCustomerBalances;

    protected $fillable = ['user_id', 'group_id', 'business_name', 'business_number', 'added_by'];

    protected $casts = ['user_id' => 'integer', 'group_id' => 'integer', 'added_by' => 'integer'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(WholesaleGroup::class, 'group_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
