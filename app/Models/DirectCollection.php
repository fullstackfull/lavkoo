<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What was collected from the customer for goods a supplier sent, and what became of it. */
class DirectCollection extends Model
{
    protected $table = 'direct_collections';

    protected $guarded = [];

    protected $casts = [
        'direct_order_id' => 'integer',
        'invoice_id' => 'integer',
        'created_by' => 'integer',
        'amount' => 'decimal:6',
        'happened_on' => 'date',
    ];

    public function directOrder(): BelongsTo
    {
        return $this->belongsTo(DirectOrder::class, 'direct_order_id');
    }
}
