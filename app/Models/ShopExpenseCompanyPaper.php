<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the paper by which one company hands a part of an expense to another has to say. It is the figure for the accountants and no invoice; no tax is put on it. */
class ShopExpenseCompanyPaper extends Model
{
    protected $table = 'shop_expense_company_papers';

    protected $guarded = ['id'];

    protected $casts = [
        'expense_id' => 'integer',
        'share_id' => 'integer',
        'choice_id' => 'integer',
        'cost' => 'decimal:6',
        'margin_percent' => 'decimal:6',
        'net' => 'decimal:6',
    ];
}
