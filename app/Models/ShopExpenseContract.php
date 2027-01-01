<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A rent, a subscription or a service that comes back: one draft for each of its periods. */
class ShopExpenseContract extends Model
{
    protected $table = 'shop_expense_contracts';

    protected $guarded = ['id'];

    protected $casts = [
        'net' => 'decimal:6',
        'tax_recoverable' => 'decimal:6',
        'tax_not_recoverable' => 'decimal:6',
        'supplier_id' => 'integer',
        'days_to_pay' => 'integer',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'shares' => 'array',
        'is_active' => 'boolean',
    ];
}
