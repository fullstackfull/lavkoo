<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The one draft of the owner's rules, with the number of the version it was begun from. */
class WhoShipsDraft extends Model
{
    public const PLACE = 1;

    protected $table = 'who_ships_drafts';

    protected $guarded = ['id'];

    protected $casts = [
        'place' => 'integer',
        'based_on' => 'integer',
        'rules' => 'array',
        'written_by' => 'integer',
    ];
}
