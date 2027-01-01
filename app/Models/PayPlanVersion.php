<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One published state of what a market shows of paying later. Never changed once it is written. */
class PayPlanVersion extends Model
{
    protected $fillable = ['market', 'number', 'content', 'words', 'admin_id'];

    protected $casts = ['number' => 'integer', 'content' => 'array', 'admin_id' => 'integer'];
}
