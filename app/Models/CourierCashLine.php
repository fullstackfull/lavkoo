<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a courier says of one order, or what a person wrote down of it when no sheet names it. */
class CourierCashLine extends Model
{
    protected $fillable = ['courier_cash_statement_id', 'line', 'courier', 'reference', 'order_id', 'currency', 'collected', 'fee', 'note', 'is_settled', 'is_in_force', 'admin_id'];

    protected $casts = [
        'courier_cash_statement_id' => 'integer', 'line' => 'integer', 'order_id' => 'integer', 'collected' => 'string', 'fee' => 'string',
        'is_settled' => 'boolean', 'is_in_force' => 'boolean', 'admin_id' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(CourierCashStatement::class, 'courier_cash_statement_id');
    }

    /** The lines that count: those of a sheet that was taken back do not. */
    public function scopeInForce(Builder $lines): Builder
    {
        return $lines->where('is_in_force', true);
    }
}
