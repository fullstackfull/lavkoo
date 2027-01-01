<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a supplier owes us back and has not credited yet. */
class SupplierClaim extends Model
{
    protected $table = 'supplier_claims';

    protected $guarded = [];

    protected $casts = [
        'supplier_id' => 'integer',
        'direct_order_line_id' => 'integer',
        'opened_by' => 'integer',
        'closed_by' => 'integer',
        'quantity' => 'decimal:6',
        'amount' => 'decimal:6',
        'opened_on' => 'date',
        'closed_at' => 'datetime',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(DirectOrderLine::class, 'direct_order_line_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(SupplierBillShare::class, 'claim_id')->orderBy('id');
    }
}
