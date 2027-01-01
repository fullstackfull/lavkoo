<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What one person read at a provider about money that was put aside, waiting for another who agrees.
 *
 * @property int $id
 * @property string $attempt_id
 * @property bool $is_its_money
 * @property string $based_on
 * @property string|null $reference
 * @property string|null $amount
 * @property string|null $currency
 * @property string $evidence
 * @property int $written_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property bool|null $is_approved
 */
class PaymentAttemptDecision extends Model
{
    protected $fillable = ['attempt_id', 'is_its_money', 'based_on', 'reference', 'amount', 'currency', 'evidence', 'written_by', 'decided_by', 'decided_at', 'is_approved'];

    protected $casts = ['is_its_money' => 'boolean', 'written_by' => 'integer', 'decided_by' => 'integer', 'decided_at' => 'datetime', 'is_approved' => 'boolean'];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class, 'attempt_id');
    }

    /** @param Builder<self> $query */
    public function scopeThatWait(Builder $query): void
    {
        $query->whereNull('decided_at');
    }
}
