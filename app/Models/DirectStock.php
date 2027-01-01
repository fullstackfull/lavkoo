<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a company said stands in its warehouse, and when it said so. It is not the stock the shop sells from. */
class DirectStock extends Model
{
    protected $table = 'direct_stock';

    protected $guarded = ['id'];

    protected $casts = ['read_at' => 'datetime'];
}
