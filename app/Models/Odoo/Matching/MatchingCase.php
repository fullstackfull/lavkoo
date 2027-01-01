<?php

namespace App\Models\Odoo\Matching;

use App\Enums\Odoo\Matching\CaseState;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A difference somebody answers for. */
class MatchingCase extends Model
{
    protected $table = 'odoo_matching_cases';

    protected $guarded = [];

    protected $casts = [
        'state' => CaseState::class,
        'weight' => 'integer',
        'opened_on' => 'date:Y-m-d',
        'due_on' => 'date:Y-m-d',
        'closed_at' => 'datetime',
        'assigned_to' => 'integer',
    ];

    /** @return BelongsTo<MatchingItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(related: MatchingItem::class, foreignKey: 'odoo_matching_item_id');
    }

    /** @return BelongsTo<Admin, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(related: Admin::class, foreignKey: 'assigned_to');
    }

    /** @return HasMany<MatchingProposal, $this> */
    public function proposals(): HasMany
    {
        return $this->hasMany(related: MatchingProposal::class, foreignKey: 'odoo_matching_case_id')->latest('id');
    }
}
