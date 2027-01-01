<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The last time a merchant account was looked at from the panel, and what came of it. */
class PaymentAccountCheck extends Model
{
    protected $fillable = ['merchant_account', 'asked', 'passed', 'words', 'admin_id'];

    protected $casts = ['merchant_account' => 'integer', 'asked' => 'boolean', 'passed' => 'boolean', 'admin_id' => 'integer'];
}
