<?php

namespace App\Models\Odoo\Matching;

use App\Enums\Odoo\MatchState;
use Illuminate\Database\Eloquent\Model;

/** One event as it stood when its month was frozen. It is never changed. */
class MatchingClosingItem extends Model
{
    protected $table = 'odoo_matching_closing_items';

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:6',
        'other_amount' => 'decimal:6',
        'difference' => 'decimal:6',
        'company_amount' => 'decimal:6',
        'company_difference' => 'decimal:6',
        'happened_on' => 'date:Y-m-d',
        'due_on' => 'date:Y-m-d',
        'state' => MatchState::class,
        'document_state' => MatchState::class,
        'stock_state' => MatchState::class,
        'settlement_state' => MatchState::class,
        'bank_state' => MatchState::class,
        'tax_state' => MatchState::class,
        'aspects' => 'array',
        'evidence' => 'array',
        'is_pending' => 'boolean',
    ];

    public $timestamps = false;
}
