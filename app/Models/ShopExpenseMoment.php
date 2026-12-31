<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Something that happened to an expense. Rows are added and never changed. */
class ShopExpenseMoment extends Model
{
    protected $table = 'shop_expense_moments';

    protected $guarded = ['id'];

    protected $casts = [
        'expense_id' => 'integer',
        'admin_id' => 'integer',
        'facts' => 'array',
    ];
}
