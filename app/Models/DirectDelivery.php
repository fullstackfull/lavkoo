<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Units that went from the supplier to the customer or came back. It is only ever added to and is no movement of stock. */
class DirectDelivery extends Model
{
    protected $table = 'direct_deliveries';

    protected $guarded = [];

    protected $casts = [
        'direct_order_line_id' => 'integer',
        'created_by' => 'integer',
        'quantity' => 'decimal:6',
        'unit_cost' => 'decimal:6',
        'happened_at' => 'datetime',
    ];

    public function line(): BelongsTo
    {
        return $this->belongsTo(DirectOrderLine::class, 'direct_order_line_id');
    }
}
