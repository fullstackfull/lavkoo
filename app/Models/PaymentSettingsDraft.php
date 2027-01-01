<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What one employee is still writing in the settings of paying. Nothing in it is in force. */
class PaymentSettingsDraft extends Model
{
    protected $fillable = ['admin_id', 'based_on', 'content'];

    protected $casts = ['admin_id' => 'integer', 'based_on' => 'integer', 'content' => 'array'];
}
