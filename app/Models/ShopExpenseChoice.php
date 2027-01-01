<?php

namespace App\Models;

use App\Enums\Expenses\ExpenseAnswer;
use App\Enums\Expenses\ExpenseQuestion;
use Illuminate\Database\Eloquent\Model;

/** One answer of the owner to one question of one company. The last one stands; the earlier ones are never changed. */
class ShopExpenseChoice extends Model
{
    public const CATEGORIES = 'categories';
    public const MARGIN = 'margin_percent';

    protected $table = 'shop_expense_choices';

    protected $guarded = ['id'];

    protected $casts = [
        'question' => ExpenseQuestion::class,
        'answer' => ExpenseAnswer::class,
        'starts_on' => 'date',
        'facts' => 'array',
        'decided_by' => 'integer',
    ];
}
