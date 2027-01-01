<?php

namespace App\Models\Odoo\Matching;

use App\Enums\Odoo\Matching\ProposalKind;
use App\Enums\Odoo\Matching\ProposalState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one person asked for and another has to agree to. */
class MatchingProposal extends Model
{
    protected $table = 'odoo_matching_proposals';

    protected $guarded = [];

    protected $casts = [
        'kind' => ProposalKind::class,
        'state' => ProposalState::class,
        'asked' => 'array',
        'proposed_by' => 'integer',
        'answered_by' => 'integer',
        'answered_at' => 'datetime',
    ];

    /** @return BelongsTo<MatchingCase, $this> */
    public function case(): BelongsTo
    {
        return $this->belongsTo(related: MatchingCase::class, foreignKey: 'odoo_matching_case_id');
    }
}
