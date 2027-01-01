<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The part of an amount given to a supplier that pays one of their bills. */
class SupplierMoneyUse extends Model
{
    protected $table = 'supplier_money_uses';

    protected $guarded = [];

    protected $casts = [
        'supplier_money_id' => 'integer',
        'invoice_id' => 'integer',
        'created_by' => 'integer',
        'amount' => 'decimal:6',
        'used_on' => 'date',
    ];

    public function money(): BelongsTo
    {
        return $this->belongsTo(SupplierMoney::class, 'supplier_money_id');
    }
}
