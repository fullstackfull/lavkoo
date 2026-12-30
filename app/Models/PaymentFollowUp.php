<?php

namespace App\Models;

use App\Services\Payments\PaymentFollowUps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What is still to be done about one payment. Written by {@see PaymentFollowUps} alone.
 *
 * @property string $payment_id
 * @property string $state
 * @property string|null $reason
 */
class PaymentFollowUp extends Model
{
    /** Not known to be paid: its gateway is asked again at `next_ask_at`. Nobody has anything to do about it. */
    public const ASKING = 'asking';

    /** The money was taken and no order stands against it. */
    public const UNBUILT = 'unbuilt';

    /** The order costs more than was paid for it, and waits. */
    public const SHORT = 'short';

    public const CLOSED = 'closed';

    /** What stands in the list of the administration. */
    public const OPEN_CASES = [self::UNBUILT, self::SHORT];

    protected $table = 'payment_follow_ups';

    protected $guarded = ['id'];

    protected $casts = [
        'times_asked' => 'integer',
        'build_attempts' => 'integer',
        'paid_amount' => 'float',
        'ordered_amount' => 'float',
        'next_ask_at' => 'datetime',
        'next_build_at' => 'datetime',
        'customer_told_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class, 'payment_id');
    }

    public function scopeOpenCases(Builder $query): Builder
    {
        return $query->whereIn('state', self::OPEN_CASES);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN_CASES, true);
    }
}
