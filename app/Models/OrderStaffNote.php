<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A word one of the staff left on an order for the others. It is never part of what a customer or a shop is answered. */
class OrderStaffNote extends Model
{
    public const NOTE = 'note';
    public const CONFIRMED = 'confirmed_by_phone';
    public const NO_ANSWER = 'no_answer';

    public const KINDS = [self::NOTE, self::CONFIRMED, self::NO_ANSWER];

    protected $fillable = ['order_id', 'kind', 'note', 'admin_id', 'admin_name'];

    protected $casts = ['order_id' => 'integer', 'admin_id' => 'integer'];
}
