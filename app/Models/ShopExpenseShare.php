<?php

namespace App\Models;

use App\Enums\Expenses\ShareKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The part of an expense that one shop, department, channel, campaign, product or order bears. */
class ShopExpenseShare extends Model
{
    protected $table = 'shop_expense_shares';

    protected $guarded = ['id'];

    protected $casts = [
        'percent' => 'decimal:6',
        'amount' => 'decimal:6',
        'cost' => 'decimal:6',
        'received_cost' => 'decimal:6',
        'expense_id' => 'integer',
        'kind' => ShareKind::class,
        'is_between_companies' => 'boolean',
        'paper_on' => 'date',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ShopExpense::class, 'expense_id');
    }
}
