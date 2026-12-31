<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryProductRowScope;
use App\Traits\HidesCustomerBalances;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property int|null $customer_id nobody once the account is closed
 * @property string $question
 * @property string|null $answer
 * @property string|null $answered_by admin | seller
 * @property int|null $answered_by_id
 * @property string $status
 */
#[ScopedBy(StaffCountryProductRowScope::class)]
class ProductQuestion extends Model
{
    use HidesCustomerBalances;

    public const WAITING = 'waiting';
    public const ANSWERED = 'answered';
    public const SHOWN = 'shown';
    public const HIDDEN = 'hidden';
    public const STATUSES = [self::WAITING, self::ANSWERED, self::SHOWN, self::HIDDEN];

    protected $fillable = ['product_id', 'customer_id', 'question', 'answer', 'answered_by', 'answered_by_id', 'answered_at', 'status'];

    protected $casts = ['product_id' => 'integer', 'customer_id' => 'integer', 'answered_by_id' => 'integer', 'answered_at' => 'datetime'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }
}
