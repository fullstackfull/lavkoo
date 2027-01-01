<?php

namespace App\Models;

use App\Enums\Payments\RefundState;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money of an attempt that is given back, or asked to be. Everything but a refusal is counted against what is left.
 *
 * @property string $id sent to the provider as the key that makes a second sending harmless
 * @property string $asked_as names the asking, so that the same one takes once
 * @property RefundState $state
 */
class PaymentAttemptRefund extends Model
{
    use HasUuids;

    protected $table = 'payment_attempt_refunds';

    protected $guarded = [];

    protected $casts = ['state' => RefundState::class, 'units' => 'integer', 'heard_at' => 'datetime'];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class, 'attempt_id');
    }
}
