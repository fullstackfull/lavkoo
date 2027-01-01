<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** What may be spent on one category in a month (2027-07) or a year (2027), in the currency of the company. */
class ShopExpenseBudget extends Model
{
    protected $table = 'shop_expense_budgets';

    protected $guarded = ['id'];

    protected $casts = [
        'amount' => 'decimal:6',
        'created_by' => 'integer',
    ];

    /** A month by its name, a year as it is. */
    public function periodInWords(): string
    {
        return strlen((string) $this->period) === 4 ? (string) $this->period : dateForItsReaders(Carbon::createFromFormat('!Y-m', $this->period), 'F Y');
    }
}
