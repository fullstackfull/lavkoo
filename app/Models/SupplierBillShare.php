<?php

namespace App\Models;

use App\Services\DirectSupply\SupplierBills;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The part of one line of a supplier's bill that is for one line of a sale. */
class SupplierBillShare extends Model
{
    protected $table = 'supplier_bill_shares';

    protected $guarded = [];

    protected $casts = [
        'invoice_id' => 'integer',
        'invoice_item_id' => 'integer',
        'direct_order_line_id' => 'integer',
        'claim_id' => 'integer',
        'entry_id' => 'integer',
        'created_by' => 'integer',
        'quantity' => 'decimal:6',
        'amount' => 'decimal:6',
        'tax_amount' => 'decimal:6',
        'base_amount' => 'decimal:6',
        'rate' => 'decimal:10',
        'rate_on' => 'date',
        'counts' => 'boolean',
    ];

    public function line(): BelongsTo
    {
        return $this->belongsTo(DirectOrderLine::class, 'direct_order_line_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OperationalCostInvoiceItem::class, 'invoice_item_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'invoice_id', 'invoice_id');
    }

    /** What the part costs us: with its tax only where it was decided that the tax is a cost. */
    public function cost(): Money
    {
        return $this->bill?->tax_state === SupplierBills::TAX_IS_A_COST ? Money::of($this->amount)->plus($this->tax_amount ?? 0) : Money::of($this->amount);
    }

    /** The same at the rate of the day it was booked; null where no rate was known. */
    public function costInBase(): ?Money
    {
        if ($this->base_amount === null || $this->rate === null) {
            return null;
        }

        return $this->cost()->equals($this->amount) ? Money::of($this->base_amount) : $this->cost()->times($this->rate);
    }
}
