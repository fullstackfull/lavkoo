<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing that was heard of an attempt, kept once. Never a card, a code sent by SMS or a key. */
class PaymentAttemptEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'payment_attempt_events';

    protected $guarded = ['id'];

    protected $casts = ['units' => 'integer', 'created_at' => 'datetime'];
}
