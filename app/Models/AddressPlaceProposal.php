<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A place customers said is missing from the lists: its name, the place it lies in and how often it was named. Nobody who named it is kept. */
class AddressPlaceProposal extends Model
{
    public const WAITING = 'waiting';

    public const ADDED = 'added';

    public const REFUSED = 'refused';

    public const STATUSES = [self::WAITING, self::ADDED, self::REFUSED];

    protected $table = 'address_place_proposals';

    protected $fillable = ['country_code', 'parent_place', 'parent_name', 'name', 'name_key', 'times', 'status', 'decided_by', 'decided_at'];

    protected $casts = ['parent_place' => 'integer', 'times' => 'integer', 'decided_at' => 'datetime'];
}
