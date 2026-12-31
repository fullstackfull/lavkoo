<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The last time a merchant account was looked at from the panel, and what came of it. */
class PaymentAccountCheck extends Model
{
    protected $fillable = ['account_id', 'asked', 'passed', 'words', 'admin_id'];

    protected $casts = ['account_id' => 'integer', 'asked' => 'boolean', 'passed' => 'boolean', 'admin_id' => 'integer'];
}
