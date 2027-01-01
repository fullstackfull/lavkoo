<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a statement a person read in: what a company collected, charged or paid over. Nothing is booked by it. */
class DirectMoneyLine extends Model
{
    protected $table = 'direct_money_lines';

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float', 'told' => 'float', 'happened_on' => 'date'];
}
