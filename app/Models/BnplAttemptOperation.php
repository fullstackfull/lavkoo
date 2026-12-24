<?php

namespace App\Models;

use App\Casts\BnplAmountInItsCurrency;
use App\Enums\Bnpl\Operation;
use App\Services\Payments\Bnpl\BnplSettlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One capture, cancel or refund asked of a buy-now-pay-later provider (D2-09).
 *
 * @property int $attempt_id
 * @property string $operation
 * @property string $idempotency_key
 * @property string|null $provider_reference
 * @property string $state
 */
class BnplAttemptOperation extends Model
{
    /** Written before the provider is called. A row left here is a request that never came back. */
    public const REQUESTED = 'requested';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    protected $table = 'bnpl_attempt_operations';

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => BnplAmountInItsCurrency::class . ':currency',
        'settled_at' => 'datetime',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(BnplPaymentAttempt::class, 'attempt_id');
    }

    public function operationEnum(): ?Operation
    {
        return Operation::tryFrom((string) $this->operation);
    }

    /** Did the provider act on this? Only a settled operation counts towards a total. */
    public function hasSettled(): bool
    {
        return $this->state === self::SUCCEEDED;
    }

    /** Did the provider move another amount than it was asked for? What it moved is what the row carries. */
    public function movedAnotherAmount(): bool
    {
        return $this->hasSettled() && $this->last_error_code === BnplSettlement::MOVED_ANOTHER_AMOUNT;
    }

    /**
     * Operations asked for and never answered: the state that needs a person or a sweep, because the provider may
     * have acted. A sweep asks the provider about the row's own `idempotency_key`, which is why that key is chosen
     * before the request is sent.
     */
    public function scopeUnanswered(Builder $query): Builder
    {
        return $query->where('state', self::REQUESTED);
    }
}
