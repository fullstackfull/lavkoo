<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** That a company said something moved. It is a reason to ask that company, and nothing in it is believed by itself. */
class DirectNotice extends Model
{
    protected $table = 'direct_notices';

    protected $guarded = ['id'];

    protected $casts = ['happened_at' => 'datetime', 'handled_at' => 'datetime'];
}
