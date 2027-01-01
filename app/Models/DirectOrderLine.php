<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One line of a sale within a request to a supplier, with what they said it costs. */
class DirectOrderLine extends Model
{
    protected $table = 'direct_order_lines';

    protected $guarded = [];

    protected $casts = [
        'direct_order_id' => 'integer',
        'supply_source_id' => 'integer',
        'line_id' => 'integer',
        'product_id' => 'integer',
        'quantity' => 'decimal:6',
        'quantity_called_off' => 'decimal:6',
        'unit_cost' => 'decimal:6',
    ];

    public function directOrder(): BelongsTo
    {
        return $this->belongsTo(DirectOrder::class, 'direct_order_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(SupplySource::class, 'supply_source_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(DirectDelivery::class, 'direct_order_line_id')->orderBy('id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(SupplierBillShare::class, 'direct_order_line_id')->orderBy('id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(SupplierClaim::class, 'direct_order_line_id')->orderBy('id');
    }
}
