<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Until which day the books of a company are closed for the costs of goods a supplier sends. */
class DirectSupplyClosedBook extends Model
{
    protected $table = 'direct_supply_closed_books';

    protected $guarded = [];

    protected $casts = [
        'legal_entity_id' => 'integer',
        'created_by' => 'integer',
        'closed_until' => 'date',
    ];
}
