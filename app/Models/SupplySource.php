<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Where the goods of one line of a sale come from, whose they are, who holds them and who sends them. */
class SupplySource extends Model
{
    protected $table = 'supply_sources';

    protected $guarded = [];

    protected $casts = [
        'line_id' => 'integer',
        'sale_id' => 'integer',
        'order_id' => 'integer',
        'external_order_mapping_id' => 'integer',
        'product_id' => 'integer',
        'supplier_id' => 'integer',
        'agreement_id' => 'integer',
        'decided_by' => 'integer',
        'commission_percent' => 'decimal:4',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(SupplyAgreement::class, 'agreement_id');
    }
}
