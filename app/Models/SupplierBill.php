<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an invoice of a company is when a supplier sent it for goods that went straight to a customer. */
class SupplierBill extends Model
{
    protected $table = 'supplier_bills';

    protected $guarded = [];

    protected $casts = [
        'invoice_id' => 'integer',
        'supplier_id' => 'integer',
        'legal_entity_id' => 'integer',
        'corrects_invoice_id' => 'integer',
        'due_on' => 'date',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(OperationalCostInvoice::class, 'invoice_id');
    }
}
