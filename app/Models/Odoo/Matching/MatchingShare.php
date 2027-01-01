<?php

namespace App\Models\Odoo\Matching;

use Illuminate\Database\Eloquent\Model;

/** What part of one record belongs to one event. */
class MatchingShare extends Model
{
    protected $table = 'odoo_matching_shares';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:6',
        'whole' => 'decimal:6',
        'evidence' => 'array',
    ];
}
