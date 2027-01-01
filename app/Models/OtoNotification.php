<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A message of OTO, kept once: which order, which status, when. Nothing else of it is stored. */
class OtoNotification extends Model
{
    protected $table = 'oto_notifications';

    protected $guarded = ['id'];

    protected $casts = ['happened_at' => 'datetime', 'handled_at' => 'datetime', 'is_signed' => 'boolean'];
}
