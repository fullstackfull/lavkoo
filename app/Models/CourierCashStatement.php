<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One sheet of a courier: what it took at the doors, what it keeps, and what it paid out. */
class CourierCashStatement extends Model
{
    protected $fillable = ['courier', 'number', 'currency', 'paid_on', 'paid_out', 'names_of_columns', 'note', 'sheet_in_force', 'admin_id', 'taken_back_at'];

    protected $casts = ['paid_on' => 'date', 'paid_out' => 'string', 'names_of_columns' => 'array', 'admin_id' => 'integer', 'taken_back_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(CourierCashLine::class, 'courier_cash_statement_id');
    }
}
