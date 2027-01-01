<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of one transfer of a provider was for one payment.
 *
 * @property string $amount
 * @property string|null $arrived null while nobody can say whose part of the transfer came
 */
class PaymentSettlementShare extends Model
{
    protected $table = 'payment_settlement_shares';

    protected $guarded = ['id'];

    protected $casts = [
        'item_id' => 'integer', 'amount' => 'string', 'arrived' => 'string', 'announced_on' => 'immutable_date', 'arrived_on' => 'immutable_date',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(PaymentSettlementItem::class, 'item_id');
    }
}
