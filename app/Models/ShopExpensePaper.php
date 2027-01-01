<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A bill, a receipt or a transfer slip. Its file is private: it is read through the panel only. */
class ShopExpensePaper extends Model
{
    protected $table = 'shop_expense_papers';

    protected $guarded = ['id'];

    protected $casts = [
        'expense_id' => 'integer',
        'size' => 'integer',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ShopExpense::class, 'expense_id');
    }
}
