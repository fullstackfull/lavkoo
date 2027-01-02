<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What OTO offered for one order as it stood then. It holds no word about the customer. */
class OtoQuote extends Model
{
    protected $table = 'oto_quotes';

    protected $guarded = ['id'];

    protected $casts = ['offers' => 'array', 'valid_until' => 'datetime'];
}
