<?php

namespace App\Models;

use App\Services\Payments\Settlements\Enums\LineKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a statement that speaks of one payment.
 *
 * @property LineKind $kind
 * @property string $amount signed as the shop sees it
 * @property string|null $repeats the line that told the same movement first
 */
class PaymentSettlementTie extends Model
{
    protected $table = 'payment_settlement_ties';

    protected $guarded = ['id'];

    protected $casts = [
        'item_id' => 'integer',
        'kind' => LineKind::class,
        'amount' => 'string',
        'original_amount' => 'string',
        'provider_rate' => 'string',
        'happened_on' => 'immutable_date',
        'taken_back_at' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(PaymentSettlementItem::class, 'item_id');
    }

    /** In force and told for the first time. */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereNotNull('in_force')->whereNull('repeats');
    }
}
