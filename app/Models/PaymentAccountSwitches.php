<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Which merchant accounts were on while a version of the payment settings was in force. */
class PaymentAccountSwitches extends Model
{
    protected $table = 'payment_account_switches';

    protected $fillable = ['version', 'accounts'];

    protected $casts = ['version' => 'integer', 'accounts' => 'array'];
}
