<?php

namespace App\Models\Odoo\Matching;

use App\Enums\Odoo\Matching\ReadState;
use Illuminate\Database\Eloquent\Model;

/** How far one side of one kind was read in a run. */
class MatchingRead extends Model
{
    protected $table = 'odoo_matching_reads';

    protected $guarded = [];

    protected $casts = [
        'is_needed' => 'boolean',
        'state' => ReadState::class,
        'read_until' => 'date:Y-m-d',
    ];
}
