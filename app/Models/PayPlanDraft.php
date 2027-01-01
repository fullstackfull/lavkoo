<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one employee is still writing for one market. Nothing in it is in force. */
class PayPlanDraft extends Model
{
    protected $fillable = ['admin_id', 'market', 'based_on', 'content'];

    protected $casts = ['admin_id' => 'integer', 'based_on' => 'integer', 'content' => 'array'];
}
