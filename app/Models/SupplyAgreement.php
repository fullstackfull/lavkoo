<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was agreed with one supplier for one channel and time: the shop buys and sells the goods, or only mediates for a commission. */
class SupplyAgreement extends Model
{
    protected $table = 'supply_agreements';

    protected $guarded = [];

    protected $casts = [
        'supplier_id' => 'integer',
        'account_id' => 'integer',
        'legal_entity_id' => 'integer',
        'created_by' => 'integer',
        'approved_by' => 'integer',
        'withdrawn_by' => 'integer',
        'commission_percent' => 'decimal:4',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'approved_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
