<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One version of the owner's rules of who ships for whom, as it was saved. A version is never changed: another one is saved. */
class WhoShipsVersion extends Model
{
    public $timestamps = false;

    protected $table = 'who_ships_versions';

    protected $guarded = ['id'];

    protected $casts = [
        'number' => 'integer',
        'rules' => 'array',
        'last_rule_id' => 'integer',
        'made_from' => 'integer',
        'saved_by' => 'integer',
        'saved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('A version of the rules is never changed.'));
    }
}
